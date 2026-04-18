<?php

/**
 * ============================================================
 * FILE: routes/web.php  (UPDATED)
 * ============================================================
 * Tambahan route: /health-check untuk AJAX cek status
 * Python server dari frontend sebelum submit form.
 * ============================================================
 */

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ComicController;

// Halaman utama form
Route::get('/', [ComicController::class, 'index'])->name('generator.index');

// Proses generate (POST dari form)
Route::post('/generate', [ComicController::class, 'generate'])->name('generator.generate');

// Cek status Python server (dipanggil AJAX dari frontend)
Route::get('/health-check', [ComicController::class, 'healthCheck'])->name('generator.health');
