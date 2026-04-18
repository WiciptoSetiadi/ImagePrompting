# 🎨 AI Image Redesigner — Laravel 11

Aplikasi web yang memungkinkan pengguna mengunggah gambar referensi dan mendeskripsikan visi kreatif mereka, lalu AI (Stable Diffusion via Hugging Face) akan menghasilkan gambar baru yang terinspirasi dari input tersebut.

---

## 📋 Daftar Isi
- [Prasyarat](#-prasyarat)
- [Instalasi Cepat](#-instalasi-cepat)
- [Konfigurasi API Token](#-konfigurasi-api-token)
- [Struktur File](#-struktur-file)
- [Cara Kerja Aplikasi](#-cara-kerja-aplikasi)
- [Konfigurasi Lanjutan](#-konfigurasi-lanjutan)
- [Troubleshooting](#-troubleshooting)
- [Catatan Penting](#-catatan-penting)

---

## ✅ Prasyarat

Sebelum memulai, pastikan sistem Anda memiliki:

| Kebutuhan | Versi Minimum |
|-----------|---------------|
| PHP       | 8.2+          |
| Laravel   | 11.x          |
| Composer  | 2.x           |
| Extension PHP | `fileinfo`, `gd` atau `imagick` |

---

## 🚀 Instalasi Cepat

### Langkah 1: Buat atau buka project Laravel Anda

```bash
# Jika belum punya project Laravel:
composer create-project laravel/laravel ai-image-redesigner
cd ai-image-redesigner

# Jika sudah punya project, masuk ke direktori project:
cd nama-project-laravel-anda
```

### Langkah 2: Copy file-file yang disediakan

Salin setiap file ke lokasi yang tepat sesuai tabel berikut:

| File yang Disediakan       | Letakkan di                                        |
|----------------------------|----------------------------------------------------|
| `routes_web.php`           | `routes/web.php` *(timpa isi yang lama)*           |
| `ComicController.php`      | `app/Http/Controllers/ComicController.php`         |
| `generator.blade.php`      | `resources/views/generator.blade.php`              |

### Langkah 3: Konfigurasi file `.env`

```bash
# Salin file .env contoh (jika belum ada .env)
cp .env.example .env

# Generate application key
php artisan key:generate
```

Buka file `.env` dan tambahkan baris berikut:

```env
# Tambahkan di bagian bawah file .env
HF_API_TOKEN=hf_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
```

> 📌 Lihat bagian [Konfigurasi API Token](#-konfigurasi-api-token) untuk cara mendapatkan token.

### Langkah 4: Jalankan aplikasi

```bash
php artisan serve
```

Buka browser dan akses: **http://localhost:8000**

---

## 🔑 Konfigurasi API Token

### Cara mendapatkan Hugging Face API Token (GRATIS):

1. Kunjungi **https://huggingface.co** dan buat akun (gratis)
2. Klik foto profil Anda → **Settings**
3. Di menu kiri, klik **Access Tokens**
4. Klik **"New token"**
5. Beri nama token (contoh: `laravel-app`), pilih role **"Read"**
6. Klik **"Generate a token"**
7. Salin token yang dihasilkan (dimulai dengan `hf_...`)
8. Tempelkan ke file `.env`:

```env
HF_API_TOKEN=hf_AbCdEfGhIjKlMnOpQrStUvWxYz123456
```

> ⚠️ **PENTING**: Jangan pernah commit file `.env` ke Git! File ini sudah ada di `.gitignore` secara default.

---

## 📁 Struktur File

```
project-laravel/
│
├── routes/
│   └── web.php                          ← Route URL aplikasi
│
├── app/
│   └── Http/
│       └── Controllers/
│           └── ComicController.php      ← Logic backend & API call
│
├── resources/
│   └── views/
│       └── generator.blade.php          ← Halaman UI (Blade + Tailwind)
│
└── .env                                 ← Konfigurasi (termasuk API token)
```

---

## 🔄 Cara Kerja Aplikasi

```
User mengisi form (prompt + upload gambar)
        │
        ▼
Browser mengirim POST request ke /generate
        │
        ▼
ComicController@generate() dipanggil
        │
        ├─► Validasi input (prompt & file)
        │
        ├─► Gambar dikonversi ke Base64 (untuk referensi ukuran/info)
        │
        ├─► Prompt diperkaya dengan kata kunci kualitas
        │
        ├─► HTTP POST ke Hugging Face API
        │   Authorization: Bearer {HF_API_TOKEN}
        │
        ├─► Respons API (binary PNG) dikonversi ke Base64
        │
        └─► Redirect ke halaman utama dengan session flash
                │
                ▼
        generator.blade.php menampilkan gambar hasil
```

---

## ⚙️ Konfigurasi Lanjutan

### Mengganti Model AI

Buka `app/Http/Controllers/ComicController.php` dan ubah konstanta `MODEL_URL`:

```php
// Model yang tersedia di Hugging Face:

// Stable Diffusion 2.1 (default, detail tinggi)
private const MODEL_URL = 'https://api-inference.huggingface.co/models/stabilityai/stable-diffusion-2-1';

// Stable Diffusion v1.5 (lebih cepat)
private const MODEL_URL = 'https://api-inference.huggingface.co/models/runwayml/stable-diffusion-v1-5';

// SDXL (kualitas terbaik, paling lambat)
private const MODEL_URL = 'https://api-inference.huggingface.co/models/stabilityai/stable-diffusion-xl-base-1.0';
```

### Menyesuaikan Parameter Generasi

Di dalam method `generate()`, ubah bagian `parameters`:

```php
'parameters' => [
    'negative_prompt'     => $negativePrompt,
    'num_inference_steps' => 30,   // Range: 20-50 (lebih tinggi = lebih detail)
    'guidance_scale'      => 7.5,  // Range: 1-20 (lebih tinggi = lebih ikuti prompt)
    'width'               => 512,  // Harus kelipatan 64: 256, 512, 768, 1024
    'height'              => 512,  // Harus kelipatan 64: 256, 512, 768, 1024
],
```

### Timeout & Retry

```php
->timeout(120) // Ubah jika koneksi sering timeout (dalam detik)
->retry(2, 5000) // Coba ulang 2x dengan jeda 5000ms (5 detik)
```

---

## 🔧 Troubleshooting

### ❌ "API Token belum dikonfigurasi"
- Pastikan `HF_API_TOKEN` sudah diisi di file `.env`
- Jalankan `php artisan config:clear` setelah mengubah `.env`

### ⏳ "Model sedang loading / cold start"
- Ini **normal** untuk akun Hugging Face gratis
- Model perlu "dipanaskan" setelah tidak aktif beberapa waktu
- Tunggu 20-30 detik dan kirim ulang request

### 🌐 "Gagal terhubung ke Hugging Face API"
- Periksa koneksi internet
- Coba akses `https://huggingface.co` di browser
- Periksa apakah ada firewall yang memblokir

### ⚡ "Rate limit tercapai"
- Akun Hugging Face gratis memiliki batas request per hari
- Tunggu beberapa jam atau upgrade ke akun berbayar

### 🔑 "API Token tidak valid"
- Pastikan token dimulai dengan `hf_`
- Cek apakah token masih aktif di dashboard Hugging Face
- Generate token baru jika perlu

### 📦 "Call to undefined function file_get_contents()"
- Aktifkan extension `allow_url_fopen` di `php.ini`
- Atau aktifkan extension `fileinfo`

### 🖼️ Gambar tidak muncul setelah generate
- Cek `storage/logs/laravel.log` untuk pesan error detail
- Pastikan session driver berfungsi (`php artisan session:table` jika menggunakan database)

---

## 📝 Catatan Penting

### Batasan Hugging Face API Gratis
- ⏱️ **Rate limit**: ~100-200 request per hari
- 🐢 **Cold start**: 20-60 detik jika model tidak aktif
- 📦 **Ukuran output**: Maksimal 512x512px untuk tier gratis
- 🔒 **Tidak ada SLA**: Tidak ada jaminan uptime

### Tentang Image-to-Image (img2img)
Model Stable Diffusion via Hugging Face Inference API (tier gratis) **tidak mendukung** endpoint img2img secara langsung. Aplikasi ini menggunakan pendekatan **text-to-image yang diperkaya** — gambar yang diunggah digunakan sebagai referensi visual oleh user, sementara promptnya yang memberi panduan utama ke AI.

Untuk img2img sejati, pertimbangkan:
- **Hugging Face Spaces** (AUTOMATIC1111 WebUI)
- **Replicate API** (`stability-ai/sdxl`)
- **Stability AI API** (endpoint `/v1/generation/*/image-to-image`)

### Keamanan
- ✅ API Token disimpan di `.env` (tidak di kode)
- ✅ Validasi file upload (tipe & ukuran)
- ✅ CSRF protection aktif
- ✅ Input validation di server side

---

## 📄 Lisensi

MIT License — Bebas digunakan untuk project personal maupun komersial.
