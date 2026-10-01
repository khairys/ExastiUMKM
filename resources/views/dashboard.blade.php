<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Pemantau Sentimen Inovasi UMKM — Dashboard</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Plus Jakarta Sans"', 'sans-serif'],
                    },
                    colors: {
                        brand: {
                            50: '#f0fdf4',
                            100: '#dcfce7',
                            500: '#22c55e',
                            600: '#16a34a',
                            700: '#15803d',
                            900: '#14532d',
                        }
                    }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 antialiased min-h-screen flex flex-col">

    <!-- Navbar -->
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30 shadow-xs">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-emerald-600 to-teal-500 flex items-center justify-center text-white font-black text-xl shadow-md">
                    U
                </div>
                <div>
                    <h1 class="text-lg font-bold text-slate-900 leading-tight">Pemantau Sentimen UMKM</h1>
                    <p class="text-xs text-slate-500">Async Collection & YouTube Relevance Aggregator</p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    RF-10 Async & Relevance
                </span>
                <form action="{{ route('sentiment.reprocess') }}" method="POST">
                    @csrf
                    <button type="submit" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-300 rounded-lg transition-all flex items-center gap-1.5 cursor-pointer">
                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                        Hitung Sentimen
                    </button>
                </form>
                <form action="{{ route('relevance.reprocess') }}" method="POST">
                    @csrf
                    <button type="submit" class="px-3 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg transition-all flex items-center gap-1.5 cursor-pointer">
                        <svg class="w-3.5 h-3.5 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                        Filter Relevansi YT
                    </button>
                </form>
            </div>
        </div>
    </header>

    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">

        <!-- Flash Messages -->
        @if(session('success'))
            <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-start gap-3 shadow-xs">
                <svg class="w-5 h-5 text-emerald-600 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <div class="text-sm font-medium">
                    {{ session('success') }}
                </div>
            </div>
        @endif

        @if($errors->any())
            <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 flex items-start gap-3 shadow-xs">
                <svg class="w-5 h-5 text-rose-600 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <div class="text-sm font-medium">
                    <ul class="list-disc list-inside space-y-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        <!-- Active Polling Progress Card (Dynamically displayed when collection is triggered) -->
        <div id="pollingContainer" class="hidden bg-white rounded-2xl border-2 border-emerald-500 shadow-lg p-6 transition-all duration-300">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-full bg-emerald-100 flex items-center justify-center">
                        <svg class="w-4 h-4 text-emerald-600 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-900" id="pollingTitle">Pengumpulan Opini Sedang Berjalan (Background Worker)...</h3>
                        <p class="text-xs text-slate-500">Worker mengeksekusi API, membersihkan noise, dan menghitung relevansi secara bertahap.</p>
                    </div>
                </div>
                <span id="pollingStatusBadge" class="px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800">
                    Proses Berjalan
                </span>
            </div>

            <div id="pollingRunsList" class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2">
                <!-- Dynamically rendered run cards -->
            </div>
        </div>

        <!-- Grid Top: Input Form & Recent Status -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
            
            <!-- Collection Form (RF-10 Async) -->
            <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-base font-bold text-slate-900 flex items-center gap-2">
                        <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                        Mulai Koleksi Opini (Async Queue)
                    </h2>
                    <span class="text-xs text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded font-mono font-semibold">RF-10</span>
                </div>
                
                <form id="collectionForm" action="{{ route('collect') }}" method="POST" class="space-y-4">
                    @csrf
                    <div>
                        <label for="keyword" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Kata Kunci / Keyword *</label>
                        <input type="text" name="keyword" id="keyword" required placeholder="Contoh: Kopi, Martabak, Batik, Burger..." value="{{ old('keyword', '') }}" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-transparent transition-all">
                    </div>

                    <div>
                        <label for="location" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Lokasi / Wilayah</label>
                        <input type="text" name="location" id="location" placeholder="Contoh: Semarang, Solo, Yogyakarta (opsional)..." value="{{ old('location', '') }}" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-transparent transition-all">
                        <p class="text-[11px] text-slate-400 mt-1">Digunakan untuk pencarian Maps & konteks relevansi YouTube.</p>
                    </div>

                    <div class="pt-2 border-t border-slate-100">
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Sumber Platform</label>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="flex items-center gap-2.5 p-2.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-emerald-50/50 cursor-pointer transition-all">
                                <input type="checkbox" name="sources[]" value="google_maps" checked class="w-4 h-4 text-emerald-600 rounded focus:ring-emerald-500">
                                <span class="text-xs font-semibold text-slate-800 flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full bg-teal-500"></span> Google Maps
                                </span>
                            </label>
                            <label class="flex items-center gap-2.5 p-2.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-rose-50/50 cursor-pointer transition-all">
                                <input type="checkbox" name="sources[]" value="youtube" checked class="w-4 h-4 text-rose-600 rounded focus:ring-rose-500">
                                <span class="text-xs font-semibold text-slate-800 flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full bg-rose-500"></span> YouTube
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 pt-2">
                        <div>
                            <label for="max_items" class="block text-[11px] font-semibold text-slate-500 mb-1">Maks Entitas / Video</label>
                            <select name="max_items" id="max_items" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-medium focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                <option value="5">5 Video / Entitas</option>
                                <option value="10">10 Video / Entitas</option>
                                <option value="12" selected>12 Video / Entitas (Rekomendasi)</option>
                                <option value="15">15 Video / Entitas</option>
                                <option value="20">20 Video / Entitas</option>
                            </select>
                        </div>
                        <div>
                            <label for="max_opinions" class="block text-[11px] font-semibold text-slate-500 mb-1">Maks Opini / Entitas</label>
                            <select name="max_opinions" id="max_opinions" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-medium focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                <option value="5" selected>5 Ulasan/Komentar</option>
                                <option value="10">10 Ulasan/Komentar</option>
                                <option value="20">20 Ulasan/Komentar</option>
                            </select>
                        </div>
                    </div>

                    <button id="submitBtn" type="submit" class="w-full py-3 px-4 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-sm shadow-md hover:shadow-lg transition-all flex items-center justify-center gap-2 mt-4 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                        <span>Mulai Pengumpulan Opini</span>
                    </button>
                </form>
            </div>

            <!-- Recent Collection Runs Status -->
            <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-base font-bold text-slate-900 flex items-center gap-2">
                        <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path></svg>
                        Riwayat Eksekusi Koleksi Terakhir
                    </h2>
                    <span class="text-xs text-slate-400 font-mono">Status & Relevansi</span>
                </div>

                @if($recentRuns->isEmpty())
                    <div class="text-center py-12 text-slate-400">
                        <p class="text-sm">Belum ada riwayat koleksi. Masukkan keyword di samping untuk memulai.</p>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead>
                                <tr class="border-b border-slate-100 text-slate-400 uppercase tracking-wider font-semibold">
                                    <th class="pb-2.5">Target</th>
                                    <th class="pb-2.5">Platform</th>
                                    <th class="pb-2.5">Status / Phase</th>
                                    <th class="pb-2.5 text-center">Ditemukan</th>
                                    <th class="pb-2.5 text-center">Relevan</th>
                                    <th class="pb-2.5 text-center">Irrelevan</th>
                                    <th class="pb-2.5 text-center">Duplikat</th>
                                    <th class="pb-2.5 text-right">Waktu</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($recentRuns as $run)
                                    @php
                                        $hasRunSources = !empty($run->metadata['sources']);
                                        $sourcesCount = $hasRunSources ? count($run->metadata['sources']) : 0;
                                    @endphp
                                    <tr class="hover:bg-slate-50/50 transition-colors">
                                        <td class="py-3 font-semibold text-slate-800">
                                            <div class="flex flex-col items-start gap-1">
                                                <div>
                                                    {{ $run->target->keyword ?? '-' }}
                                                    @if(!empty($run->target->location))
                                                        <span class="text-slate-400 font-normal">({{ $run->target->location }})</span>
                                                    @endif
                                                </div>
                                                @if($hasRunSources)
                                                    <button type="button" onclick="toggleRunSources({{ $run->id }})" class="inline-flex items-center gap-1 text-[10px] font-semibold text-indigo-600 hover:text-indigo-800 bg-indigo-50 hover:bg-indigo-100 px-2 py-0.5 rounded border border-indigo-200 transition-colors cursor-pointer" title="Klik untuk melihat daftar link/sumber pada run ini">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                                        <span>Lihat {{ $sourcesCount }} Sumber</span>
                                                        <svg id="arrow-run-{{ $run->id }}" class="w-2.5 h-2.5 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="py-3">
                                            @if($run->source_type === 'google_maps')
                                                <span class="inline-flex items-center gap-1 font-semibold text-teal-700 bg-teal-50 px-2 py-0.5 rounded-md border border-teal-200">
                                                    Maps
                                                </span>
                                            @else
                                                <span class="inline-flex items-center gap-1 font-semibold text-rose-700 bg-rose-50 px-2 py-0.5 rounded-md border border-rose-200">
                                                    YouTube
                                                </span>
                                            @endif
                                        </td>
                                        <td class="py-3">
                                            <div class="flex flex-col gap-0.5">
                                                @if($run->status === 'success')
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 text-emerald-800 w-fit">
                                                        ✓ Selesai
                                                    </span>
                                                @elseif($run->status === 'running')
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-amber-100 text-amber-800 animate-pulse w-fit">
                                                        Running ({{ $run->phase }})
                                                    </span>
                                                @elseif($run->status === 'failed')
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-rose-100 text-rose-800 w-fit" title="{{ $run->error_message }}">
                                                        ✕ Gagal
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-slate-100 text-slate-800 w-fit">
                                                        Queued
                                                    </span>
                                                @endif
                                                @if($run->source_type === 'youtube' && $run->progress_total)
                                                    <span class="text-[10px] text-slate-400 font-mono">{{ $run->progress_current }}/{{ $run->progress_total }} video</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="py-3 text-center font-mono font-medium text-slate-600">{{ $run->items_found }}</td>
                                        <td class="py-3 text-center font-mono font-bold text-emerald-600">{{ $run->items_relevant }}</td>
                                        <td class="py-3 text-center font-mono font-medium text-slate-400">{{ $run->items_irrelevant }}</td>
                                        <td class="py-3 text-center font-mono font-medium text-amber-600">{{ $run->items_duplicate }}</td>
                                        <td class="py-3 text-right text-slate-400 font-mono text-[11px]">
                                            {{ $run->started_at ? $run->started_at->diffForHumans() : ($run->created_at ? $run->created_at->diffForHumans() : '-') }}
                                        </td>
                                    </tr>

                                    @if($hasRunSources)
                                        <tr id="run-sources-{{ $run->id }}" class="hidden bg-slate-50/90 border-b border-slate-200">
                                            <td colspan="8" class="p-3">
                                                <div class="space-y-2 pl-2">
                                                    <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">
                                                        Sumber & Konten Terpantau Pada Run Ini ({{ $sourcesCount }} Entitas):
                                                    </span>
                                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                                                        @foreach($run->metadata['sources'] as $src)
                                                            @php
                                                                $isSrcYt = ($src['source_type'] ?? '') === 'youtube';
                                                            @endphp
                                                            <div class="p-2.5 bg-white rounded-lg border border-slate-200 text-xs flex flex-col justify-between shadow-2xs">
                                                                <div class="flex items-start justify-between gap-2">
                                                                    <div class="flex items-center gap-1.5 min-w-0">
                                                                        <span class="w-2 h-2 rounded-full {{ $isSrcYt ? 'bg-rose-500' : 'bg-teal-500' }} shrink-0"></span>
                                                                        @if(!empty($src['url']))
                                                                            <a href="{{ $src['url'] }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-slate-800 hover:text-indigo-600 truncate hover:underline flex items-center gap-1" title="{{ $src['name'] ?? '' }}">
                                                                                <span class="truncate">{{ $src['name'] ?? 'Entitas' }}</span>
                                                                                <svg class="w-3 h-3 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                                                                            </a>
                                                                        @else
                                                                            <span class="font-semibold text-slate-800 truncate">{{ $src['name'] ?? 'Entitas' }}</span>
                                                                        @endif
                                                                    </div>
                                                                </div>
                                                                <div class="mt-1.5 flex items-center justify-between text-[11px] text-slate-500 pt-1.5 border-t border-slate-100">
                                                                    <span class="truncate mr-2">{{ $src['channel_name'] ?? $src['address'] ?? ($isSrcYt ? 'YouTube Video' : 'Maps Location') }}</span>
                                                                    <div class="flex items-center gap-2 font-mono shrink-0">
                                                                        <span>{{ $src['items_found'] ?? 0 }} ulasan</span>
                                                                        <span class="text-emerald-600 font-bold">{{ $src['items_relevant'] ?? 0 }} relevan</span>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <!-- Target Scope & Historical Navigation Bar -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold {{ $activeTarget ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-slate-100 text-slate-700 border border-slate-200' }}">
                            <span class="w-2 h-2 rounded-full {{ $activeTarget ? 'bg-emerald-500 animate-pulse' : 'bg-slate-400' }}"></span>
                            {{ $activeTarget ? 'Fokus Target Terakhir' : 'Semua Target (Historis)' }}
                        </span>
                        <h3 class="text-base font-bold text-slate-900">
                            @if($activeTarget)
                                {{ $activeTarget->keyword }}
                                @if($activeTarget->location)
                                    <span class="text-slate-500 font-normal">({{ $activeTarget->location }})</span>
                                @endif
                            @else
                                Seluruh Riwayat Pencarian
                            @endif
                        </h3>
                    </div>
                    <p class="text-xs text-slate-500">
                        @if($activeTarget)
                            Hanya menampilkan indikator dan ulasan untuk pencarian ini. Riwayat pencarian lainnya tetap tersimpan aman di database.
                        @else
                            Menampilkan akumulasi data dari seluruh keyword dan wilayah yang pernah dicari.
                        @endif
                    </p>
                </div>

                @if($targets->isNotEmpty())
                    <div class="flex items-center gap-2 overflow-x-auto pb-1 max-w-full">
                        <span class="text-xs font-semibold text-slate-400 shrink-0">Beralih Target:</span>
                        <div class="flex items-center gap-1.5 flex-nowrap">
                            @foreach($targets as $t)
                                @php
                                    $isSelected = $activeTarget && $activeTarget->id === $t->id && $targetIdParam !== 'all';
                                @endphp
                                <a href="{{ route('dashboard', array_merge(request()->except('page'), ['target_id' => $t->id])) }}"
                                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold transition-all shrink-0 {{ $isSelected ? 'bg-emerald-600 text-white shadow-sm ring-2 ring-emerald-500/20' : 'bg-slate-100 text-slate-700 hover:bg-slate-200 hover:text-slate-900' }}">
                                    <span>{{ $t->keyword }}</span>
                                    @if($t->location)
                                        <span class="{{ $isSelected ? 'text-emerald-200' : 'text-slate-400' }} text-[11px]">({{ $t->location }})</span>
                                    @endif
                                </a>
                            @endforeach

                            <a href="{{ route('dashboard', array_merge(request()->except('page'), ['target_id' => 'all'])) }}"
                               class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-semibold transition-all shrink-0 {{ $targetIdParam === 'all' ? 'bg-slate-800 text-white shadow-sm' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                               title="Lihat seluruh riwayat target sekaligus">
                                🌐 Semua
                            </a>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <!-- Indicators Dashboard (RF-10.10: Exclusively Relevant Opinions) -->
        <section class="space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 flex items-center gap-2">
                        <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                        Indikator Sentimen UMKM
                    </h2>
                    <p class="text-xs text-slate-500">Hanya menghitung opini yang terverifikasi relevan dengan produk/inovasi UMKM (noise difilter)</p>
                </div>
                <span class="text-xs text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-md border border-emerald-200 font-mono font-semibold">Relevant Only</span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
                <!-- Total -->
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                    <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Relevan</span>
                    <p class="text-2xl font-black text-slate-900 mt-1">{{ number_format($indicators['total_opinions']) }}</p>
                    <span class="text-[11px] text-slate-400">Opini Terverifikasi</span>
                </div>

                <!-- Google Maps -->
                <div class="bg-white p-4 rounded-xl border border-teal-100 shadow-xs bg-gradient-to-b from-teal-50/30 to-white">
                    <span class="text-xs font-semibold text-teal-700 uppercase tracking-wider">Google Maps</span>
                    <p class="text-2xl font-black text-teal-900 mt-1">{{ number_format($indicators['google_maps_opinions']) }}</p>
                    <span class="text-[11px] text-teal-600 font-medium">Ulasan Bisnis</span>
                </div>

                <!-- YouTube -->
                <div class="bg-white p-4 rounded-xl border border-rose-100 shadow-xs bg-gradient-to-b from-rose-50/30 to-white">
                    <span class="text-xs font-semibold text-rose-700 uppercase tracking-wider">YouTube Relevan</span>
                    <p class="text-2xl font-black text-rose-900 mt-1">{{ number_format($indicators['youtube_opinions']) }}</p>
                    <span class="text-[11px] text-rose-600 font-medium">Komentar Produk</span>
                </div>

                <!-- Positif -->
                <div class="bg-white p-4 rounded-xl border border-emerald-100 shadow-xs bg-gradient-to-b from-emerald-50/30 to-white">
                    <span class="text-xs font-semibold text-emerald-700 uppercase tracking-wider">Sentimen Positif</span>
                    <p class="text-2xl font-black text-emerald-600 mt-1">{{ number_format($indicators['positive_opinions']) }}</p>
                    <span class="text-[11px] text-emerald-600 font-medium">
                        {{ $indicators['total_opinions'] > 0 ? round(($indicators['positive_opinions'] / $indicators['total_opinions']) * 100) : 0 }}% dari relevan
                    </span>
                </div>

                <!-- Netral -->
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs bg-gradient-to-b from-slate-50/30 to-white">
                    <span class="text-xs font-semibold text-slate-600 uppercase tracking-wider">Sentimen Netral</span>
                    <p class="text-2xl font-black text-slate-700 mt-1">{{ number_format($indicators['neutral_opinions']) }}</p>
                    <span class="text-[11px] text-slate-500 font-medium">
                        {{ $indicators['total_opinions'] > 0 ? round(($indicators['neutral_opinions'] / $indicators['total_opinions']) * 100) : 0 }}% dari relevan
                    </span>
                </div>

                <!-- Negatif -->
                <div class="bg-white p-4 rounded-xl border border-amber-100 shadow-xs bg-gradient-to-b from-amber-50/30 to-white">
                    <span class="text-xs font-semibold text-amber-700 uppercase tracking-wider">Sentimen Negatif</span>
                    <p class="text-2xl font-black text-rose-600 mt-1">{{ number_format($indicators['negative_opinions']) }}</p>
                    <span class="text-[11px] text-amber-600 font-medium">
                        {{ $indicators['total_opinions'] > 0 ? round(($indicators['negative_opinions'] / $indicators['total_opinions']) * 100) : 0 }}% dari relevan
                    </span>
                </div>
            </div>

            <!-- Top Keywords Badges -->
            @if(!empty($indicators['top_keywords']))
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs flex flex-wrap items-center gap-2">
                    <span class="text-xs font-bold text-slate-600 mr-2 flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path></svg>
                        Kata Kunci Sering Muncul (Opini Relevan):
                    </span>
                    @foreach($indicators['top_keywords'] as $kw)
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                            #{{ $kw['word'] }}
                            <span class="text-[10px] bg-slate-200 text-slate-800 px-1.5 py-0.2 rounded-full font-mono">{{ $kw['count'] }}</span>
                        </span>
                    @endforeach
                </div>
            @endif
        </section>

        <!-- Monitored Sources Section (Sumber & Konten Terpantau) -->
        <section class="space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 flex items-center gap-2">
                        <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                        Sumber & Konten Terpantau
                    </h2>
                    <p class="text-xs text-slate-500">
                        Daftar video YouTube dan titik lokasi Google Maps yang dicari oleh sistem beserta status interaksi/komentarnya
                    </p>
                </div>
                <div class="flex items-center gap-2 self-start sm:self-auto">
                    <!-- Source filter pills -->
                    <div class="flex items-center gap-1 p-1 bg-slate-100 rounded-lg text-xs font-semibold">
                        <button type="button" onclick="filterSourceCards('all')" id="source-tab-all" class="px-2.5 py-1 rounded-md bg-white text-slate-900 shadow-2xs font-bold transition-all cursor-pointer">
                            Semua ({{ $exploredSources->count() }})
                        </button>
                        <button type="button" onclick="filterSourceCards('google_maps')" id="source-tab-google_maps" class="px-2.5 py-1 rounded-md text-slate-600 hover:text-slate-900 transition-all cursor-pointer">
                            Maps ({{ $exploredSources->where('source_type', 'google_maps')->count() }})
                        </button>
                        <button type="button" onclick="filterSourceCards('youtube')" id="source-tab-youtube" class="px-2.5 py-1 rounded-md text-slate-600 hover:text-slate-900 transition-all cursor-pointer">
                            YouTube ({{ $exploredSources->where('source_type', 'youtube')->count() }})
                        </button>
                    </div>
                </div>
            </div>

            @if($exploredSources->isEmpty())
                <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-slate-400">
                    <p class="text-sm">Belum ada sumber yang dieksplorasi untuk target ini.</p>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4" id="exploredSourcesGrid">
                    @foreach($exploredSources as $sourceItem)
                        @php
                            $isYt = ($sourceItem['source_type'] ?? '') === 'youtube';
                            $foundCount = $sourceItem['items_found'] ?? 0;
                            $relevantCount = $sourceItem['items_relevant'] ?? 0;
                        @endphp
                        <div class="source-card bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs hover:shadow-md transition-all flex flex-col justify-between space-y-3" data-source-type="{{ $sourceItem['source_type'] ?? '' }}">
                            <div>
                                <!-- Header: Platform Badge & External Link -->
                                <div class="flex items-center justify-between gap-2 mb-2">
                                    @if($isYt)
                                        <span class="inline-flex items-center gap-1 text-[11px] font-bold text-rose-700 bg-rose-50 px-2 py-0.5 rounded-md border border-rose-200">
                                            <svg class="w-3.5 h-3.5 text-rose-600" fill="currentColor" viewBox="0 0 24 24"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>
                                            YouTube
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 text-[11px] font-bold text-teal-700 bg-teal-50 px-2 py-0.5 rounded-md border border-teal-200">
                                            <svg class="w-3.5 h-3.5 text-teal-600" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/></svg>
                                            Google Maps
                                        </span>
                                    @endif

                                    @if(!empty($sourceItem['url']))
                                        <a href="{{ $sourceItem['url'] }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-[11px] font-semibold text-indigo-600 hover:text-indigo-800 bg-indigo-50/70 hover:bg-indigo-100 px-2 py-0.5 rounded-md border border-indigo-200/60 transition-colors">
                                            <span>Buka Sumber</span>
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                                        </a>
                                    @endif
                                </div>

                                <!-- Title -->
                                <h3 class="text-sm font-bold text-slate-800 leading-snug line-clamp-2" title="{{ $sourceItem['name'] ?? '' }}">
                                    {{ $sourceItem['name'] ?? 'Entitas Tanpa Judul' }}
                                </h3>

                                <!-- Meta: Channel / Address / Rating -->
                                <div class="mt-1.5 text-xs text-slate-500 space-y-0.5">
                                    @if($isYt && !empty($sourceItem['channel_name']))
                                        <div class="flex items-center gap-1">
                                            <span class="text-slate-400">Channel:</span>
                                            <span class="font-medium text-slate-700 truncate">{{ $sourceItem['channel_name'] }}</span>
                                        </div>
                                    @elseif(!$isYt)
                                        @if(!empty($sourceItem['address']))
                                            <p class="text-[11px] text-slate-500 line-clamp-1" title="{{ $sourceItem['address'] }}">
                                                📍 {{ $sourceItem['address'] }}
                                            </p>
                                        @endif
                                        @if(!empty($sourceItem['rating']))
                                            <div class="flex items-center gap-1 text-[11px] text-amber-500 font-bold">
                                                <span>★ {{ $sourceItem['rating'] }}</span>
                                                <span class="text-slate-400 font-normal">/ 5</span>
                                            </div>
                                        @endif
                                    @endif
                                </div>
                            </div>

                            <!-- Footer: Comment / Review metrics -->
                            <div class="pt-2.5 border-t border-slate-100">
                                @if($foundCount > 0)
                                    <div class="flex items-center justify-between text-xs">
                                        <span class="text-slate-600 font-medium">
                                            {{ $foundCount }} {{ $isYt ? 'Komentar' : 'Ulasan' }}
                                        </span>
                                        @if($relevantCount > 0)
                                            <span class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">
                                                ✓ {{ $relevantCount }} Relevan
                                            </span>
                                        @else
                                            <span class="inline-flex items-center text-[11px] font-medium text-slate-500 bg-slate-100 px-2 py-0.5 rounded">
                                                0 Relevan
                                            </span>
                                        @endif
                                    </div>
                                @else
                                    <div class="flex items-center gap-1.5 text-[11px] text-slate-500 bg-slate-50 px-2 py-1 rounded border border-slate-200/60">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                        <span>0 komentar (konten tanpa ulasan/sepi)</span>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <!-- Opinion Feed Section (RF-10.10: Relevansi Terverifikasi) -->
        <section class="space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 flex items-center gap-2">
                        <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"></path></svg>
                        Feed Opini Terverifikasi
                    </h2>
                    <p class="text-xs text-slate-500">Hanya menampilkan komentar/ulasan dengan <code class="bg-slate-100 px-1 rounded text-emerald-700">relevance_status = relevant</code></p>
                </div>
                <span class="text-xs text-slate-400 font-mono self-start sm:self-auto">Filter Otomatis Noise YouTube</span>
            </div>

            <!-- Filter Toolbar -->
            <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs flex flex-col md:flex-row items-stretch md:items-center justify-between gap-4">
                <!-- Source Tabs -->
                <div class="flex items-center gap-1 p-1 bg-slate-100 rounded-lg">
                    <a href="{{ request()->fullUrlWithQuery(['source' => 'all']) }}" class="px-3 py-1.5 text-xs font-bold rounded-md transition-all {{ $selectedSource === 'all' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                        Semua Platform
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['source' => 'google_maps']) }}" class="px-3 py-1.5 text-xs font-bold rounded-md transition-all {{ $selectedSource === 'google_maps' ? 'bg-teal-600 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                        Google Maps
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['source' => 'youtube']) }}" class="px-3 py-1.5 text-xs font-bold rounded-md transition-all {{ $selectedSource === 'youtube' ? 'bg-rose-600 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                        YouTube
                    </a>
                </div>

                <!-- Sentiment Filter -->
                <div class="flex items-center gap-2">
                    <span class="text-xs font-semibold text-slate-500">Sentimen:</span>
                    <select onchange="window.location.href=this.value" class="px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-lg text-xs font-medium focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        <option value="{{ request()->fullUrlWithQuery(['sentiment' => 'all']) }}" {{ $selectedSentiment === 'all' ? 'selected' : '' }}>Semua Sentimen</option>
                        <option value="{{ request()->fullUrlWithQuery(['sentiment' => 'positive']) }}" {{ $selectedSentiment === 'positive' ? 'selected' : '' }}>Hanya Positif</option>
                        <option value="{{ request()->fullUrlWithQuery(['sentiment' => 'neutral']) }}" {{ $selectedSentiment === 'neutral' ? 'selected' : '' }}>Hanya Netral</option>
                        <option value="{{ request()->fullUrlWithQuery(['sentiment' => 'negative']) }}" {{ $selectedSentiment === 'negative' ? 'selected' : '' }}>Hanya Negatif</option>
                    </select>
                </div>

                <!-- Search within feed -->
                <form action="{{ route('dashboard') }}" method="GET" class="flex items-center gap-2">
                    @if(request('target_id'))
                        <input type="hidden" name="target_id" value="{{ request('target_id') }}">
                    @endif
                    <input type="hidden" name="source" value="{{ $selectedSource }}">
                    <input type="hidden" name="sentiment" value="{{ $selectedSentiment }}">
                    <input type="text" name="q" placeholder="Cari isi opini / nama..." value="{{ $searchKeyword }}" class="px-3 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500 w-48">
                    @if(!empty($searchKeyword))
                        <a href="{{ request()->fullUrlWithQuery(['q' => null]) }}" class="text-xs text-rose-500 hover:underline">Reset</a>
                    @endif
                </form>
            </div>

            <!-- Opinions List -->
            @if($opinions->isEmpty())
                <div class="bg-white rounded-2xl border border-slate-200 p-12 text-center text-slate-400">
                    <svg class="w-12 h-12 mx-auto text-slate-300 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path></svg>
                    <p class="text-base font-semibold text-slate-600">Tidak ada opini relevan yang ditemukan</p>
                    <p class="text-xs text-slate-400 mt-1">Coba gunakan filter lain atau jalankan pengumpulan data baru melalui form di atas.</p>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($opinions as $opinion)
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs hover:shadow-md transition-shadow p-5 flex flex-col justify-between space-y-4">
                            <!-- Card Header -->
                            <div>
                                <div class="flex items-center justify-between gap-2 mb-2">
                                    <div class="flex items-center gap-2">
                                        @if($opinion->source_type === 'google_maps')
                                            <span class="inline-flex items-center gap-1 font-bold text-[11px] text-teal-800 bg-teal-50 px-2 py-0.5 rounded-md border border-teal-200">
                                                <svg class="w-3 h-3 text-teal-600" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/></svg>
                                                Google Maps
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 font-bold text-[11px] text-rose-800 bg-rose-50 px-2 py-0.5 rounded-md border border-rose-200">
                                                <svg class="w-3 h-3 text-rose-600" fill="currentColor" viewBox="0 0 24 24"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>
                                                YouTube
                                            </span>
                                        @endif

                                        <!-- Rating (If available) -->
                                        @if($opinion->rating !== null)
                                            <span class="inline-flex items-center text-amber-500 font-bold text-xs">
                                                @for($i = 1; $i <= 5; $i++)
                                                    @if($i <= $opinion->rating)
                                                        ★
                                                    @else
                                                        <span class="text-slate-300">★</span>
                                                    @endif
                                                @endfor
                                                <span class="text-slate-500 text-[11px] ml-1 font-mono">({{ $opinion->rating }}/5)</span>
                                            </span>
                                        @endif

                                        <!-- Relevance Badge -->
                                        <span class="inline-flex items-center text-[10px] font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200" title="Alasan: {{ $opinion->relevance_reason }} (Skor: {{ $opinion->relevance_score }})">
                                            ✓ Relevan
                                        </span>

                                        @if($opinion->target && ($activeTarget === null || $targetIdParam === 'all'))
                                            <span class="inline-flex items-center text-[10px] font-semibold text-indigo-700 bg-indigo-50 px-1.5 py-0.5 rounded border border-indigo-200">
                                                🎯 {{ $opinion->target->keyword }}
                                            </span>
                                        @endif
                                    </div>

                                    <!-- Published At -->
                                    <span class="text-[11px] text-slate-400 font-medium">
                                        {{ $opinion->published_at ? $opinion->published_at->diffForHumans() : $opinion->collected_at->diffForHumans() }}
                                    </span>
                                </div>

                                <!-- Source / Origin Context Attribution -->
                                @if($opinion->source)
                                    <div class="mb-3 px-3 py-2 rounded-xl bg-slate-50 border border-slate-200/70 flex items-center justify-between gap-2 text-xs">
                                        <div class="flex items-center gap-1.5 min-w-0">
                                            @if($opinion->source_type === 'google_maps')
                                                <span class="text-teal-700 font-bold shrink-0 text-[11px] flex items-center gap-1">
                                                    <svg class="w-3 h-3 text-teal-600" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/></svg>
                                                    Lokasi:
                                                </span>
                                            @else
                                                <span class="text-rose-700 font-bold shrink-0 text-[11px] flex items-center gap-1">
                                                    <svg class="w-3 h-3 text-rose-600" fill="currentColor" viewBox="0 0 24 24"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>
                                                    Video:
                                                </span>
                                            @endif
                                            <span class="font-semibold text-slate-800 truncate" title="{{ $opinion->source->name }}">
                                                {{ $opinion->source->name }}
                                            </span>
                                            @if(!empty($opinion->source->metadata['channel_name']))
                                                <span class="text-[11px] text-slate-400 shrink-0 hidden sm:inline">({{ $opinion->source->metadata['channel_name'] }})</span>
                                            @endif
                                        </div>
                                        @if($opinion->source->url)
                                            <a href="{{ $opinion->source->url }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-[11px] font-semibold text-indigo-600 hover:text-indigo-800 bg-white px-2 py-0.5 rounded border border-slate-200 shadow-2xs shrink-0 hover:underline">
                                                <span>Buka</span>
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                                            </a>
                                        @endif
                                    </div>
                                @endif

                                <!-- Opinion Content -->
                                <p class="text-sm text-slate-800 leading-relaxed font-normal">
                                    "{{ $opinion->content }}"
                                </p>
                            </div>

                            <!-- Card Footer -->
                            <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                                <span class="font-medium text-slate-500 flex items-center gap-1.5">
                                    <span class="w-6 h-6 rounded-full bg-slate-100 text-slate-600 font-bold flex items-center justify-center text-[10px]">
                                        {{ mb_substr($opinion->author_name ?? 'U', 0, 1) }}
                                    </span>
                                    {{ $opinion->author_name ?? 'Pengguna Anonim' }}
                                </span>

                                <!-- Sentiment Badge -->
                                @if($opinion->sentiment === 'positive')
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                        ● Positif
                                    </span>
                                @elseif($opinion->sentiment === 'negative')
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                        ● Negatif
                                    </span>
                                @elseif($opinion->sentiment === 'neutral')
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        ● Netral
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-50 text-slate-400 border border-slate-200">
                                        Belum Dianalisis
                                    </span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <!-- Pagination -->
                <div class="pt-4">
                    {{ $opinions->links() }}
                </div>
            @endif
        </section>

    </main>

    <!-- Footer -->
    <footer class="bg-white border-t border-slate-200 py-6 mt-12 text-center text-xs text-slate-400">
        <p>Pemantau Sentimen Inovasi UMKM &mdash; Berbasis Laravel 11/12, MySQL, Database Queue, Apify, & YouTube Data API v3</p>
    </footer>

    <!-- JavaScript: Asynchronous Collection & Live Polling (RF-10.6, Sections 26, 27, 84, 85) -->
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.getElementById('collectionForm');
            const submitBtn = document.getElementById('submitBtn');
            const pollingContainer = document.getElementById('pollingContainer');
            const pollingTitle = document.getElementById('pollingTitle');
            const pollingStatusBadge = document.getElementById('pollingStatusBadge');
            const pollingRunsList = document.getElementById('pollingRunsList');
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

            form.addEventListener('submit', async (e) => {
                e.preventDefault();

                // 1. Disable submit button to prevent double-submit (Section 64)
                submitBtn.disabled = true;
                submitBtn.classList.add('opacity-75', 'cursor-not-allowed');
                submitBtn.innerHTML = `
                    <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span>Mengirim ke Queue...</span>
                `;

                try {
                    const formData = new FormData(form);
                    const response = await fetch('{{ route("collect") }}', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: formData,
                    });

                    if (!response.ok && response.status !== 202) {
                        const err = await response.json().catch(() => ({}));
                        alert(err.message || 'Gagal memulai pengumpulan opini.');
                        resetButton();
                        return;
                    }

                    const payload = await response.json();
                    const runs = payload.runs || [];
                    const targetId = payload.target_id || null;

                    if (runs.length === 0) {
                        alert('Tidak ada source yang dipilih.');
                        resetButton();
                        return;
                    }

                    // 2. Reveal Polling Container
                    pollingContainer.classList.remove('hidden');
                    pollingContainer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

                    // Initial render of runs
                    renderRunCards(runs);

                    // 3. Start Polling Loop (Section 85)
                    const runIds = runs.map(r => r.id);
                    pollRuns(runIds, targetId);

                } catch (error) {
                    console.error('Fetch error:', error);
                    alert('Terjadi kesalahan koneksi saat mengirim permintaan.');
                    resetButton();
                }
            });

            function resetButton() {
                submitBtn.disabled = false;
                submitBtn.classList.remove('opacity-75', 'cursor-not-allowed');
                submitBtn.innerHTML = `
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                    <span>Mulai Pengumpulan Opini</span>
                `;
            }

            async function pollRuns(runIds, targetId) {
                const params = new URLSearchParams();
                runIds.forEach(id => params.append('ids[]', id));

                try {
                    const response = await fetch(`{{ route("collection-runs.status") }}?${params.toString()}`, {
                        headers: { 'Accept': 'application/json' }
                    });

                    if (!response.ok) {
                        setTimeout(() => pollRuns(runIds, targetId), 2000);
                        return;
                    }

                    const data = await response.json();
                    const runs = data.runs || [];

                    renderRunCards(runs);

                    const hasUnfinished = runs.some(r => !['success', 'failed'].includes(r.status));

                    if (hasUnfinished) {
                        setTimeout(() => pollRuns(runIds, targetId), 2000);
                    } else {
                        // All finished!
                        pollingTitle.textContent = 'Semua Pekerjaan Selesai! Memperbarui Halaman...';
                        pollingStatusBadge.className = 'px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800';
                        pollingStatusBadge.textContent = 'Selesai';

                        setTimeout(() => {
                            if (targetId) {
                                window.location.href = `/?target_id=${targetId}`;
                            } else {
                                window.location.href = '/';
                            }
                        }, 1500);
                    }
                } catch (err) {
                    console.warn('Polling error, retrying in 2s...', err);
                    setTimeout(() => pollRuns(runIds, targetId), 2000);
                }
            }

            function renderRunCards(runs) {
                pollingRunsList.innerHTML = '';

                runs.forEach(run => {
                    const isMaps = run.source_type === 'google_maps';
                    const platformName = isMaps ? 'Google Maps' : 'YouTube';
                    const platformBg = isMaps ? 'bg-teal-50 border-teal-200 text-teal-800' : 'bg-rose-50 border-rose-200 text-rose-800';

                    let statusBadge = '';
                    if (run.status === 'success') {
                        statusBadge = '<span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 text-emerald-800">✓ Selesai</span>';
                    } else if (run.status === 'running') {
                        statusBadge = `<span class="px-2 py-0.5 rounded text-[11px] font-bold bg-amber-100 text-amber-800 animate-pulse">Running: ${run.phase || 'collecting'}</span>`;
                    } else if (run.status === 'failed') {
                        statusBadge = '<span class="px-2 py-0.5 rounded text-[11px] font-bold bg-rose-100 text-rose-800">✕ Gagal</span>';
                    } else {
                        statusBadge = '<span class="px-2 py-0.5 rounded text-[11px] font-bold bg-slate-100 text-slate-700">Queued</span>';
                    }

                    let progressDetail = '';
                    if (isMaps) {
                        if (run.status === 'running') {
                            progressDetail = '<p class="text-xs text-teal-700 font-medium animate-pulse mt-2">Sedang mengambil ulasan dari Apify...</p>';
                        } else if (run.status === 'success') {
                            progressDetail = `<p class="text-xs text-slate-600 mt-2">${run.items_saved} ulasan baru disimpan.</p>`;
                        }
                    } else {
                        // YouTube
                        if (run.progress_total) {
                            progressDetail = `
                                <div class="mt-2">
                                    <div class="flex justify-between text-[11px] text-slate-500 mb-1">
                                        <span>Progress Video:</span>
                                        <span class="font-mono font-bold">${run.progress_current || 0} / ${run.progress_total} Video</span>
                                    </div>
                                    <div class="w-full bg-slate-100 h-1.5 rounded-full overflow-hidden">
                                        <div class="bg-rose-500 h-full rounded-full transition-all duration-300" style="width: ${Math.round(((run.progress_current || 0) / run.progress_total) * 100)}%"></div>
                                    </div>
                                </div>
                            `;
                        } else if (run.status === 'running') {
                            progressDetail = '<p class="text-xs text-rose-700 font-medium animate-pulse mt-2">Sedang mencari video dan komentar YouTube...</p>';
                        }
                    }

                    if (run.error_message) {
                        progressDetail += `<p class="text-xs text-rose-600 mt-1 font-medium">Error: ${run.error_message}</p>`;
                    }

                    const card = document.createElement('div');
                    card.className = 'p-4 rounded-xl border border-slate-200 bg-slate-50/50';
                    card.innerHTML = `
                        <div class="flex items-center justify-between">
                            <span class="inline-flex items-center gap-1.5 font-bold text-xs px-2.5 py-0.5 rounded-md border ${platformBg}">
                                ${platformName}
                            </span>
                            ${statusBadge}
                        </div>
                        ${progressDetail}
                        <div class="grid grid-cols-4 gap-2 mt-3 pt-3 border-t border-slate-200/60 text-center font-mono text-[11px]">
                            <div class="bg-white p-1.5 rounded border border-slate-200">
                                <span class="block text-[10px] text-slate-400 font-sans">Ditemukan</span>
                                <span class="font-bold text-slate-700">${run.items_found || 0}</span>
                            </div>
                            <div class="bg-white p-1.5 rounded border border-emerald-200">
                                <span class="block text-[10px] text-emerald-600 font-sans">Relevan</span>
                                <span class="font-bold text-emerald-700">${run.items_relevant || 0}</span>
                            </div>
                            <div class="bg-white p-1.5 rounded border border-slate-200">
                                <span class="block text-[10px] text-slate-400 font-sans">Irrelevan</span>
                                <span class="font-bold text-slate-500">${run.items_irrelevant || 0}</span>
                            </div>
                            <div class="bg-white p-1.5 rounded border border-amber-200">
                                <span class="block text-[10px] text-amber-600 font-sans">Duplikat</span>
                                <span class="font-bold text-amber-700">${run.items_duplicate || 0}</span>
                            </div>
                        </div>
                        ${run.sources && run.sources.length > 0 ? `
                            <div class="mt-3 pt-2.5 border-t border-slate-200">
                                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block mb-1">
                                    Sumber Terdeteksi (${run.sources.length}):
                                </span>
                                <div class="space-y-1 max-h-36 overflow-y-auto">
                                    ${run.sources.map(s => `
                                        <div class="flex items-center justify-between text-[11px] bg-white p-1.5 rounded border border-slate-200/70">
                                            <div class="flex items-center gap-1.5 truncate mr-2">
                                                <span class="w-1.5 h-1.5 rounded-full ${s.source_type === 'google_maps' ? 'bg-teal-500' : 'bg-rose-500'} shrink-0"></span>
                                                ${s.url ? `<a href="${s.url}" target="_blank" class="truncate font-semibold text-slate-700 hover:text-indigo-600 hover:underline">${s.name || 'Entitas'}</a>` : `<span class="truncate font-medium text-slate-700">${s.name || 'Entitas'}</span>`}
                                            </div>
                                            <span class="font-mono text-[10px] text-slate-500 shrink-0">${s.items_found || 0} ulasan (${s.items_relevant || 0} rel)</span>
                                        </div>
                                    `).join('')}
                                </div>
                            </div>
                        ` : ''}
                    `;
                    pollingRunsList.appendChild(card);
                });
            }
        });

        // Global functions for inline actions
        function toggleRunSources(runId) {
            const row = document.getElementById(`run-sources-${runId}`);
            const arrow = document.getElementById(`arrow-run-${runId}`);
            if (row) {
                row.classList.toggle('hidden');
                if (arrow) {
                    arrow.classList.toggle('rotate-180');
                }
            }
        }

        function filterSourceCards(type) {
            const grid = document.getElementById('exploredSourcesGrid');
            if (!grid) return;
            const cards = grid.querySelectorAll('.source-card');
            cards.forEach(card => {
                if (type === 'all' || card.dataset.sourceType === type) {
                    card.classList.remove('hidden');
                } else {
                    card.classList.add('hidden');
                }
            });

            // Update tab styling
            ['all', 'google_maps', 'youtube'].forEach(t => {
                const tab = document.getElementById(`source-tab-${t}`);
                if (tab) {
                    if (t === type) {
                        tab.className = 'px-2.5 py-1 rounded-md bg-white text-slate-900 shadow-2xs font-bold transition-all cursor-pointer';
                    } else {
                        tab.className = 'px-2.5 py-1 rounded-md text-slate-600 hover:text-slate-900 transition-all cursor-pointer';
                    }
                }
            });
        }
    </script>
</body>
</html>
