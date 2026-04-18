# 🔗 Integrasi Laravel + Python (Stable Diffusion 3)

Panduan lengkap menghubungkan Laravel 11 (frontend) dengan Python Flask (backend AI) yang menjalankan model **Stable Diffusion 3 Medium** secara lokal.

---

## 🏗️ Arsitektur Sistem

```
┌──────────────────────────────────────────────────────────────┐
│                    Browser (User)                            │
│         http://localhost:8000                                │
└────────────────────┬─────────────────────────────────────────┘
                     │ HTTP (Form Submit)
                     ▼
┌──────────────────────────────────────────────────────────────┐
│               Laravel 11 (PHP Server)                        │
│               Port: 8000                                     │
│                                                              │
│  ┌─────────────────────────────────────┐                    │
│  │ ComicController                     │                    │
│  │  ├── index()        → tampilkan UI │                    │
│  │  ├── generate()     → proses form  │                    │
│  │  └── healthCheck()  → cek Python   │                    │
│  └─────────────────────────────────────┘                    │
└────────────────────┬─────────────────────────────────────────┘
                     │ HTTP POST + X-API-Key header
                     │ JSON payload (prompt + base64 image)
                     ▼
┌──────────────────────────────────────────────────────────────┐
│              Python Flask Server                             │
│              Port: 5000                                      │
│                                                              │
│  ┌─────────────────────────────────────┐                    │
│  │ Endpoints:                          │                    │
│  │  GET  /health         → status      │                    │
│  │  POST /api/generate   → txt2img     │                    │
│  │  POST /api/img2img    → img2img     │                    │
│  └─────────────────────────────────────┘                    │
└────────────────────┬─────────────────────────────────────────┘
                     │ PyTorch / Diffusers
                     ▼
┌──────────────────────────────────────────────────────────────┐
│         Stable Diffusion 3 Medium (Model)                    │
│         stabilityai/stable-diffusion-3-medium-diffusers      │
│                                                              │
│         Device: CUDA (GPU) / MPS (Apple) / CPU              │
└──────────────────────────────────────────────────────────────┘
```

---

## ✅ Prasyarat

### Untuk Python Server
| Kebutuhan | Spesifikasi |
|-----------|-------------|
| Python    | 3.10+       |
| GPU       | NVIDIA 8GB+ VRAM (untuk SD3 optimal) |
| RAM       | 16GB+ (CPU mode) |
| Storage   | ~10GB (untuk download model) |

> ⚠️ SD3 Medium membutuhkan ~5GB VRAM minimum. Jika GPU tidak cukup, gunakan CPU (sangat lambat ~5-15 menit/gambar).

### Untuk Laravel
| Kebutuhan | Versi |
|-----------|-------|
| PHP       | 8.2+  |
| Laravel   | 11.x  |
| Composer  | 2.x   |

---

## 🚀 Setup Python Server

### 1. Buat virtual environment
```bash
# Buat folder python server
mkdir python-server && cd python-server

# Buat virtual environment (sangat dianjurkan!)
python -m venv venv

# Aktifkan virtual environment
# Linux/Mac:
source venv/bin/activate
# Windows:
venv\Scripts\activate
```

### 2. Install PyTorch (pilih sesuai hardware)

```bash
# Untuk NVIDIA GPU (CUDA 12.1):
pip install torch torchvision --index-url https://download.pytorch.org/whl/cu121

# Untuk Apple Silicon (M1/M2/M3):
pip install torch torchvision

# Untuk CPU only:
pip install torch torchvision --index-url https://download.pytorch.org/whl/cpu
```

### 3. Install dependensi lainnya
```bash
pip install -r requirements.txt
```

### 4. Terima license model SD3

SD3 adalah model **restricted** — Anda harus menyetujui lisensi terlebih dahulu:

1. Kunjungi: https://huggingface.co/stabilityai/stable-diffusion-3-medium-diffusers
2. Login ke akun Hugging Face Anda
3. Klik **"Agree and access repository"**
4. Buat Access Token di: https://huggingface.co/settings/tokens

### 5. Konfigurasi `.env` Python
```bash
cp .env.example .env
```

Edit `.env`:
```env
PORT=5000
PYTHON_API_SECRET=buat-secret-key-acak-dan-panjang-minimal-32-karakter
SD3_MODEL_ID=stabilityai/stable-diffusion-3-medium-diffusers
HF_TOKEN=hf_xxxxxxxxxxxxxxxxxxxxxxxx
LARAVEL_URL=http://localhost:8000
```

### 6. Jalankan server
```bash
python app.py
```

Output yang diharapkan:
```
2024-01-01 12:00:00 [INFO] 🖥️  Device: cuda | Dtype: torch.float16
2024-01-01 12:00:00 [INFO] ⏳ Memuat model: stabilityai/stable-diffusion-3-medium-diffusers ...
# (Proses download model pertama kali: ~5-10 menit)
2024-01-01 12:05:30 [INFO] ✅ Model berhasil dimuat dalam 330.2 detik!
2024-01-01 12:05:30 [INFO] 🚀 Python AI Server berjalan di http://0.0.0.0:5000
```

