"""
================================================================
FILE: python-server/app.py
================================================================
Server Python (Flask) yang menjalankan Stable Diffusion 3
dan menyediakan REST API untuk dipanggil oleh Laravel.

ARSITEKTUR:
  Laravel (PHP) ──HTTP──► Flask (Python) ──► SD3 Model (GPU)
                   POST /generate          Hugging Face Diffusers

CARA MENJALANKAN:
  1. pip install -r requirements.txt
  2. python app.py

SERVER akan berjalan di: http://localhost:5000

ENDPOINT:
  GET  /health       → Cek status server & model
  POST /generate     → Generate gambar dari prompt
  POST /img2img      → Image-to-image (bonus)
================================================================
"""

import io
import os
import base64
import logging
import time
from functools import wraps

import torch
from flask import Flask, request, jsonify
from flask_cors import CORS
from diffusers import StableDiffusionPipeline, StableDiffusionImg2ImgPipeline
from PIL import Image

# ============================================================
# KONFIGURASI LOGGING
# ============================================================
logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s [%(levelname)s] %(message)s",
    datefmt="%Y-%m-%d %H:%M:%S"
)
logger = logging.getLogger(__name__)

# ============================================================
# KONFIGURASI APLIKASI
# ============================================================
app = Flask(__name__)

# CORS: Izinkan request dari Laravel (localhost:8000)
# Ubah origin ini sesuai URL Laravel Anda di production!
CORS(app, resources={
    r"/api/*": {
        "origins": [
            "http://localhost:8000",
            "http://127.0.0.1:8000",
            os.getenv("LARAVEL_URL", "http://localhost:8000")
        ]
    }
})

# ============================================================
# KONFIGURASI MODEL & API KEY
# ============================================================
# Secret key untuk autentikasi request dari Laravel
# Harus sama dengan PYTHON_API_SECRET di .env Laravel!
API_SECRET_KEY = os.getenv("PYTHON_API_SECRET", "ganti-dengan-secret-key-anda")

# ID model Hugging Face yang digunakan
MODEL_ID = os.getenv("SD3_MODEL_ID", "runwayml/stable-diffusion-v1-5")

# Token Hugging Face (diperlukan untuk model yang membutuhkan akses)
HF_TOKEN = os.getenv("HF_TOKEN", "")

# Deteksi device yang tersedia: CUDA (GPU) > MPS (Apple) > CPU
if torch.cuda.is_available():
    DEVICE = "cuda"
    DTYPE  = torch.float16  # float16 hemat VRAM, cukup untuk inference
elif torch.backends.mps.is_available():
    DEVICE = "mps"          # Apple Silicon (M1/M2/M3)
    DTYPE  = torch.float16
else:
    DEVICE = "cpu"
    DTYPE  = torch.float32  # CPU tidak support float16

logger.info(f"🖥️  Device: {DEVICE} | Dtype: {DTYPE}")

# ============================================================
# LOAD MODEL (dilakukan sekali saat server start)
# ============================================================
# Model dimuat ke memori saat startup supaya setiap request
# tidak perlu loading ulang (latency sangat berkurang).
pipe = None  # Global variable untuk pipeline

def load_model():
    """
    Memuat model Stable Diffusion 3 ke memori GPU/CPU.
    Dipanggil sekali saat server pertama kali start.
    """
    global pipe
    logger.info(f"⏳ Memuat model: {MODEL_ID} ...")
    start = time.time()

    try:
        # Load pipeline SD3
        # from_pretrained() akan download model dari HF Hub jika belum ada
        # Model akan di-cache di ~/.cache/huggingface/hub/
        kwargs = {
            "torch_dtype": DTYPE,
        }

        # Tambahkan token jika ada (untuk model yang perlu akses)
        if HF_TOKEN:
            kwargs["token"] = HF_TOKEN

        pipe = StableDiffusionPipeline.from_pretrained(MODEL_ID, **kwargs)

        # Pindahkan model ke device yang tersedia
        pipe = pipe.to(DEVICE)

        # Aktifkan memory efficiency (opsional, bagus untuk GPU dengan VRAM terbatas)
        if DEVICE == "cpu":
            pipe.enable_attention_slicing()
        if DEVICE == "cuda":
            # Kurangi penggunaan VRAM dengan teknik attention slicing
            pipe.enable_attention_slicing()

            # Uncomment jika VRAM sangat terbatas (< 8GB):
            # pipe.enable_sequential_cpu_offload()

        elapsed = time.time() - start
        logger.info(f"✅ Model berhasil dimuat dalam {elapsed:.1f} detik!")

    except Exception as e:
        logger.error(f"❌ Gagal memuat model: {e}")
        logger.error("Pastikan Anda sudah: pip install -U diffusers transformers accelerate")
        raise

