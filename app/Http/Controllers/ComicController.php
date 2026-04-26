<?php

/**
 * ============================================================
 * FILE: app/Http/Controllers/ComicController.php — BUGFIX
 * ============================================================
 *
 * BUG YANG DIFIX DI SISI LARAVEL:
 *
 * BUG 1 — Timeout terlalu pendek vs proses yang panjang:
 *   Problem : txt2img di CPU bisa 270 detik, timeout Laravel 300
 *             detik, tapi PHP max_execution_time default = 30 dtk!
 *             PHP mati duluan sebelum response datang.
 *   Fix     : set_time_limit(0) + timeout Http client 600 detik.
 *
 * BUG 2 — Tidak ada handling "server busy":
 *   Problem : Kalau Python sedang generate (5 menit), request
 *             berikutnya langsung timeout tanpa pesan jelas.
 *   Fix     : Cek response 429 "busy" dan tampilkan pesan khusus.
 *
 * BUG 3 — Response gambar tidak muncul di view:
 *   Problem : Session flash data bisa hilang jika session driver
 *             bermasalah, atau gambar terlalu besar untuk session.
 *   Fix     : Simpan gambar ke storage sementara, kirim URL-nya.
 *             Dengan fallback ke session jika storage gagal.
 *
 * ============================================================
 */

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ComicController extends Controller
{
    private function getPythonServerUrl(): string
    {
        return rtrim(env('PYTHON_AI_SERVER_URL', 'http://localhost:5000'), '/');
    }

    private function getApiSecret(): string
    {
        return env('PYTHON_API_SECRET', 'PYTHON_API_SECRET_KEY');
    }

    // =========================================================
    // index() — Tampilkan halaman utama
    // =========================================================
    public function index()
    {
        return view('generator');
    }

    // =========================================================
    // healthCheck() — Cek status Python server (AJAX)
    // =========================================================
    public function healthCheck()
    {
        try {
            $response = Http::timeout(5)
                ->get($this->getPythonServerUrl() . '/health');

            if ($response->successful()) {
                $data = $response->json();
                return response()->json([
                    'online'        => true,
                    'model_loaded'  => $data['model_loaded'] ?? false,
                    'is_generating' => $data['is_generating'] ?? false,
                    'device'        => $data['device'] ?? 'unknown',
                    'model_id'      => $data['model_id'] ?? '',
                ]);
            }
        } catch (\Exception $e) {
            Log::warning('Python server health check gagal: ' . $e->getMessage());
        }

        return response()->json(['online' => false], 503);
    }

    // =========================================================
    // generate() — Proses form dan kirim ke Python
    // =========================================================
    public function generate(Request $request)
    {
        // -----------------------------------------------------
        // FIX BUG 1: Naikkan PHP execution time limit
        // Default PHP = 30 detik, txt2img bisa 270+ detik
        // -----------------------------------------------------
        set_time_limit(0);  // 0 = tidak ada batas waktu
        ini_set('max_execution_time', 0);

        // Validasi input
        $validated = $request->validate([
            'prompt'         => 'required|string|max:500|min:3',
            'input_image'    => 'nullable|image|mimes:jpeg,png,jpg,webp|max:10240',
            'strength'       => 'nullable|numeric|min:0.1|max:1.0',
            'steps'          => 'nullable|integer|min:10|max:50',
            'guidance_scale' => 'nullable|numeric|min:1|max:20',
            'width'          => 'nullable|integer|in:512,768,1024',
            'height'         => 'nullable|integer|in:512,768,1024',
        ], [
            'prompt.required'   => 'Prompt tidak boleh kosong.',
            'prompt.max'        => 'Prompt maksimal 500 karakter.',
            'input_image.image' => 'File harus berupa gambar.',
            'input_image.max'   => 'Ukuran gambar maksimal 10MB.',
        ]);

        $apiSecret = $this->getApiSecret();
        if (empty($apiSecret)) {
            return back()->withInput()->with('error',
                '⚙️ PYTHON_API_SECRET belum diset di .env Laravel.'
            );
        }

        $serverUrl = $this->getPythonServerUrl();
        $hasImage  = $request->hasFile('input_image') && $request->file('input_image')->isValid();

        // -----------------------------------------------------
        // Siapkan payload
        // -----------------------------------------------------
        $payload = [
            'prompt'              => $validated['prompt'],
            'negative_prompt'     => 'blurry, low quality, distorted, ugly, watermark, text',
            'num_inference_steps' => (int)   ($validated['steps']          ?? 28),
            'guidance_scale'      => (float) ($validated['guidance_scale'] ?? 7.0),
            // FIX: Default 512 bukan 1024 untuk mencegah timeout
            'width'               => (int)   ($validated['width']          ?? 512),
            'height'              => (int)   ($validated['height']         ?? 512),
        ];

        if ($hasImage) {
            // Mode img2img
            $imageFile    = $request->file('input_image');
            $imageContent = file_get_contents($imageFile->getRealPath());
            $imageMime    = $imageFile->getMimeType();
            $imageBase64  = base64_encode($imageContent);

            $payload['init_image'] = "data:{$imageMime};base64,{$imageBase64}";
            $payload['strength']   = (float) ($validated['strength'] ?? 0.75);
            $endpoint              = '/api/img2img';

            Log::info('ComicController: mode img2img', [
                'size_kb'  => round(strlen($imageContent) / 1024, 1),
                'strength' => $payload['strength'],
            ]);
        } else {
            // Mode txt2img
            $endpoint = '/api/generate';
            Log::info('ComicController: mode txt2img', [
                'size'  => "{$payload['width']}x{$payload['height']}",
                'steps' => $payload['num_inference_steps'],
            ]);
        }

        // -----------------------------------------------------
        // Kirim ke Python server
        // FIX BUG 1: Timeout 600 detik (10 menit) untuk CPU mode
        // -----------------------------------------------------
        try {
            $startTime = microtime(true);

            $response = Http::withHeaders([
                'X-API-Key'    => $apiSecret,
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ])
            ->timeout(600)      // FIX: Naikkan dari 300 ke 600 detik
            ->connectTimeout(10)
            ->post($serverUrl . $endpoint, $payload);

            $elapsed = round(microtime(true) - $startTime, 1);

            // --------------------------------------------------
            // Proses response
            // --------------------------------------------------
            if ($response->successful()) {
                $data = $response->json();

                if ($data['success'] ?? false) {
                    $imageDataUrl   = $data['image'];             // "data:image/jpeg;base64,..."
                    $elapsedFromPy  = $data['elapsed_seconds'] ?? $elapsed;

                    Log::info("ComicController: Berhasil! {$elapsedFromPy}s", [
                        'mode'    => $hasImage ? 'img2img' : 'txt2img',
                        'elapsed' => $elapsedFromPy,
                    ]);

                    // ------------------------------------------
                    // FIX BUG 3: Simpan gambar ke file sementara
                    // Session PHP punya batas ukuran (~4MB default)
                    // Base64 gambar bisa > 1MB → session corrupt
                    // ------------------------------------------
                    $savedImageUrl = $this->saveGeneratedImage($imageDataUrl);

                    return redirect()->route('generator.index')
                        ->with('generated_image',     $savedImageUrl ?? $imageDataUrl)
                        ->with('generated_image_type','url')  // flag untuk view
                        ->with('original_prompt',     $validated['prompt'])
                        ->with('elapsed_time',        $elapsedFromPy)
                        ->with('success', "✅ Gambar berhasil dibuat dalam {$elapsedFromPy} detik!");

                } else {
                    $errorMsg = $data['error'] ?? 'Respons tidak valid dari Python server.';
                    return back()->withInput()->with('error', "AI Error: {$errorMsg}");
                }

            } elseif ($response->status() === 429) {
                // FIX BUG 2: Handle "server busy" dengan pesan yang jelas
                return back()->withInput()->with('error',
                    '⏳ Python server sedang memproses gambar lain. Tunggu sebentar lalu coba lagi.'
                );

            } elseif ($response->status() === 401) {
                return back()->withInput()->with('error',
                    '🔑 API Secret tidak cocok. Periksa PYTHON_API_SECRET di kedua file .env!'
                );

            } elseif ($response->status() === 503) {
                return back()->withInput()->with('error',
                    '⏳ Model AI belum selesai dimuat. Tunggu beberapa menit lalu coba lagi.'
                );

            } else {
                $body = $response->json();
                $msg  = $body['error'] ?? "HTTP {$response->status()}";
                Log::error('ComicController: Python error', [
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);
                return back()->withInput()->with('error', "Server Error: {$msg}");
            }

        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            // Cek apakah ini timeout atau connection refused
            $isTimeout = str_contains($e->getMessage(), 'timed out') ||
                         str_contains($e->getMessage(), 'Operation timed out');

            if ($isTimeout) {
                Log::warning('ComicController: Request timeout', ['elapsed' => $elapsed ?? 0]);
                return back()->withInput()->with('error',
                    '⏰ Request timeout. Proses mungkin masih berjalan di background. ' .
                    'Coba refresh halaman dalam 1-2 menit, atau kurangi ukuran gambar (pilih 512x512).'
                );
            }

            Log::error('ComicController: Tidak bisa konek ke Python server', [
                'url'     => $serverUrl,
                'message' => $e->getMessage(),
            ]);
            return back()->withInput()->with('error',
                "🌐 Tidak bisa terhubung ke Python server ({$serverUrl}). " .
                "Pastikan sudah menjalankan: python app.py"
            );

        } catch (\Exception $e) {
            Log::error('ComicController: Unexpected error', ['message' => $e->getMessage()]);
            return back()->withInput()->with('error', '💥 Error: ' . $e->getMessage());
        }
    }

    /**
     * =========================================================
     * saveGeneratedImage()
     * =========================================================
     * FIX BUG 3: Simpan gambar Base64 ke file storage sementara.
     *
     * Kenapa ini perlu:
     * - Session PHP punya limit ukuran (~4MB setelah serialisasi)
     * - Gambar Base64 1024x1024 bisa >3MB → session gagal/corrupt
     * - Solusi: simpan ke storage/app/public/generated/,
     *   kirim URL-nya ke session (cuma beberapa byte)
     *
     * @param  string $dataUrl   Data URL format: "data:image/jpeg;base64,..."
     * @return string|null       URL publik gambar, atau null jika gagal
     * =========================================================
     */
    private function saveGeneratedImage(string $dataUrl): ?string
    {
        try {
            // Parse data URL
            if (!str_starts_with($dataUrl, 'data:')) {
                return null;
            }

            // Ekstrak mime type dan data base64
            // Format: data:[mime];base64,[data]
            preg_match('/^data:([^;]+);base64,(.+)$/', $dataUrl, $matches);
            if (count($matches) < 3) {
                return null;
            }

            $mimeType   = $matches[1]; // contoh: "image/jpeg"
            $base64Data = $matches[2];
            $extension  = match ($mimeType) {
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
                default      => 'jpg',
            };

            // Buat nama file unik
            $filename = 'generated_' . time() . '_' . Str::random(8) . '.' . $extension;
            $path     = 'generated/' . $filename;

            // Simpan ke storage/app/public/generated/
            // (akses via public/storage/generated/ setelah php artisan storage:link)
            $saved = Storage::disk('public')->put($path, base64_decode($base64Data));

            if ($saved) {
                // Hapus file lama (>1 jam) untuk menghemat storage
                $this->cleanupOldFiles();

                return asset('storage/' . $path);
            }

        } catch (\Exception $e) {
            Log::warning('saveGeneratedImage gagal, fallback ke session: ' . $e->getMessage());
        }

        return null; // Fallback: caller akan pakai dataUrl langsung
    }

    /**
     * Hapus file generated yang sudah lama (>1 jam)
     */
    private function cleanupOldFiles(): void
    {
        try {
            $files = Storage::disk('public')->files('generated');
            $oneHourAgo = now()->subHour()->timestamp;

            foreach ($files as $file) {
                $lastModified = Storage::disk('public')->lastModified($file);
                if ($lastModified < $oneHourAgo) {
                    Storage::disk('public')->delete($file);
                }
            }
        } catch (\Exception $e) {
            // Tidak perlu error jika cleanup gagal
        }
    }
}
