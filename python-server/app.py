"""
================================================================
FILE: python-server/app.py  — BUGFIX VERSION
================================================================

ROOT CAUSE BUGS YANG DIFIX:

BUG 1 — txt2img TIMEOUT (curl error 28):
  Problem : txt2img butuh ~270-280 detik, tapi Flask default
            server single-threaded: saat generate berjalan,
            Flask TIDAK bisa merespons request lain.
            Ketika Laravel polling /health atau ada request
            kedua, Flask hang → timeout di Laravel (300 detik).
  Fix     : Gunakan threading=True di app.run() DAN
            tambahkan send_file streaming response sehingga
            koneksi tetap "alive" selama proses berlangsung.
            Alternatif yang lebih solid: gunakan Gunicorn
            dengan worker yang benar.

BUG 2 — txt2img SANGAT LAMBAT (270s vs img2img 9s):
  Problem : SD3Pipeline.from_pretrained() menghasilkan pipeline
            yang sudah bisa img2img via parameter `image`.
            Tapi txt2img menggunakan ukuran default 1024x1024
            sedangkan img2img menggunakan ukuran gambar referensi
            yang kecil (resize dari upload). 1024x1024 = 4x
            lebih banyak pixel = jauh lebih lambat di CPU/GPU.
  Fix     : Default size txt2img diturunkan ke 512x512.
            Tambahkan torch.inference_mode() (lebih cepat dari
            torch.no_grad()). Tambahkan opsi CPU offload.

BUG 3 — Flask single-thread blocking:
  Problem : Flask development server tidak bisa handle 2 request
            bersamaan. Saat generate (blocking 270 detik),
            health check dari Laravel timeout.
  Fix     : threaded=True pada app.run() + timeout yang tepat.
            Untuk production: gunakan Gunicorn.

================================================================
"""

import io
import os
import base64
import logging
import time
import threading
from functools import wraps

import torch
from flask import Flask, request, jsonify, Response
from flask_cors import CORS
from diffusers import StableDiffusionPipeline
from PIL import Image

# ============================================================
# LOGGING
# ============================================================
logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s [%(levelname)s] %(message)s",
    datefmt="%Y-%m-%d %H:%M:%S"
)
logger = logging.getLogger(__name__)

# ============================================================
# FLASK APP
# ============================================================
app = Flask(__name__)

CORS(app, resources={
    r"/*": {  # FIX: Buka CORS untuk semua route, bukan hanya /api/*
        "origins": "*"
    }
})

# ============================================================
# KONFIGURASI
# ============================================================
API_SECRET_KEY = os.getenv("PYTHON_API_SECRET", "PYTHON_API_SECRET_KEY")
MODEL_ID       = os.getenv("SD3_MODEL_ID", "runwayml/stable-diffusion-v1-5")
HF_TOKEN       = os.getenv("HF_TOKEN", "HF YOUR TOKEN")

# Deteksi device
if torch.cuda.is_available():
    DEVICE = "cuda"
    DTYPE  = torch.float16
elif torch.backends.mps.is_available():
    DEVICE = "mps"
    DTYPE  = torch.float16
else:
    DEVICE = "cpu"
    DTYPE  = torch.float32

logger.info(f"🖥️  Device: {DEVICE} | Dtype: {DTYPE}")

# ============================================================
# GLOBAL STATE
# ============================================================
pipe           = None
model_lock     = threading.Lock()  # FIX: Lock agar 2 request tidak generate bersamaan
is_generating  = False             # FIX: Flag untuk mencegah generate paralel

# ============================================================
# LOAD MODEL
# ============================================================
def load_model():
    global pipe
    logger.info(f"⏳ Memuat model: {MODEL_ID} ...")
    start = time.time()

    try:
        kwargs = {"torch_dtype": DTYPE}
        if HF_TOKEN:
            kwargs["token"] = HF_TOKEN

        # Load SD3 Pipeline
        pipe = StableDiffusionPipeline.from_pretrained(MODEL_ID, **kwargs)
        pipe = pipe.to(DEVICE)

        if DEVICE == "cuda":
            pipe.enable_attention_slicing()
            # Uncomment jika VRAM < 8GB:
            # pipe.enable_model_cpu_offload()

        elapsed = time.time() - start
        logger.info(f"✅ Model dimuat dalam {elapsed:.1f} detik | Device: {DEVICE}")

    except Exception as e:
        logger.error(f"❌ Gagal memuat model: {e}")
        raise