# ============================================================
# MIDDLEWARE: Autentikasi
# ============================================================
def require_api_key(f):
    """
    Decorator untuk memvalidasi API key di setiap request.
    Laravel harus mengirim header: X-API-Key: {API_SECRET_KEY}
    """
    @wraps(f)
    def decorated_function(*args, **kwargs):
        api_key = request.headers.get("X-API-Key")

        if not api_key or api_key != API_SECRET_KEY:
            logger.warning(f"⛔ Unauthorized request dari {request.remote_addr}")
            return jsonify({
                "success": False,
                "error": "Unauthorized: API key tidak valid"
            }), 401

        return f(*args, **kwargs)
    return decorated_function

# ============================================================
# HELPER FUNCTIONS
# ============================================================
def image_to_base64(image: Image.Image, format: str = "PNG") -> str:
    """
    Mengkonversi PIL Image ke string Base64.

    Args:
        image: PIL Image object
        format: Format output ('PNG' atau 'JPEG')

    Returns:
        String base64 dari gambar
    """
    buffer = io.BytesIO()
    image.save(buffer, format=format)
    buffer.seek(0)
    return base64.b64encode(buffer.getvalue()).decode("utf-8")


def base64_to_image(base64_str: str) -> Image.Image:
    """
    Mengkonversi string Base64 ke PIL Image.

    Args:
        base64_str: String base64 (dengan atau tanpa prefix data:image/...)

    Returns:
        PIL Image object
    """
    # Hapus prefix data URL jika ada (contoh: "data:image/png;base64,...")
    if "," in base64_str:
        base64_str = base64_str.split(",", 1)[1]

    image_bytes = base64.b64decode(base64_str)
    return Image.open(io.BytesIO(image_bytes)).convert("RGB")

# ============================================================
# ROUTES / ENDPOINT
# ============================================================

@app.route("/health", methods=["GET"])
def health_check():
    """
    Endpoint untuk mengecek status server.
    Laravel bisa polling endpoint ini untuk memastikan
    Python server aktif sebelum mengirim request generate.

    Response: JSON dengan info status server
    """
    model_loaded = pipe is not None

    return jsonify({
        "success": True,
        "status": "online",
        "model_loaded": model_loaded,
        "model_id": MODEL_ID,
        "device": DEVICE,
        "cuda_available": torch.cuda.is_available(),
        "cuda_device_name": torch.cuda.get_device_name(0) if torch.cuda.is_available() else None,
    }), 200


