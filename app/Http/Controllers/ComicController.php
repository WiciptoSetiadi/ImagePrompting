<?php

/**
 * ============================================================
 * FILE: app/Http/Controllers/ComicController.php  (UPDATED)
 * ============================================================
 * Versi terbaru: Controller Laravel yang memanggil Python
 * Flask server (bukan Hugging Face API langsung).
 *
 * ARSITEKTUR BARU:
 *   Browser → Laravel (PHP) → Python Flask → SD3 Model (GPU)
 *
 * Keuntungan:
 *   ✅ Model berjalan lokal (tidak ada rate limit)
 *   ✅ True img2img support (pakai gambar referensi sungguhan)
 *   ✅ Kontrol penuh atas parameter model
 *   ✅ Tidak ada biaya API per-request
 * ============================================================
 */

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ComicController extends Controller
{
    /**
     * URL Python Flask server yang menjalankan Stable Diffusion.
     * Diambil dari .env: PYTHON_AI_SERVER_URL
     *
     * Contoh nilai: http://localhost:5000
     * Untuk production: http://192.168.1.100:5000 atau https://ai.domain.com
     */
    private function getPythonServerUrl(): string
    {
        return rtrim(env('PYTHON_AI_SERVER_URL', 'http://localhost:5000'), '/');
    }

    /**
     * Secret key untuk autentikasi ke Python server.
     * Harus sama dengan PYTHON_API_SECRET di .env Python server!
     */
    private function getApiSecret(): string
    {
        return env('PYTHON_API_SECRET', '');
    }

    /**
     * -------------------------------------------------------
     * method: index()
     * Menampilkan halaman utama form generator.
     * -------------------------------------------------------
     */
    public function index()
    {
        return view('generator');
    }

    /**
     * -------------------------------------------------------
     * method: healthCheck()
     * Mengecek apakah Python server aktif dan model sudah dimuat.
     * Dipanggil via AJAX dari frontend sebelum submit form.
     *
     * Route: GET /health-check
     * -------------------------------------------------------
     */
    public function healthCheck()
    {
        try {
            $response = Http::timeout(5)
                ->get($this->getPythonServerUrl() . '/health');

            if ($response->successful()) {
                $data = $response->json();
                return response()->json([
                    'online'       => true,
                    'model_loaded' => $data['model_loaded'] ?? false,
                    'device'       => $data['device'] ?? 'unknown',
                    'model_id'     => $data['model_id'] ?? 'unknown',
                ]);
            }
        } catch (\Exception $e) {
            Log::warning('Python server health check gagal: ' . $e->getMessage());
        }

        return response()->json(['online' => false], 503);
    }

    /**
     * -------------------------------------------------------
     * method: generate()
     * Menerima form submission, mengirim ke Python server,
     * dan mengembalikan hasil gambar ke view.
     *
     * FLOW:
     *   1. Validasi input
     *   2. Konversi gambar upload ke Base64
     *   3. Kirim ke Python /api/img2img (jika ada gambar)
     *      atau /api/generate (jika hanya teks)
     *   4. Terima gambar Base64 dari Python
     *   5. Redirect ke halaman form dengan session flash
     * -------------------------------------------------------
     */
    public function generate(Request $request)
    {
        // ===================================================
        // LANGKAH 1: Validasi Input
        // ===================================================
        $validated = $request->validate([
            'prompt'         => 'required|string|max:500|min:3',
            'input_image'    => 'nullable|image|mimes:jpeg,png,jpg,webp|max:10240', // Max 10MB
            'strength'       => 'nullable|numeric|min:0.1|max:1.0',
            'steps'          => 'nullable|integer|min:10|max:50',
            'guidance_scale' => 'nullable|numeric|min:1|max:20',
            'width'          => 'nullable|integer|in:512,768,1024',
            'height'         => 'nullable|integer|in:512,768,1024',
        ], [
            'prompt.required' => 'Prompt tidak boleh kosong.',
            'prompt.max'      => 'Prompt maksimal 500 karakter.',
            'input_image.image' => 'File harus berupa gambar.',
            'input_image.max'   => 'Ukuran gambar maksimal 10MB.',
        ]);

        // ===================================================
        // LANGKAH 2: Cek konfigurasi
        // ===================================================
        $serverUrl = $this->getPythonServerUrl();
        $apiSecret = $this->getApiSecret();

        if (empty($apiSecret)) {
            return back()->withInput()->with('error',
                '⚙️ PYTHON_API_SECRET belum dikonfigurasi di .env Laravel.'
            );
        }

        // ===================================================
        // LANGKAH 3: Siapkan payload untuk Python server
        // ===================================================
        $hasImage = $request->hasFile('input_image') && $request->file('input_image')->isValid();

        // Parameter dasar
        $payload = [
            'prompt'               => $validated['prompt'],
            'negative_prompt'      => 'blurry, low quality, distorted, ugly, bad anatomy, watermark, text, deformed',
            'num_inference_steps'  => (int) ($validated['steps'] ?? 28),
            'guidance_scale'       => (float) ($validated['guidance_scale'] ?? 7.0),
            'width'                => (int) ($validated['width'] ?? 1024),
            'height'               => (int) ($validated['height'] ?? 1024),
        ];

        // Jika ada gambar referensi, tambahkan ke payload untuk img2img
        if ($hasImage) {
            $imageFile    = $request->file('input_image');
            $imageContent = file_get_contents($imageFile->getRealPath());
            $imageMime    = $imageFile->getMimeType();
            $imageBase64  = base64_encode($imageContent);

            // Kirim sebagai data URL agar Python bisa decode dengan mudah
            $payload['init_image'] = "data:{$imageMime};base64,{$imageBase64}";
            $payload['strength']   = (float) ($validated['strength'] ?? 0.75);

            $endpoint = '/api/img2img'; // True image-to-image!
            Log::info('ComicController: Menggunakan mode img2img', [
                'image_size_kb' => round(strlen($imageContent) / 1024, 1),
                'strength'      => $payload['strength'],
            ]);
        } else {
            $endpoint = '/api/generate'; // Text-to-image
        }

        // ===================================================
        // LANGKAH 4: Kirim request ke Python Flask server
        // ===================================================
        try {
            Log::info('ComicController: Mengirim request ke Python server', [
                'endpoint' => $endpoint,
                'prompt'   => substr($validated['prompt'], 0, 60),
                'steps'    => $payload['num_inference_steps'],
            ]);

            $startTime = microtime(true);

            $response = Http::withHeaders([
                // Header autentikasi ke Python server
                'X-API-Key'    => $apiSecret,
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ])
            ->timeout(300)  // 5 menit timeout (SD3 bisa lambat di CPU)
            ->post($serverUrl . $endpoint, $payload);

            $elapsed = round(microtime(true) - $startTime, 1);

            // ===============================================
            // LANGKAH 5: Proses respons dari Python
            // ===============================================

            if ($response->successful()) {
                $data = $response->json();

                if ($data['success'] ?? false) {
                    // Python mengembalikan gambar dalam format data URL Base64
                    $generatedImage  = $data['image'];       // "data:image/png;base64,..."
                    $elapsedFromPy   = $data['elapsed_seconds'] ?? $elapsed;

                    Log::info("ComicController: Berhasil! Waktu generate: {$elapsedFromPy}s");

                    return redirect()->route('generator.index')
                        ->with('generated_image', $generatedImage)
                        ->with('original_prompt', $validated['prompt'])
                        ->with('elapsed_time', $elapsedFromPy)
                        ->with('success', "✅ Gambar berhasil dihasilkan dalam {$elapsedFromPy} detik!");
                } else {
                    $errorMsg = $data['error'] ?? 'Respons tidak valid dari AI server.';
                    return back()->withInput()->with('error', "AI Error: {$errorMsg}");
                }

            } elseif ($response->status() === 401) {
                return back()->withInput()->with('error',
                    '🔑 API Secret tidak cocok. Periksa PYTHON_API_SECRET di kedua file .env!'
                );

            } elseif ($response->status() === 503) {
                return back()->withInput()->with('error',
                    '⏳ Python server sedang memuat model AI. Tunggu beberapa menit lalu coba lagi.'
                );

            } else {
                $errorBody = $response->json();
                $errorMsg  = $errorBody['error'] ?? "HTTP {$response->status()}";
                Log::error('ComicController: Python server error', [
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);
                return back()->withInput()->with('error', "Server Error: {$errorMsg}");
            }

        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::error('ComicController: Tidak bisa konek ke Python server', [
                'url'     => $serverUrl,
                'message' => $e->getMessage(),
            ]);
            return back()->withInput()->with('error',
                "🌐 Tidak bisa terhubung ke Python AI Server di {$serverUrl}. " .
                "Pastikan server Python sudah berjalan dengan: python app.py"
            );

        } catch (\Exception $e) {
            Log::error('ComicController: Unexpected error', ['message' => $e->getMessage()]);
            return back()->withInput()->with('error', '💥 Error: ' . $e->getMessage());
        }
    }
}