---

## 🔧 Setup Laravel

### 1. Copy file-file yang diupdate

| File | Letakkan di |
|------|-------------|
| `laravel-update/ComicController.php` | `app/Http/Controllers/ComicController.php` |
| `laravel-update/routes_web.php`      | `routes/web.php`                           |
| `laravel-update/generator.blade.php` | `resources/views/generator.blade.php`      |

### 2. Update `.env` Laravel

Tambahkan di file `.env` Laravel:
```env
# Python AI Server
PYTHON_AI_SERVER_URL=http://localhost:5000

# HARUS SAMA dengan PYTHON_API_SECRET di .env Python!
PYTHON_API_SECRET=buat-secret-key-acak-dan-panjang-minimal-32-karakter
```

### 3. Clear config cache
```bash
php artisan config:clear
php artisan cache:clear
```

### 4. Jalankan Laravel
```bash
php artisan serve
```

---

## 🧪 Cara Membuat Secret Key

Keduanya harus **sama persis**. Generate dengan cara:

```bash
# Cara 1: Python
python -c "import secrets; print(secrets.token_hex(32))"

# Cara 2: PHP / Laravel Tinker
php artisan tinker --execute="echo Str::random(64);"

# Cara 3: OpenSSL
openssl rand -hex 32
```

---

## ✅ Verifikasi Setup

### Test Python server langsung:
```bash
# Cek health endpoint
curl http://localhost:5000/health

# Expected response:
# {"cuda_available":true,"device":"cuda","model_id":"stabilityai/...","model_loaded":true,"status":"online","success":true}
```

```bash
# Test generate (butuh server running)
curl -X POST http://localhost:5000/api/generate \
  -H "X-API-Key: YOUR_SECRET_KEY_HERE" \
  -H "Content-Type: application/json" \
  -d '{"prompt": "A red cat", "num_inference_steps": 15, "width": 512, "height": 512}'
```

### Test dari Laravel:
1. Buka http://localhost:8000
2. Lihat indikator server di bagian atas: harus menunjukkan **"Online & Siap"** 🟢
3. Isi prompt dan klik Generate

---

## 🔍 Troubleshooting

### ❌ "CUDA out of memory"
```bash
# Kurangi ukuran output
# Di form: pilih 512x512
# Di app.py, kurangi default:
width  = int(data.get("width",  512))  # dari 1024 ke 512
height = int(data.get("height", 512))

# Atau aktifkan CPU offload di app.py:
pipe.enable_sequential_cpu_offload()
```

### ❌ "Tidak bisa terhubung ke Python server"
```bash
# Pastikan Python server berjalan
ps aux | grep python        # Linux/Mac
tasklist | findstr python   # Windows

# Cek firewall tidak memblokir port 5000
# Test koneksi langsung:
curl http://localhost:5000/health
```

### ❌ "401 Unauthorized"
- Pastikan `PYTHON_API_SECRET` di `.env` Laravel **sama persis** dengan `.env` Python
- Tidak ada spasi atau karakter tersembunyi

### ⏳ Download model lambat
```python
# Di app.py, tambahkan untuk resume download:
import os
os.environ["HF_HUB_ENABLE_HF_TRANSFER"] = "1"
# pip install hf-transfer
```

### ❌ "Repository not found / Access denied" untuk SD3
- Pastikan Anda sudah accept license di Hugging Face
- Pastikan `HF_TOKEN` terisi dan valid
- Token harus punya akses "Read"

---

## 🚢 Production Deployment

### Jalankan Python dengan Gunicorn (production WSGI server):
```bash
# Install gunicorn
pip install gunicorn

# Jalankan (single worker karena model di GPU)
gunicorn --workers 1 --timeout 300 --bind 0.0.0.0:5000 app:app
```

### Systemd service (Linux, agar server auto-restart):
```ini
# /etc/systemd/system/sd3-server.service
[Unit]
Description=Stable Diffusion 3 Flask Server
After=network.target

[Service]
User=ubuntu
WorkingDirectory=/home/ubuntu/python-server
Environment="PATH=/home/ubuntu/python-server/venv/bin"
ExecStart=/home/ubuntu/python-server/venv/bin/gunicorn --workers 1 --timeout 300 --bind 0.0.0.0:5000 app:app
Restart=always

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable sd3-server
sudo systemctl start sd3-server
```

---

## 📊 Perbandingan: Hugging Face API vs Python Lokal

| Aspek | HF API (Sebelumnya) | Python Lokal (Sekarang) |
|-------|---------------------|-------------------------|
| Rate limit | ~100-200/hari | Tidak terbatas |
| Biaya | Gratis (terbatas) | Listrik GPU saja |
| Kecepatan | 30-90 detik | 15-30 detik (GPU) |
| Img2img | ❌ Tidak | ✅ Ya |
| Kontrol | Terbatas | Penuh |
| Ketersediaan | Tergantung HF | Selama PC nyala |
| Setup | Mudah | Butuh GPU + setup |

---

## 📄 Lisensi

MIT License. Model Stable Diffusion 3 memiliki lisensi tersendiri dari Stability AI.