@app.route("/api/generate", methods=["POST"])
@require_api_key
def generate_image():
    """
    Endpoint utama: Text-to-Image generation.

    Menerima JSON dari Laravel:
    {
        "prompt": "A beautiful sunset over mountains...",
        "negative_prompt": "blurry, low quality...",  (opsional)
        "num_inference_steps": 28,                     (opsional, default: 28)
        "guidance_scale": 7.0,                         (opsional, default: 7.0)
        "width": 1024,                                 (opsional, default: 1024)
        "height": 1024                                 (opsional, default: 1024)
    }

    Mengembalikan JSON:
    {
        "success": true,
        "image": "data:image/png;base64,...",
        "elapsed_seconds": 12.5
    }
    """
    if pipe is None:
        return jsonify({
            "success": False,
            "error": "Model belum dimuat. Server mungkin masih dalam proses startup."
        }), 503

    # ----------------------------------------------------------
    # Parse request body
    # ----------------------------------------------------------
    data = request.get_json()

    if not data:
        return jsonify({"success": False, "error": "Request body harus berupa JSON"}), 400

    # Ambil parameter dengan nilai default yang aman
    prompt          = data.get("prompt", "").strip()
    negative_prompt = data.get("negative_prompt", "")
    steps           = int(data.get("num_inference_steps", 28))
    guidance        = float(data.get("guidance_scale", 7.0))
    width           = int(data.get("width", 1024))
    height          = int(data.get("height", 1024))

    # Validasi input
    if not prompt:
        return jsonify({"success": False, "error": "Prompt tidak boleh kosong"}), 400

    # Batasi parameter ke range yang aman
    steps    = max(10, min(steps, 50))       # Antara 10-50 langkah
    guidance = max(1.0, min(guidance, 20.0)) # Antara 1.0-20.0
    width    = max(512, min(width, 1536))    # Antara 512-1536px
    height   = max(512, min(height, 1536))  # Antara 512-1536px

    # Pastikan width dan height merupakan kelipatan 64 (persyaratan SD3)
    width  = (width // 64) * 64
    height = (height // 64) * 64

    logger.info(f"🎨 Generating: '{prompt[:60]}...' | {width}x{height} | {steps} steps")
    start = time.time()

    try:
        # --------------------------------------------------
        # JALANKAN MODEL
        # --------------------------------------------------
        # torch.no_grad() menonaktifkan gradient calculation
        # untuk menghemat memori saat inference (bukan training)
        with torch.no_grad():
            output = pipe(
                prompt=prompt,
                negative_prompt=negative_prompt,
                num_inference_steps=steps,
                guidance_scale=guidance,
                width=width,
                height=height,
            )

        # Ambil gambar pertama dari output
        image = output.images[0]

        # Konversi ke Base64 untuk dikirim via JSON
        image_b64 = image_to_base64(image, format="PNG")

        elapsed = time.time() - start
        logger.info(f"✅ Selesai dalam {elapsed:.1f} detik")

        return jsonify({
            "success": True,
            "image": f"data:image/png;base64,{image_b64}",
            "elapsed_seconds": round(elapsed, 1),
            "params": {
                "width": width,
                "height": height,
                "steps": steps,
                "guidance_scale": guidance,
            }
        }), 200

    except torch.cuda.OutOfMemoryError:
        logger.error("❌ CUDA out of memory!")
        torch.cuda.empty_cache()  # Bersihkan cache GPU
        return jsonify({
            "success": False,
            "error": "GPU kehabisan memori. Coba kurangi ukuran gambar (width/height) atau jumlah steps."
        }), 500

    except Exception as e:
        logger.error(f"❌ Error saat generate: {e}", exc_info=True)
        return jsonify({
            "success": False,
            "error": f"Terjadi kesalahan: {str(e)}"
        }), 500


@app.route("/api/img2img", methods=["POST"])
@require_api_key
def image_to_image():
    """
    Endpoint bonus: Image-to-Image generation.
    Menggunakan gambar referensi sebagai base, lalu dimodifikasi
    sesuai prompt. Ini adalah true img2img!

    Menerima JSON:
    {
        "prompt": "...",
        "init_image": "data:image/png;base64,...",  ← gambar referensi (base64)
        "strength": 0.75,    ← seberapa besar perubahan (0.0-1.0)
        "negative_prompt": "...",
        "num_inference_steps": 28,
        "guidance_scale": 7.0
    }
    """
    if pipe is None:
        return jsonify({"success": False, "error": "Model belum dimuat"}), 503

    data = request.get_json()
    if not data:
        return jsonify({"success": False, "error": "Request body harus berupa JSON"}), 400

    prompt      = data.get("prompt", "").strip()
    init_image  = data.get("init_image", "")
    strength    = float(data.get("strength", 0.75))
    negative_prompt = data.get("negative_prompt", "")
    steps       = int(data.get("num_inference_steps", 28))
    guidance    = float(data.get("guidance_scale", 7.0))

    if not prompt:
        return jsonify({"success": False, "error": "Prompt tidak boleh kosong"}), 400

    if not init_image:
        return jsonify({"success": False, "error": "init_image (base64) wajib diisi"}), 400

    try:
        # Decode gambar referensi dari Base64
        reference_image = base64_to_image(init_image)

        # Resize ke ukuran yang didukung (SD3 perlu kelipatan 64)
        ref_width, ref_height = reference_image.size
        ref_width  = (ref_width  // 64) * 64
        ref_height = (ref_height // 64) * 64
        reference_image = reference_image.resize((ref_width, ref_height))

        logger.info(f"🖼️  img2img: '{prompt[:50]}...' | strength={strength} | {ref_width}x{ref_height}")
        start = time.time()

        with torch.no_grad():
            # Gunakan pipe yang sama dengan mode img2img
            # SD3 mendukung img2img via parameter image & strength
            output = pipe(
                prompt=prompt,
                image=reference_image,           # Gambar referensi
                strength=strength,               # 0.0 = sama persis, 1.0 = bebas total
                negative_prompt=negative_prompt,
                num_inference_steps=steps,
                guidance_scale=guidance,
            )

        image     = output.images[0]
        image_b64 = image_to_base64(image)
        elapsed   = time.time() - start

        logger.info(f"✅ img2img selesai dalam {elapsed:.1f} detik")

        return jsonify({
            "success": True,
            "image": f"data:image/png;base64,{image_b64}",
            "elapsed_seconds": round(elapsed, 1),
        }), 200

    except Exception as e:
        logger.error(f"❌ img2img error: {e}", exc_info=True)
        return jsonify({"success": False, "error": str(e)}), 500


# ============================================================
# ENTRY POINT
# ============================================================
if __name__ == "__main__":
    # Load model saat startup
    load_model()

    port = int(os.getenv("PORT", 5000))
    logger.info(f"🚀 Python AI Server berjalan di http://0.0.0.0:{port}")
    logger.info(f"📡 Endpoint tersedia:")
    logger.info(f"   GET  http://localhost:{port}/health")
    logger.info(f"   POST http://localhost:{port}/api/generate")
    logger.info(f"   POST http://localhost:{port}/api/img2img")

    # debug=False WAJIB di production untuk menghindari double model load
    app.run(
        host="0.0.0.0",
        port=port,
        debug=False,
        use_reloader=False  # Penting: mencegah model dimuat 2x
    )