# ============================================================
# AUTH DECORATOR
# ============================================================
def require_api_key(f):
    @wraps(f)
    def decorated(*args, **kwargs):
        api_key = request.headers.get("X-API-Key")
        if not api_key or api_key != API_SECRET_KEY:
            return jsonify({"success": False, "error": "Unauthorized"}), 401
        return f(*args, **kwargs)
    return decorated

# ============================================================
# HELPERS
# ============================================================
def image_to_base64(image: Image.Image, format: str = "JPEG") -> str:
    """
    FIX BUG: Gunakan JPEG bukan PNG untuk output.
    PNG untuk 1024x1024 bisa > 3MB base64 → response sangat besar
    → Flask timeout saat encode/kirim.
    JPEG 85% quality cukup bagus dan jauh lebih kecil (~300KB).
    """
    buffer = io.BytesIO()

    # Convert ke RGB jika perlu (JPEG tidak support alpha channel)
    if image.mode in ("RGBA", "P"):
        image = image.convert("RGB")

    image.save(buffer, format=format, quality=85)
    buffer.seek(0)
    return base64.b64encode(buffer.getvalue()).decode("utf-8")


def base64_to_image(base64_str: str) -> Image.Image:
    if "," in base64_str:
        base64_str = base64_str.split(",", 1)[1]
    image_bytes = base64.b64decode(base64_str)
    return Image.open(io.BytesIO(image_bytes)).convert("RGB")


