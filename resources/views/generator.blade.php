{{--
    ============================================================
    FILE: resources/views/generator.blade.php — BUGFIX
    ============================================================

    FIX yang dilakukan di view:
    1. Handle 2 jenis sumber gambar: URL (dari storage) & base64
    2. Tambahkan status "server busy" di health indicator
    3. Tombol Generate dikunci jika server sedang generate
    4. Pesan lebih informatif saat txt2img (perlu waktu lebih lama)
    5. Pastikan storage:link sudah dirun (ditampilkan di UI)
    ============================================================
--}}

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Image Redesigner ✨ — SD3 Local</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { 'sora': ['Sora', 'sans-serif'], 'inter': ['Inter', 'sans-serif'] },
                }
            }
        }
    </script>

    <style>
        body { font-family: 'Inter', sans-serif; background: #080810; }

        .gradient-text {
            background: linear-gradient(135deg, #a78bfa, #60a5fa, #34d399);
            background-size: 200% 200%;
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            animation: gradShift 4s ease infinite;
        }
        @keyframes gradShift { 0%,100%{background-position:0% 50%}50%{background-position:100% 50%} }

        .glass { background: rgba(255,255,255,0.03); backdrop-filter: blur(20px); border: 1px solid rgba(255,255,255,0.07); }
        .glow  { box-shadow: 0 0 40px rgba(139,92,246,0.12); }

        .spin-ring {
            width:20px;height:20px;
            border:2px solid rgba(139,92,246,0.3);
            border-top-color:#a78bfa;
            border-radius:50%;
            animation:spin 0.8s linear infinite;
        }
        @keyframes spin { to { transform:rotate(360deg); } }

        /* Status dots */
        .dot { width:8px;height:8px;border-radius:50%;display:inline-block;flex-shrink:0; }
        .dot-green  { background:#34d399;box-shadow:0 0 6px #34d399;animation:blink 2s infinite; }
        .dot-red    { background:#f87171; }
        .dot-yellow { background:#fbbf24;animation:blink 1s infinite; }
        @keyframes blink { 0%,100%{opacity:1}50%{opacity:0.4} }

        input[type=range] { accent-color:#a78bfa; }
        ::-webkit-scrollbar { width:4px; }
        ::-webkit-scrollbar-thumb { background:#374151;border-radius:2px; }

        /* Animasi fade in untuk output */
        @keyframes fadeInUp {
            from { opacity:0; transform:translateY(16px); }
            to   { opacity:1; transform:translateY(0); }
        }
        .fade-in-up { animation: fadeInUp 0.5s ease forwards; }
    </style>

</head>

<body class="min-h-screen text-gray-100">

    {{-- Background orbs --}}
    <div class="fixed inset-0 pointer-events-none overflow-hidden" aria-hidden="true">
        <div class="absolute -top-32 -left-32 w-80 h-80 bg-purple-700/20 rounded-full blur-3xl"></div>
        <div class="absolute -bottom-32 -right-32 w-80 h-80 bg-blue-700/15 rounded-full blur-3xl"></div>
    </div>

    <div class="relative z-10 min-h-screen">

        {{-- HEADER --}}
        <header class="text-center pt-10 pb-5 px-4">
            <h1 class="font-sora font-extrabold text-5xl md:text-6xl mb-3">
                <span class="gradient-text">AI Image</span>
                <span class="text-white"> Redesigner</span>
            </h1>
            <p class="text-gray-400 max-w-xl mx-auto font-inter text-sm">
                Stable-Diffusion-v1-5 — berjalan lokal di mesin Anda
            </p>
        </header>

        <main class="max-w-6xl mx-auto px-4 pb-16">

            {{-- =============================================
                 SERVER STATUS BAR — dengan info busy state
                 ============================================= --}}
            <div class="glass rounded-2xl px-5 py-3 mb-4 flex items-center justify-between flex-wrap gap-3">
                <div class="flex items-center gap-2.5">
                    <span class="dot dot-yellow" id="statusDot"></span>
                    <span class="text-sm font-inter text-gray-400">
                        Python AI Server:
                        <span id="statusText" class="text-gray-300 font-semibold">Mengecek...</span>
                    </span>
                    {{-- Badge "BUSY" muncul saat generate sedang berjalan --}}
                    <span id="busyBadge" class="hidden text-xs bg-amber-500/20 text-amber-300 border border-amber-500/30 px-2 py-0.5 rounded-full">
                        ⏳ Sedang generate...
                    </span>
                </div>
                <div class="flex items-center gap-4 text-xs text-gray-600 font-inter">
                    <span id="statusDevice"></span>
                    <button onclick="checkServerHealth()"
                            class="text-purple-400 hover:text-purple-300 transition-colors underline">
                        Refresh
                    </button>
                </div>
            </div>

            {{-- STORAGE LINK WARNING --}}
            @php
                $storagePath = public_path('storage');
                $storageLinked = file_exists($storagePath) && is_link($storagePath);
            @endphp
          

            {{-- FLASH NOTIFICATIONS --}}
            @if(session('success'))
            <div id="alertSuccess" class="glass border border-emerald-500/30 text-emerald-300 rounded-2xl p-4 mb-4 flex items-start gap-3 fade-in-up">
                <svg class="w-5 h-5 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                </svg>
                <div class="flex-1">
                    <p class="font-semibold">{{ session('success') }}</p>
                    @if(session('elapsed_time'))
                    <p class="text-xs text-emerald-400/70 mt-0.5">⏱️ Waktu proses: {{ session('elapsed_time') }} detik</p>
                    @endif
                </div>
                <button onclick="this.parentElement.remove()" class="text-emerald-400/40 hover:text-emerald-300 text-lg leading-none">✕</button>
            </div>
            @endif

            @if(session('error'))
            <div id="alertError" class="glass border border-red-500/30 text-red-300 rounded-2xl p-4 mb-4 flex items-start gap-3 fade-in-up">
                <svg class="w-5 h-5 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                </svg>
                <div class="flex-1">
                    <p class="font-semibold">Error</p>
                    <p class="text-sm text-red-400/80 mt-0.5">{{ session('error') }}</p>
                </div>
                <button onclick="this.parentElement.remove()" class="text-red-400/40 hover:text-red-300 text-lg leading-none">✕</button>
            </div>
            @endif

            @if($errors->any())
            <div class="glass border border-amber-500/30 rounded-2xl p-4 mb-4">
                <p class="text-amber-300 font-semibold mb-1">⚠️ Periksa Input:</p>
                @foreach($errors->all() as $err)
                <p class="text-sm text-amber-400/80">• {{ $err }}</p>
                @endforeach
            </div>
            @endif

            {{-- MAIN GRID --}}
            <div class="grid grid-cols-1 lg:grid-cols-5 gap-5">

                {{-- ===== PANEL KIRI: FORM ===== --}}
                <div class="lg:col-span-3 glass glow rounded-3xl p-6 md:p-7">

                    <h2 class="font-sora font-bold text-xl text-white mb-5 flex items-center gap-2">
                        <span class="text-2xl">✍️</span> Input Kreatif
                    </h2>

                    <form action="{{ route('generator.generate') }}" method="POST"
                          enctype="multipart/form-data" id="genForm" onsubmit="return handleSubmit()">
                        @csrf

                        {{-- PROMPT --}}
                        <div class="mb-4">
                            <label class="block text-sm font-semibold text-gray-300 mb-1.5">
                                Prompt <span class="text-red-400">*</span>
                            </label>
                            <textarea name="prompt" id="prompt" rows="4" maxlength="500"
                                      placeholder="Contoh: A futuristic robot sitting in a desert, holding a sunflower, golden hour lighting, photorealistic..."
                                      class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-gray-100 placeholder-gray-600 text-sm font-inter focus:outline-none focus:ring-2 focus:ring-purple-500/40 transition-all hover:border-white/20"
                                      oninput="document.getElementById('charCount').textContent=this.value.length">{{ old('prompt') }}</textarea>
                            <p class="text-right text-xs text-gray-600 mt-1">
                                <span id="charCount">{{ strlen(old('prompt','')) }}</span>/500
                            </p>
                        </div>

                        {{-- UPLOAD GAMBAR --}}
                        <div class="mb-4">
                            <label class="block text-sm font-semibold text-gray-300 mb-1.5">
                                Gambar Referensi
                                <span class="text-xs text-gray-500 font-normal">(opsional — untuk img2img)</span>
                            </label>
                            <div id="dropzone"
                                 class="border-2 border-dashed border-white/10 rounded-xl p-5 text-center cursor-pointer transition-all hover:border-purple-500/40 hover:bg-purple-500/5"
                                 onclick="document.getElementById('input_image').click()"
                                 ondragover="event.preventDefault();this.classList.add('border-purple-500/50','bg-purple-500/8')"
                                 ondragleave="this.classList.remove('border-purple-500/50','bg-purple-500/8')"
                                 ondrop="handleDrop(event)">
                                <div id="dzDefault">
                                    <div class="text-3xl mb-2">🖼️</div>
                                    <p class="text-sm text-gray-400">Klik atau drag gambar ke sini</p>
                                    <p class="text-xs text-gray-600 mt-1">JPG/PNG/WEBP — Max 10MB</p>
                                </div>
                                <div id="dzPreview" class="hidden">
                                    <img id="previewImg" class="max-h-32 mx-auto rounded-lg object-contain mb-2"/>
                                    <p id="previewName" class="text-xs text-gray-500"></p>
                                    <button type="button" onclick="clearImage(event)"
                                            class="text-xs text-red-400/60 hover:text-red-400 mt-1">✕ Hapus</button>
                                </div>
                            </div>
                            <input type="file" id="input_image" name="input_image"
                                   accept="image/*" class="hidden" onchange="previewFile(this)"/>
                        </div>

                        {{-- STRENGTH (muncul jika ada gambar) --}}
                        <div id="strengthSection" class="mb-4 hidden">
                            <label class="flex justify-between text-xs font-medium text-gray-400 mb-1.5">
                                <span>Kekuatan Perubahan (Strength)</span>
                                <span id="strengthVal" class="text-purple-400">0.75</span>
                            </label>
                            <input type="range" name="strength" min="0.1" max="1.0" step="0.05" value="0.75"
                                   class="w-full"
                                   oninput="document.getElementById('strengthVal').textContent=parseFloat(this.value).toFixed(2)"/>
                            <div class="flex justify-between text-xs text-gray-600 mt-1">
                                <span>Mirip asli</span><span>Bebas total</span>
                            </div>
                        </div>

                        {{-- PARAMETER LANJUTAN --}}
                        <details class="mb-5">
                            <summary class="cursor-pointer text-sm text-gray-500 hover:text-gray-400 transition-colors select-none mb-3">
                                ⚙️ Parameter Lanjutan
                            </summary>
                            <div class="space-y-4 bg-white/2 rounded-xl p-4 border border-white/5">
                                {{-- Steps --}}
                                <div>
                                    <label class="flex justify-between text-xs font-medium text-gray-400 mb-1.5">
                                        <span>Inference Steps</span>
                                        <span id="stepsVal" class="text-purple-400">28</span>
                                    </label>
                                    <input type="range" name="steps" min="10" max="50" step="1" value="{{ old('steps', 28) }}"
                                           class="w-full"
                                           oninput="document.getElementById('stepsVal').textContent=this.value"/>
                                </div>
                                {{-- Guidance --}}
                                <div>
                                    <label class="flex justify-between text-xs font-medium text-gray-400 mb-1.5">
                                        <span>Guidance Scale</span>
                                        <span id="guidanceVal" class="text-purple-400">7.0</span>
                                    </label>
                                    <input type="range" name="guidance_scale" min="1" max="15" step="0.5" value="{{ old('guidance_scale', 7.0) }}"
                                           class="w-full"
                                           oninput="document.getElementById('guidanceVal').textContent=parseFloat(this.value).toFixed(1)"/>
                                </div>
                                {{-- Ukuran --}}
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-400 mb-1.5">Width</label>
                                        <select name="width" id="widthSelect"
                                                class="w-full bg-white/5 border border-white/10 rounded-lg px-3 py-2 text-sm text-gray-300 focus:outline-none">
                                            <option value="512" selected>512px (Cepat)</option>
                                            <option value="768">768px</option>
                                            <option value="1024">1024px (Lambat)</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-400 mb-1.5">Height</label>
                                        <select name="height" id="heightSelect"
                                                class="w-full bg-white/5 border border-white/10 rounded-lg px-3 py-2 text-sm text-gray-300 focus:outline-none">
                                            <option value="512" selected>512px (Cepat)</option>
                                            <option value="768">768px</option>
                                            <option value="1024">1024px (Lambat)</option>
                                        </select>
                                    </div>
                                </div>
                                {{-- Warning ukuran besar --}}
                                <p id="sizeWarning" class="hidden text-xs text-amber-400/80">
                                    ⚠️ Ukuran ≥ 768px bisa memakan waktu 3-5 menit di CPU.
                                </p>
                            </div>
                        </details>

                        {{-- SUBMIT BUTTON --}}
                        <button type="submit" id="submitBtn"
                                class="w-full bg-gradient-to-r from-purple-600 to-blue-600 hover:from-purple-500 hover:to-blue-500
                                       text-white font-sora font-bold py-4 rounded-2xl transition-all duration-300
                                       hover:scale-[1.02] hover:shadow-[0_0_25px_rgba(139,92,246,0.4)]
                                       disabled:opacity-50 disabled:cursor-not-allowed disabled:scale-100 disabled:shadow-none
                                       flex items-center justify-center gap-3">
                            <span id="btnIcon">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                </svg>
                            </span>
                            <span id="btnSpinner" class="hidden"><div class="spin-ring"></div></span>
                            <span id="btnText">✨ Generate Image</span>
                        </button>

                        {{-- Info waktu estimasi --}}
                        <div id="modeInfo" class="text-center text-xs text-gray-600 mt-2">
                            <span id="modeInfoTxt2img">📝 txt2img: GPU ~20-40 dtk · CPU ~60-120 dtk</span>
                            <span id="modeInfoImg2img" class="hidden">🖼️ img2img: GPU ~10-20 dtk · CPU ~30-60 dtk</span>
                        </div>
                    </form>
                </div>

                {{-- ===== PANEL KANAN: OUTPUT ===== --}}
                <div class="lg:col-span-2 glass rounded-3xl overflow-hidden">

                    @if(session('generated_image'))
                    {{-- FIX BUG 3: Tampilkan gambar — handle URL dan base64 --}}
                    <div class="flex flex-col h-full fade-in-up">
                        <div class="flex items-center justify-between p-4 border-b border-white/5">
                            <div class="flex items-center gap-2">
                                <span class="text-xl">🎨</span>
                                <div>
                                    <h2 class="font-sora font-bold text-white text-base">Hasil Generate</h2>
                                    @if(session('elapsed_time'))
                                    <p class="text-xs text-gray-600">⏱️ {{ session('elapsed_time') }} detik</p>
                                    @endif
                                </div>
                            </div>
                            {{-- Tombol download --}}
                            <a id="downloadBtn"
                               href="{{ session('generated_image') }}"
                               download="sd3-result-{{ time() }}.jpg"
                               class="text-xs bg-white/5 hover:bg-white/10 border border-white/10 px-3 py-1.5 rounded-lg text-gray-400 transition-all flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                </svg>
                                Download
                            </a>
                        </div>

                        <div class="p-4 flex-1">
                            {{--
                                FIX BUG 3: Cek apakah generated_image adalah URL atau base64.
                                - Jika URL (starts with http): langsung pakai sebagai src
                                - Jika base64 (starts with data:): langsung embed
                                Keduanya ditampilkan dengan <img> biasa.
                            --}}
                            @php
                                $imgSrc = session('generated_image');
                                // Validasi: pastikan bukan string kosong atau null
                                $imgValid = !empty($imgSrc) && (
                                    str_starts_with($imgSrc, 'http') ||
                                    str_starts_with($imgSrc, 'data:image')
                                );
                            @endphp

                            @if($imgValid)
                                <img
                                    src="{{ $imgSrc }}"
                                    alt="AI Generated: {{ session('original_prompt', 'image') }}"
                                    class="w-full rounded-xl object-contain bg-black/20"
                                    style="max-height: 420px;"
                                    onerror="handleImageError(this)"
                                    loading="eager"
                                />
                            @else
                                {{-- Fallback jika gambar tidak valid --}}
                                <div class="w-full rounded-xl bg-red-500/10 border border-red-500/20 p-6 text-center">
                                    <p class="text-red-400 text-sm">⚠️ Gambar tidak bisa ditampilkan.</p>
                                    <p class="text-xs text-gray-500 mt-1">Jalankan <code>php artisan storage:link</code> lalu coba lagi.</p>
                                </div>
                            @endif

                            @if(session('original_prompt'))
                            <div class="mt-3 bg-white/3 rounded-xl p-3">
                                <p class="text-xs text-gray-600 mb-0.5 uppercase tracking-wider">Prompt:</p>
                                <p class="text-xs text-gray-400 italic line-clamp-3">
                                    "{{ session('original_prompt') }}"
                                </p>
                            </div>
                            @endif
                        </div>
                    </div>

                    @else
                    {{-- Placeholder --}}
                    <div class="h-full min-h-80 flex flex-col items-center justify-center p-8 text-center">
                        <div class="text-6xl mb-4 opacity-20">🖼️</div>
                        <h3 class="font-sora font-semibold text-gray-600 mb-2">Hasil akan muncul di sini</h3>
                        <p class="text-xs text-gray-700 max-w-48 leading-relaxed">
                            Isi prompt lalu klik Generate. Tanpa gambar = txt2img, dengan gambar = img2img.
                        </p>
                        <div class="mt-5 space-y-2 text-left w-full max-w-52">
                            <div class="flex items-center gap-2 text-xs text-gray-600">
                                <span class="w-5 h-5 bg-purple-500/20 rounded text-purple-400 flex items-center justify-center">T</span>
                                <span><strong class="text-gray-500">txt2img</strong> — prompt saja</span>
                            </div>
                            <div class="flex items-center gap-2 text-xs text-gray-600">
                                <span class="w-5 h-5 bg-blue-500/20 rounded text-blue-400 flex items-center justify-center">I</span>
                                <span><strong class="text-gray-500">img2img</strong> — prompt + gambar</span>
                            </div>
                        </div>
                    </div>
                    @endif

                </div>

            </div>{{-- /grid --}}

        </main>

        {{-- LOADING OVERLAY --}}
        <div id="loadingOverlay" class="hidden fixed inset-0 bg-black/75 backdrop-blur-sm z-50 flex items-center justify-center">
            <div class="glass rounded-3xl p-10 text-center max-w-sm mx-4">
                <div class="relative w-16 h-16 mx-auto mb-5">
                    <div class="spin-ring absolute inset-0" style="width:64px;height:64px;border-width:3px;"></div>
                    <div class="absolute inset-3 bg-purple-500/10 rounded-full flex items-center justify-center text-2xl">🎨</div>
                </div>
                <h3 class="font-sora font-bold text-xl text-white mb-2" id="loadingTitle">SD3 Sedang Berproses...</h3>
                <p class="text-gray-400 text-sm mb-3" id="loadingDesc">
                    Model sedang menghasilkan gambar Anda.<br>Jangan tutup atau reload halaman ini.
                </p>
                <div id="timerDisplay" class="text-purple-400 font-sora font-bold text-2xl mb-1">0:00</div>
                <p class="text-xs text-gray-600" id="loadingTip">GPU ~20-40 dtk · CPU bisa hingga 5 menit</p>
            </div>
        </div>

    </div>

    <script>
        // =====================================================
        // SERVER HEALTH CHECK
        // =====================================================
        let serverOnline   = false;
        let serverBusy     = false;
        let healthInterval = null;

        async function checkServerHealth() {
            const dot    = document.getElementById('statusDot');
            const text   = document.getElementById('statusText');
            const device = document.getElementById('statusDevice');
            const badge  = document.getElementById('busyBadge');

            try {
                const res  = await fetch('{{ route("generator.health") }}', {
                    signal: AbortSignal.timeout(7000)
                });
                const data = await res.json();

                serverOnline = data.online;
                serverBusy   = data.is_generating ?? false;

                if (data.online && data.model_loaded) {
                    if (serverBusy) {
                        // Server online tapi sedang generate
                        dot.className   = 'dot dot-yellow';
                        text.textContent = 'Sedang generate...';
                        badge.classList.remove('hidden');
                        updateSubmitButton(false, '⏳ Server Busy');
                    } else {
                        dot.className   = 'dot dot-green';
                        text.textContent = 'Online & Siap';
                        badge.classList.add('hidden');
                        updateSubmitButton(true);
                    }
                    device.textContent  = `${data.device?.toUpperCase() || ''}`;
                } else if (data.online) {
                    dot.className   = 'dot dot-yellow';
                    text.textContent = 'Memuat model...';
                    updateSubmitButton(false, '⏳ Model loading...');
                } else {
                    dot.className   = 'dot dot-red';
                    text.textContent = 'Offline';
                    badge.classList.add('hidden');
                    updateSubmitButton(false, '❌ Server Offline');
                }
            } catch {
                dot.className   = 'dot dot-red';
                text.textContent = 'Tidak terhubung';
                serverOnline   = false;
                updateSubmitButton(false, '❌ Server Offline');
            }
        }

        function updateSubmitButton(enabled, label = null) {
            const btn     = document.getElementById('submitBtn');
            const btnText = document.getElementById('btnText');

            // Jangan override kalau form sedang loading
            if (btn.dataset.submitting === 'true') return;

            btn.disabled = !enabled;
            if (label) btnText.textContent = label;
            else btnText.textContent = '✨ Generate Image';
        }

        // Poll health setiap 15 detik
        checkServerHealth();
        healthInterval = setInterval(checkServerHealth, 15000);

        // =====================================================
        // FORM SUBMIT
        // =====================================================
        let timerInterval = null;
        let elapsed = 0;
        const hasImageInput = document.getElementById('input_image');

        function handleSubmit() {
            const prompt    = document.getElementById('prompt').value.trim();
            const fileInput = document.getElementById('input_image');
            const hasFile   = fileInput.files && fileInput.files.length > 0;

            if (!prompt) {
                alert('❗ Prompt tidak boleh kosong!');
                return false;
            }

            if (!serverOnline) {
                alert('❌ Python server tidak aktif. Jalankan: python app.py');
                return false;
            }

            // Tampilkan loading UI
            const submitBtn = document.getElementById('submitBtn');
            submitBtn.dataset.submitting = 'true';
            submitBtn.disabled = true;
            document.getElementById('btnIcon').classList.add('hidden');
            document.getElementById('btnSpinner').classList.remove('hidden');
            document.getElementById('btnText').textContent = 'Mengirim ke AI...';

            // Set loading overlay info berdasarkan mode
            if (hasFile) {
                document.getElementById('loadingTitle').textContent = '🖼️ img2img Berjalan...';
                document.getElementById('loadingTip').textContent   = 'GPU ~10-20 dtk · CPU ~30-60 dtk';
            } else {
                document.getElementById('loadingTitle').textContent = '✍️ txt2img Berjalan...';
                document.getElementById('loadingTip').textContent   = 'GPU ~20-40 dtk · CPU bisa hingga 5 menit';
            }

            document.getElementById('loadingOverlay').classList.remove('hidden');

            // Jalankan timer
            elapsed = 0;
            timerInterval = setInterval(() => {
                elapsed++;
                const m = Math.floor(elapsed / 60);
                const s = elapsed % 60;
                document.getElementById('timerDisplay').textContent =
                    `${m}:${s.toString().padStart(2, '0')}`;

                // Update pesan setelah 30 detik (txt2img saja)
                if (!hasFile && elapsed === 30) {
                    document.getElementById('loadingDesc').textContent =
                        'txt2img butuh waktu lebih lama. Sabar ya... 😊';
                }
            }, 1000);

            return true;
        }

        // =====================================================
        // IMAGE PREVIEW
        // =====================================================
        function previewFile(input) {
            if (input.files && input.files[0]) showPreview(input.files[0]);
        }

        function showPreview(file) {
            if (file.size > 10 * 1024 * 1024) {
                alert('❗ File terlalu besar! Maksimal 10MB.');
                return;
            }

            const reader = new FileReader();
            reader.onload = e => {
                document.getElementById('previewImg').src = e.target.result;
                document.getElementById('previewName').textContent =
                    `${file.name} (${(file.size/1024).toFixed(0)}KB)`;
                document.getElementById('dzDefault').classList.add('hidden');
                document.getElementById('dzPreview').classList.remove('hidden');
                document.getElementById('strengthSection').classList.remove('hidden');

                // Update info estimasi waktu
                document.getElementById('modeInfoTxt2img').classList.add('hidden');
                document.getElementById('modeInfoImg2img').classList.remove('hidden');
            };
            reader.readAsDataURL(file);
        }

        function clearImage(e) {
            e.stopPropagation();
            document.getElementById('input_image').value = '';
            document.getElementById('dzPreview').classList.add('hidden');
            document.getElementById('dzDefault').classList.remove('hidden');
            document.getElementById('strengthSection').classList.add('hidden');
            document.getElementById('modeInfoTxt2img').classList.remove('hidden');
            document.getElementById('modeInfoImg2img').classList.add('hidden');
        }

        function handleDrop(event) {
            event.preventDefault();
            const files = event.dataTransfer.files;
            if (files && files[0]) {
                const dt = new DataTransfer();
                dt.items.add(files[0]);
                document.getElementById('input_image').files = dt.files;
                showPreview(files[0]);
            }
        }

        // =====================================================
        // UKURAN WARNING
        // =====================================================
        ['widthSelect', 'heightSelect'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.addEventListener('change', () => {
                const w = parseInt(document.getElementById('widthSelect').value);
                const h = parseInt(document.getElementById('heightSelect').value);
                const warning = document.getElementById('sizeWarning');
                if (w >= 768 || h >= 768) warning.classList.remove('hidden');
                else warning.classList.add('hidden');
            });
        });

        // =====================================================
        // IMAGE ERROR HANDLER
        // FIX: Jika gambar URL gagal load (storage link belum ada)
        // =====================================================
        function handleImageError(img) {
            img.onerror = null; // Hindari infinite loop
            img.parentElement.innerHTML = `
                <div class="w-full rounded-xl bg-amber-500/10 border border-amber-500/20 p-6 text-center">
                    <p class="text-amber-400 text-sm font-semibold">⚠️ Gambar tidak bisa ditampilkan</p>
                    <code class="text-xs bg-black/40 px-2 py-1 rounded mt-1 inline-block text-amber-300">php artisan storage:link</code>
                    <p class="text-xs text-gray-600 mt-2">Lalu generate ulang gambar.</p>
                </div>
            `;
        }

        // =====================================================
        // AUTO DISMISS ALERTS
        // =====================================================
        setTimeout(() => {
            ['alertSuccess', 'alertError'].forEach(id => {
                const el = document.getElementById(id);
                if (el) {
                    el.style.transition = 'opacity 0.5s';
                    el.style.opacity    = '0';
                    setTimeout(() => el?.remove(), 500);
                }
            });
        }, 8000);

        @if(session('generated_image'))
    <div class="mt-4">
        <h5>Hasil Gambar:</h5>

        @if(session('generated_image_type') === 'url')
            {{-- Kalau dari storage --}}
            <img src="{{ session('generated_image') }}" 
                 class="img-fluid rounded shadow" />
        @else
            {{-- Fallback base64 --}}
            <img src="{{ session('generated_image') }}" 
                 class="img-fluid rounded shadow" />
        @endif

        <p class="mt-2 text-sm text-gray-500">
            Prompt: {{ session('original_prompt') }}
        </p>

        <p class="text-sm text-green-600">
            Waktu: {{ session('elapsed_time') }} detik
        </p>
    </div>
        @endif
    </script>
</body>
</html>
