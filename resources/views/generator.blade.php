{{--
    ============================================================
    FILE: resources/views/generator.blade.php  (UPDATED v2)
    ============================================================
    Versi terbaru dengan tambahan:
    - Indikator status Python server (realtime via AJAX)
    - Kontrol parameter lanjutan (steps, guidance, ukuran)
    - Mode selector: txt2img vs img2img
    - Tampilan waktu generate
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

        @keyframes gradShift {
            0%,100% { background-position: 0% 50%; }
            50%      { background-position: 100% 50%; }
        }

        .glass { background: rgba(255,255,255,0.03); backdrop-filter: blur(20px); border: 1px solid rgba(255,255,255,0.07); }
        .glow  { box-shadow: 0 0 40px rgba(139,92,246,0.12); }

        .spin-ring {
            width: 20px; height: 20px;
            border: 2px solid rgba(139,92,246,0.3);
            border-top-color: #a78bfa;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }

        @keyframes spin { to { transform: rotate(360deg); } }

        .status-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
        .status-dot.online  { background: #34d399; box-shadow: 0 0 8px #34d399; animation: pulse 2s infinite; }
        .status-dot.offline { background: #f87171; }
        .status-dot.loading { background: #fbbf24; animation: pulse 1s infinite; }

        @keyframes pulse {
            0%,100% { opacity: 1; }
            50%      { opacity: 0.5; }
        }

        input[type=range] { accent-color: #a78bfa; }
        ::-webkit-scrollbar { width: 4px; }
        ::-webkit-scrollbar-thumb { background: #374151; border-radius: 2px; }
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
        <header class="text-center pt-12 pb-6 px-4">
            <div class="inline-flex items-center gap-2 bg-purple-500/10 border border-purple-500/20 rounded-full px-4 py-1.5 mb-5">
                <span class="text-xs font-medium text-purple-300 font-inter tracking-wider uppercase">
                    Stable Diffusion 3 — Local GPU
                </span>
            </div>
            <h1 class="font-sora font-extrabold text-5xl md:text-6xl mb-3">
                <span class="gradient-text">AI Image</span>
                <span class="text-white"> Redesigner</span>
            </h1>
            <p class="text-gray-400 max-w-xl mx-auto font-inter">
                Model SD3 berjalan lokal di GPU Anda — tanpa rate limit, tanpa biaya API.
            </p>
        </header>

        <main class="max-w-6xl mx-auto px-4 pb-16">

            {{-- SERVER STATUS BAR --}}
            <div id="serverStatusBar"
                 class="glass rounded-2xl px-5 py-3 mb-5 flex items-center justify-between flex-wrap gap-3">
                <div class="flex items-center gap-3">
                    <span class="status-dot loading" id="statusDot"></span>
                    <span class="text-sm font-inter text-gray-400">
                        Python AI Server:
                        <span id="statusText" class="text-gray-300 font-medium">Mengecek...</span>
                    </span>
                </div>
                <div class="flex items-center gap-4 text-xs text-gray-600 font-inter">
                    <span id="statusDevice"></span>
                    <span id="statusModel"></span>
                    <button onclick="checkServerHealth()"
                            class="text-purple-400 hover:text-purple-300 transition-colors underline">
                        Refresh
                    </button>
                </div>
            </div>

            {{-- FLASH NOTIFICATIONS --}}
            @if(session('success'))
            <div id="alertSuccess" class="glass border border-emerald-500/30 text-emerald-300 rounded-2xl p-4 mb-5 flex items-start gap-3">
                <svg class="w-5 h-5 mt-0.5 
                " fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                </svg>
                <div class="flex-1">
                    <p class="font-semibold">{{ session('success') }}</p>
                    @if(session('elapsed_time'))
                    <p class="text-xs text-emerald-400/70 mt-0.5">⏱️ Waktu generate: {{ session('elapsed_time') }} detik</p>
                    @endif
                </div>
                <button onclick="this.parentElement.remove()" class="text-emerald-400/40 hover:text-emerald-300">✕</button>
            </div>
            @endif

            @if(session('error'))
            <div id="alertError" class="glass border border-red-500/30 text-red-300 rounded-2xl p-4 mb-5 flex items-start gap-3">
                <svg class="w-5 h-5 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                </svg>
                <div class="flex-1">
                    <p class="font-semibold">Error</p>
                    <p class="text-sm text-red-400/80 mt-0.5">{{ session('error') }}</p>
                </div>
                <button onclick="this.parentElement.remove()" class="text-red-400/40 hover:text-red-300">✕</button>
            </div>
            @endif

            @if($errors->any())
            <div class="glass border border-amber-500/30 rounded-2xl p-4 mb-5">
                <p class="text-amber-300 font-semibold mb-1">⚠️ Periksa Input:</p>
                @foreach($errors->all() as $err)
                <p class="text-sm text-amber-400/80">• {{ $err }}</p>
                @endforeach
            </div>
            @endif

            {{-- MAIN GRID --}}
            <div class="grid grid-cols-1 lg:grid-cols-5 gap-5">

                {{-- ===== PANEL KIRI: FORM (3 kolom) ===== --}}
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
                                      placeholder="A majestic dragon flying over a futuristic cyberpunk city at night, neon lights reflecting on the dragon's scales, photorealistic, 8K..."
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
                                 ondragover="event.preventDefault();this.classList.add('border-purple-500/50','bg-purple-500/5')"
                                 ondragleave="this.classList.remove('border-purple-500/50','bg-purple-500/5')"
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
                            <label class="block text-sm font-semibold text-gray-300 mb-1.5">
                                Kekuatan Perubahan (Strength):
                                <span id="strengthVal" class="text-purple-400">0.75</span>
                            </label>
                            <input type="range" name="strength" id="strength"
                                   min="0.1" max="1.0" step="0.05" value="0.75"
                                   class="w-full"
                                   oninput="document.getElementById('strengthVal').textContent=parseFloat(this.value).toFixed(2)"/>
                            <div class="flex justify-between text-xs text-gray-600 mt-1">
                                <span>Mirip asli (0.1)</span>
                                <span>Bebas total (1.0)</span>
                            </div>
                        </div>

                        {{-- PARAMETER LANJUTAN (collapsible) --}}
                        <details class="mb-5">
                            <summary class="cursor-pointer text-sm text-gray-500 hover:text-gray-400 transition-colors select-none mb-3">
                                ⚙️ Parameter Lanjutan (opsional)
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
                                    <p class="text-xs text-gray-600 mt-1">Lebih tinggi = detail lebih baik, tapi lebih lambat</p>
                                </div>

                                {{-- Guidance Scale --}}
                                <div>
                                    <label class="flex justify-between text-xs font-medium text-gray-400 mb-1.5">
                                        <span>Guidance Scale</span>
                                        <span id="guidanceVal" class="text-purple-400">7.0</span>
                                    </label>
                                    <input type="range" name="guidance_scale" min="1" max="15" step="0.5" value="{{ old('guidance_scale', 7.0) }}"
                                           class="w-full"
                                           oninput="document.getElementById('guidanceVal').textContent=parseFloat(this.value).toFixed(1)"/>
                                    <p class="text-xs text-gray-600 mt-1">Seberapa ketat AI mengikuti prompt Anda</p>
                                </div>

                                {{-- Ukuran Output --}}
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-400 mb-1.5">Lebar (Width)</label>
                                        <select name="width"
                                                class="w-full bg-white/5 border border-white/10 rounded-lg px-3 py-2 text-sm text-gray-300 focus:outline-none focus:ring-1 focus:ring-purple-500/40">
                                            <option value="512" {{ old('width')=='512'?'selected':'' }}>512px</option>
                                            <option value="768" {{ old('width')=='768'?'selected':'' }}>768px</option>
                                            <option value="1024" selected {{ old('width')=='1024'?'selected':'' }}>1024px</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-400 mb-1.5">Tinggi (Height)</label>
                                        <select name="height"
                                                class="w-full bg-white/5 border border-white/10 rounded-lg px-3 py-2 text-sm text-gray-300 focus:outline-none focus:ring-1 focus:ring-purple-500/40">
                                            <option value="512" {{ old('height')=='512'?'selected':'' }}>512px</option>
                                            <option value="768" {{ old('height')=='768'?'selected':'' }}>768px</option>
                                            <option value="1024" selected {{ old('height')=='1024'?'selected':'' }}>1024px</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </details>

                        {{-- SUBMIT BUTTON --}}
                        <button type="submit" id="submitBtn"
                                class="w-full bg-gradient-to-r from-purple-600 to-blue-600 hover:from-purple-500 hover:to-blue-500
                                       text-white font-sora font-bold py-4 rounded-2xl transition-all duration-300
                                       hover:scale-[1.02] hover:shadow-[0_0_25px_rgba(139,92,246,0.4)]
                                       disabled:opacity-50 disabled:cursor-not-allowed disabled:scale-100
                                       flex items-center justify-center gap-3">
                            <span id="btnIcon">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                </svg>
                            </span>
                            <span id="btnSpinner" class="hidden"><div class="spin-ring"></div></span>
                            <span id="btnText">✨ Generate Image</span>
                        </button>

                        <p class="text-center text-xs text-gray-600 mt-2">
                            SD3 di GPU ~15-30 detik · CPU ~5-15 menit
                        </p>
                    </form>
                </div>

                {{-- ===== PANEL KANAN: OUTPUT (2 kolom) ===== --}}
                <div class="lg:col-span-2 glass rounded-3xl overflow-hidden">

                    @if(session('generated_image'))
                    {{-- Tampilkan hasil --}}
                    <div class="flex flex-col h-full">
                        <div class="flex items-center justify-between p-4 border-b border-white/5">
                            <div class="flex items-center gap-2">
                                <span class="text-xl">🎨</span>
                                <div>
                                    <h2 class="font-sora font-bold text-white text-base">Hasil Generate</h2>
                                    @if(session('elapsed_time'))
                                    <p class="text-xs text-gray-600">⏱️ {{ session('elapsed_time') }}s</p>
                                    @endif
                                </div>
                            </div>
                            <a href="{{ session('generated_image') }}" download="sd3-result-{{ time() }}.png"
                               class="text-xs bg-white/5 hover:bg-white/10 border border-white/10 px-3 py-1.5 rounded-lg text-gray-400 transition-all flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                </svg>
                                Download
                            </a>
                        </div>
                        <div class="p-4 flex-1">
                            <img src="{{ session('generated_image') }}"
                                 alt="AI Generated Image"
                                 class="w-full rounded-xl object-contain bg-black/20"/>
                            @if(session('original_prompt'))
                            <p class="text-xs text-gray-600 mt-3 italic line-clamp-2">
                                "{{ session('original_prompt') }}"
                            </p>
                            @endif
                        </div>
                    </div>

                    @else
                    {{-- Placeholder --}}
                    <div class="h-full min-h-80 flex flex-col items-center justify-center p-8 text-center">
                        <div class="text-6xl mb-4 opacity-20">🖼️</div>
                        <h3 class="font-sora font-semibold text-gray-600 mb-2">Hasil akan muncul di sini</h3>
                        <p class="text-xs text-gray-700 max-w-48">Isi form, klik Generate, dan tunggu AI bekerja</p>

                        {{-- Mode indicator --}}
                        <div class="mt-6 space-y-2 text-left w-full max-w-56">
                            <div class="flex items-center gap-2 text-xs text-gray-600">
                                <span class="w-5 h-5 bg-purple-500/20 rounded text-purple-400 flex items-center justify-center text-xs">1</span>
                                <span>Hanya prompt → <strong class="text-gray-500">Text-to-Image</strong></span>
                            </div>
                            <div class="flex items-center gap-2 text-xs text-gray-600">
                                <span class="w-5 h-5 bg-blue-500/20 rounded text-blue-400 flex items-center justify-center text-xs">2</span>
                                <span>Prompt + gambar → <strong class="text-gray-500">Image-to-Image</strong></span>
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
                    <div class="absolute inset-0 border-2 border-purple-500/20 border-t-purple-400 rounded-full" style="animation:spin 0.8s linear infinite"></div>
                    <div class="absolute inset-3 bg-purple-500/10 rounded-full flex items-center justify-center text-2xl">🎨</div>
                </div>
                <h3 class="font-sora font-bold text-xl text-white mb-2">SD3 Sedang Berproses...</h3>
                <p class="text-gray-400 text-sm mb-4">Model sedang menghasilkan gambar Anda.<br>Harap jangan tutup halaman ini.</p>
                <div id="timerDisplay" class="text-purple-400 font-sora font-bold text-2xl mb-1">0:00</div>
                <p class="text-xs text-gray-600">GPU: ~15-30 detik | CPU: beberapa menit</p>
            </div>
        </div>

    </div>

    <script>
        // =====================================================
        // SERVER HEALTH CHECK
        // Cek status Python server setiap 30 detik
        // =====================================================
        async function checkServerHealth() {
            const dot      = document.getElementById('statusDot');
            const text     = document.getElementById('statusText');
            const device   = document.getElementById('statusDevice');
            const modelEl  = document.getElementById('statusModel');

            dot.className   = 'status-dot loading';
            text.textContent = 'Mengecek...';

            try {
                const res  = await fetch('{{ route("generator.health") }}', { signal: AbortSignal.timeout(6000) });
                const data = await res.json();

                if (data.online && data.model_loaded) {
                    dot.className   = 'status-dot online';
                    text.textContent = 'Online & Siap';
                    device.textContent  = `Device: ${data.device?.toUpperCase()}`;
                    modelEl.textContent = data.model_id?.split('/').pop() || '';
                } else if (data.online) {
                    dot.className   = 'status-dot loading';
                    text.textContent = 'Online (model loading...)';
                } else {
                    dot.className   = 'status-dot offline';
                    text.textContent = 'Offline — jalankan python app.py';
                }
            } catch (e) {
                dot.className   = 'status-dot offline';
                text.textContent = 'Tidak terhubung';
            }
        }

        // Cek saat halaman load dan setiap 30 detik
        checkServerHealth();
        setInterval(checkServerHealth, 30000);

        // =====================================================
        // FORM HANDLING
        // =====================================================
        let timerInterval = null;
        let elapsedSeconds = 0;

        function handleSubmit() {
            const prompt = document.getElementById('prompt').value.trim();
            if (!prompt) { alert('❗ Prompt tidak boleh kosong!'); return false; }

            // Tampilkan loading
            document.getElementById('loadingOverlay').classList.remove('hidden');
            document.getElementById('submitBtn').disabled = true;
            document.getElementById('btnIcon').classList.add('hidden');
            document.getElementById('btnSpinner').classList.remove('hidden');
            document.getElementById('btnText').textContent = 'Memproses...';

            // Timer
            elapsedSeconds = 0;
            timerInterval = setInterval(() => {
                elapsedSeconds++;
                const m = Math.floor(elapsedSeconds / 60);
                const s = elapsedSeconds % 60;
                document.getElementById('timerDisplay').textContent =
                    `${m}:${s.toString().padStart(2, '0')}`;
            }, 1000);

            return true;
        }

        // =====================================================
        // IMAGE PREVIEW & IMG2IMG
        // =====================================================
        function previewFile(input) {
            if (input.files && input.files[0]) {
                showPreview(input.files[0]);
            }
        }

        function showPreview(file) {
            if (file.size > 10 * 1024 * 1024) {
                alert('❗ File terlalu besar! Maksimal 10MB.');
                document.getElementById('input_image').value = '';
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
            };
            reader.readAsDataURL(file);
        }

        function clearImage(event) {
            event.stopPropagation();
            document.getElementById('input_image').value = '';
            document.getElementById('dzPreview').classList.add('hidden');
            document.getElementById('dzDefault').classList.remove('hidden');
            document.getElementById('strengthSection').classList.add('hidden');
        }

        function handleDrop(event) {
            event.preventDefault();
            event.currentTarget.classList.remove('border-purple-500/50', 'bg-purple-500/5');
            const files = event.dataTransfer.files;
            if (files && files[0]) {
                const dt = new DataTransfer();
                dt.items.add(files[0]);
                document.getElementById('input_image').files = dt.files;
                showPreview(files[0]);
            }
        }

        // Auto-dismiss alerts
        setTimeout(() => {
            ['alertSuccess','alertError'].forEach(id => {
                const el = document.getElementById(id);
                if (el) { el.style.opacity='0'; el.style.transition='opacity 0.5s'; setTimeout(()=>el.remove(),500); }
            });
        }, 8000);
    </script>
</body>
</html>