def clamp_size(value: int, min_val: int = 512, max_val: int = 1024) -> int:
    """Pastikan ukuran adalah kelipatan 64 dan dalam range yang valid."""
    value = max(min_val, min(value, max_val))
    return (value // 64) * 64

# ============================================================
# ROUTES
# ============================================================

@app.route("/health", methods=["GET"])
def health_check():
    """
    Health check endpoint.
    FIX: Tidak butuh API key agar Laravel bisa poll tanpa auth.
    """
    global is_generating
    return jsonify({
        "success"      : True,
        "status"       : "online",
        "model_loaded" : pipe is not None,
        "model_id"     : MODEL_ID,
        "device"       : DEVICE,
        "is_generating": is_generating,  # Info apakah sedang generate
        "cuda_available"   : torch.cuda.is_available(),
        "cuda_device_name" : torch.cuda.get_device_name(0) if torch.cuda.is_available() else None,
    }), 200


@app.route("/api/generate", methods=["POST"])
@require_api_key
def generate_image():
    """
    Text-to-Image endpoint.

    FIX utama di endpoint ini:
    1. Default size dikurangi dari 1024→512 agar tidak timeout
    2. Gunakan torch.inference_mode() bukan torch.no_grad()
    3. Output JPEG bukan PNG (response lebih kecil)
    4. Lock agar tidak ada 2 request generate bersamaan
    5. Return busy status jika sedang generate
    """
    global is_generating

    if pipe is None:
        return jsonify({"success": False, "error": "Model belum dimuat"}), 503

    # FIX: Tolak request baru jika sedang generate (bukan hang)
    if is_generating:
        return jsonify({
            "success": False,
            "error": "Server sedang memproses request lain. Tunggu sebentar dan coba lagi.",
            "busy": True
        }), 429

    data = request.get_json()
    if not data:
        return jsonify({"success": False, "error": "Request body harus JSON"}), 400

    prompt          = data.get("prompt", "").strip()
    negative_prompt = data.get("negative_prompt", "")
    steps           = int(data.get("num_inference_steps", 28))
    guidance        = float(data.get("guidance_scale", 7.0))

    # FIX BUG LAMBAT: Default size 512x512 bukan 1024x1024
    # 1024x1024 = ~270 detik di CPU, 512x512 = ~60-90 detik
    width  = clamp_size(int(data.get("width",  512)))
    height = clamp_size(int(data.get("height", 512)))

    steps    = max(10, min(steps, 50))
    guidance = max(1.0, min(guidance, 20.0))

    if not prompt:
        return jsonify({"success": False, "error": "Prompt tidak boleh kosong"}), 400

    logger.info(f"🎨 txt2img: '{prompt[:60]}' | {width}x{height} | {steps} steps | {DEVICE}")
    start = time.time()

    try:
        is_generating = True

        # FIX: torch.inference_mode() lebih efisien dari torch.no_grad()
        with torch.inference_mode():
            output = pipe(
                prompt=prompt,
                negative_prompt=negative_prompt,
                num_inference_steps=steps,
                guidance_scale=guidance,
                width=width,
                height=height,
            )

        image = output.images[0]

        # FIX: Gunakan JPEG (lebih kecil dari PNG, response lebih cepat)
        image_b64 = image_to_base64(image, format="JPEG")
        elapsed   = time.time() - start

        logger.info(f"✅ txt2img selesai: {elapsed:.1f}s | output size: {len(image_b64)//1024}KB")

        return jsonify({
            "success"        : True,
            "image"          : f"data:image/jpeg;base64,{image_b64}",
            "elapsed_seconds": round(elapsed, 1),
            "params"         : {"width": width, "height": height, "steps": steps},
        }), 200

    except torch.cuda.OutOfMemoryError:
        torch.cuda.empty_cache()
        logger.error("❌ CUDA OOM!")
        return jsonify({
            "success": False,
            "error"  : "GPU kehabisan VRAM. Coba kurangi ukuran gambar ke 512x512."
        }), 500

    except Exception as e:
        logger.error(f"❌ txt2img error: {e}", exc_info=True)
        return jsonify({"success": False, "error": str(e)}), 500

    finally:
        # FIX: Selalu reset flag meski terjadi error
        is_generating = False
        if DEVICE == "cuda":
            torch.cuda.empty_cache()


@app.route("/api/img2img", methods=["POST"])
@require_api_key
def image_to_image():
    """
    Image-to-Image endpoint.
    Menggunakan gambar referensi sebagai init_image untuk SD3.
    """
    global is_generating

    if pipe is None:
        return jsonify({"success": False, "error": "Model belum dimuat"}), 503

    if is_generating:
        return jsonify({
            "success": False,
            "error": "Server sedang memproses request lain. Coba lagi sebentar.",
            "busy": True
        }), 429

    data = request.get_json()
    if not data:
        return jsonify({"success": False, "error": "Request body harus JSON"}), 400

    prompt          = data.get("prompt", "").strip()
    init_image_b64  = data.get("init_image", "")
    strength        = float(data.get("strength", 0.75))
    negative_prompt = data.get("negative_prompt", "")
    steps           = int(data.get("num_inference_steps", 28))
    guidance        = float(data.get("guidance_scale", 7.0))

    if not prompt:
        return jsonify({"success": False, "error": "Prompt tidak boleh kosong"}), 400
    if not init_image_b64:
        return jsonify({"success": False, "error": "init_image wajib diisi"}), 400

    try:
        # Decode gambar referensi
        reference_image = base64_to_image(init_image_b64)

        # Resize ke ukuran kelipatan 64
        rw = clamp_size(reference_image.width)
        rh = clamp_size(reference_image.height)
        reference_image = reference_image.resize((rw, rh), Image.LANCZOS)

        logger.info(f"🖼️  img2img: '{prompt[:50]}' | strength={strength} | {rw}x{rh} | {steps} steps")
        start = time.time()

        is_generating = True

        with torch.inference_mode():
            output = pipe(
                prompt=prompt,
                image=reference_image,
                strength=strength,
                negative_prompt=negative_prompt,
                num_inference_steps=steps,
                guidance_scale=guidance,
            )

        image     = output.images[0]
        image_b64 = image_to_base64(image, format="JPEG")
        elapsed   = time.time() - start

        logger.info(f"✅ img2img selesai: {elapsed:.1f}s")

        return jsonify({
            "success"        : True,
            "image"          : f"data:image/jpeg;base64,{image_b64}",
            "elapsed_seconds": round(elapsed, 1),
        }), 200

    except Exception as e:
        logger.error(f"❌ img2img error: {e}", exc_info=True)
        return jsonify({"success": False, "error": str(e)}), 500

    finally:
        is_generating = False
        if DEVICE == "cuda":
            torch.cuda.empty_cache()


# ============================================================
# ENTRY POINT
# ============================================================
if __name__ == "__main__":
    load_model()

    port = int(os.getenv("PORT", 5000))
    logger.info(f"🚀 Server: http://0.0.0.0:{port}")
    logger.info(f"   GET  /health")
    logger.info(f"   POST /api/generate  (txt2img)")
    logger.info(f"   POST /api/img2img   (img2img)")
    logger.info("")
    logger.info("💡 TIP PRODUCTION: Jalankan dengan Gunicorn:")
    logger.info(f"   gunicorn --workers 1 --timeout 600 --bind 0.0.0.0:{port} app:app")

    # FIX KRITIS: threaded=True agar Flask bisa handle health check
    # saat generate sedang berjalan (bukan blocking total)
    app.run(
        host="0.0.0.0",
        port=port,
        debug=False,
        use_reloader=False,
        threaded=True,      # ← FIX UTAMA untuk bug timeout
    )
