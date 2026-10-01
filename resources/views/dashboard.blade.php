<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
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
                    <p class="text-xs text-slate-500">Google Maps & YouTube Public Opinion Aggregator</p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    MVP Production Ready
                </span>
                <form action="{{ route('sentiment.reprocess') }}" method="POST">
                    @csrf
                    <button type="submit" class="px-3.5 py-1.5 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-300 rounded-lg transition-all flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                        Hitung Ulang Sentimen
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

        <!-- Grid Top: Input Form & Recent Status -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
            
            <!-- Collection Form (T08) -->
            <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-base font-bold text-slate-900 flex items-center gap-2">
                        <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                        Mulai Koleksi Opini
                    </h2>
                    <span class="text-xs text-slate-400 font-mono">T08 UI</span>
                </div>
                
                <form action="{{ route('collect') }}" method="POST" class="space-y-4">
                    @csrf
                    <div>
                        <label for="keyword" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Kata Kunci / Keyword *</label>
                        <input type="text" name="keyword" id="keyword" required placeholder="Contoh: Kopi, Keripik Tempe, Batik..." value="{{ old('keyword', 'kopi') }}" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-transparent transition-all">
                    </div>

                    <div>
                        <label for="location" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Lokasi / Wilayah</label>
                        <input type="text" name="location" id="location" placeholder="Contoh: Semarang, Solo, Yogyakarta..." value="{{ old('location', 'Semarang') }}" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-transparent transition-all">
                        <p class="text-[11px] text-slate-400 mt-1">Digunakan untuk filter Google Maps & memperluas konteks query YouTube.</p>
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
                                <option value="1">1 Entitas (Cepat)</option>
                                <option value="2" selected>2 Entitas (Rekomendasi)</option>
                                <option value="3">3 Entitas</option>
                            </select>
                        </div>
                        <div>
                            <label for="max_opinions" class="block text-[11px] font-semibold text-slate-500 mb-1">Maks Opini / Entitas</label>
                            <select name="max_opinions" id="max_opinions" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-medium focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                <option value="5">5 Ulasan/Komentar</option>
                                <option value="10" selected>10 Ulasan/Komentar</option>
                                <option value="15">15 Ulasan/Komentar</option>
                            </select>
                        </div>
                    </div>

                    <button type="submit" class="w-full py-3 px-4 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-sm shadow-md hover:shadow-lg transition-all flex items-center justify-center gap-2 mt-4 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                        Mulai Pengumpulan Opini
                    </button>
                </form>
            </div>

            <!-- Recent Collection Runs Status (T07) -->
            <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-base font-bold text-slate-900 flex items-center gap-2">
                        <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path></svg>
                        Riwayat Eksekusi Koleksi Terakhir
                    </h2>
                    <span class="text-xs text-slate-400 font-mono">T07 Status</span>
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
                                    <th class="pb-2.5">Status</th>
                                    <th class="pb-2.5 text-center">Ditemukan</th>
                                    <th class="pb-2.5 text-center">Baru</th>
                                    <th class="pb-2.5 text-center">Duplikat</th>
                                    <th class="pb-2.5 text-right">Waktu</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($recentRuns as $run)
                                    <tr class="hover:bg-slate-50/50 transition-colors">
                                        <td class="py-3 font-semibold text-slate-800">
                                            {{ $run->target->keyword ?? '-' }}
                                            @if(!empty($run->target->location))
                                                <span class="text-slate-400 font-normal">({{ $run->target->location }})</span>
                                            @endif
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
                                            @if($run->status === 'success')
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 text-emerald-800">
                                                    ✓ Success
                                                </span>
                                            @elseif($run->status === 'running')
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-amber-100 text-amber-800 animate-pulse">
                                                    Running...
                                                </span>
                                            @elseif($run->status === 'failed')
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-rose-100 text-rose-800" title="{{ $run->error_message }}">
                                                    ✕ Failed
                                                </span>
                                            @else
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-slate-100 text-slate-800">
                                                    Pending
                                                </span>
                                            @endif
                                        </td>
                                        <td class="py-3 text-center font-mono font-medium text-slate-600">{{ $run->items_found }}</td>
                                        <td class="py-3 text-center font-mono font-bold text-emerald-600">+{{ $run->items_saved }}</td>
                                        <td class="py-3 text-center font-mono font-medium text-amber-600">{{ $run->items_duplicate }}</td>
                                        <td class="py-3 text-right text-slate-400 font-mono text-[11px]">
                                            {{ $run->started_at ? $run->started_at->diffForHumans() : '-' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

        </div>

        <!-- Indicators Dashboard (T10) -->
        <section class="space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-bold text-slate-900 flex items-center gap-2">
                    <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                    Indikator Ringkas
                </h2>
                <span class="text-xs text-slate-400 font-mono">T10 Indicators</span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
                <!-- Total -->
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                    <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Opini</span>
                    <p class="text-2xl font-black text-slate-900 mt-1">{{ number_format($indicators['total_opinions']) }}</p>
                    <span class="text-[11px] text-slate-400">Tersimpan di DB</span>
                </div>

                <!-- Google Maps -->
                <div class="bg-white p-4 rounded-xl border border-teal-100 shadow-xs bg-gradient-to-b from-teal-50/30 to-white">
                    <span class="text-xs font-semibold text-teal-700 uppercase tracking-wider">Google Maps</span>
                    <p class="text-2xl font-black text-teal-900 mt-1">{{ number_format($indicators['google_maps_opinions']) }}</p>
                    <span class="text-[11px] text-teal-600 font-medium">Ulasan Bisnis</span>
                </div>

                <!-- YouTube -->
                <div class="bg-white p-4 rounded-xl border border-rose-100 shadow-xs bg-gradient-to-b from-rose-50/30 to-white">
                    <span class="text-xs font-semibold text-rose-700 uppercase tracking-wider">YouTube</span>
                    <p class="text-2xl font-black text-rose-900 mt-1">{{ number_format($indicators['youtube_opinions']) }}</p>
                    <span class="text-[11px] text-rose-600 font-medium">Komentar Video</span>
                </div>

                <!-- Positif -->
                <div class="bg-white p-4 rounded-xl border border-emerald-100 shadow-xs bg-gradient-to-b from-emerald-50/30 to-white">
                    <span class="text-xs font-semibold text-emerald-700 uppercase tracking-wider">Sentimen Positif</span>
                    <p class="text-2xl font-black text-emerald-600 mt-1">{{ number_format($indicators['positive_opinions']) }}</p>
                    <span class="text-[11px] text-emerald-600 font-medium">
                        {{ $indicators['total_opinions'] > 0 ? round(($indicators['positive_opinions'] / $indicators['total_opinions']) * 100) : 0 }}% dari total
                    </span>
                </div>

                <!-- Netral -->
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs bg-gradient-to-b from-slate-50/30 to-white">
                    <span class="text-xs font-semibold text-slate-600 uppercase tracking-wider">Sentimen Netral</span>
                    <p class="text-2xl font-black text-slate-700 mt-1">{{ number_format($indicators['neutral_opinions']) }}</p>
                    <span class="text-[11px] text-slate-500 font-medium">
                        {{ $indicators['total_opinions'] > 0 ? round(($indicators['neutral_opinions'] / $indicators['total_opinions']) * 100) : 0 }}% dari total
                    </span>
                </div>

                <!-- Negatif -->
                <div class="bg-white p-4 rounded-xl border border-amber-100 shadow-xs bg-gradient-to-b from-amber-50/30 to-white">
                    <span class="text-xs font-semibold text-amber-700 uppercase tracking-wider">Sentimen Negatif</span>
                    <p class="text-2xl font-black text-rose-600 mt-1">{{ number_format($indicators['negative_opinions']) }}</p>
                    <span class="text-[11px] text-amber-600 font-medium">
                        {{ $indicators['total_opinions'] > 0 ? round(($indicators['negative_opinions'] / $indicators['total_opinions']) * 100) : 0 }}% dari total
                    </span>
                </div>
            </div>

            <!-- Top Keywords Badges -->
            @if(!empty($indicators['top_keywords']))
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs flex flex-wrap items-center gap-2">
                    <span class="text-xs font-bold text-slate-600 mr-2 flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path></svg>
                        Kata Kunci Sering Muncul:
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

        <!-- Opinion Feed Section (T09) -->
        <section class="space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 flex items-center gap-2">
                        <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"></path></svg>
                        Feed Opini Terpadu
                    </h2>
                    <p class="text-xs text-slate-500">Ulasan & komentar publik dari database (diurutkan berdasarkan tanggal terbaru)</p>
                </div>
                <span class="text-xs text-slate-400 font-mono self-start sm:self-auto">T09 Feed</span>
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
                    <p class="text-base font-semibold text-slate-600">Tidak ada opini yang ditemukan</p>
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
                                    </div>

                                    <!-- Published At -->
                                    <span class="text-[11px] text-slate-400 font-medium">
                                        {{ $opinion->published_at ? $opinion->published_at->diffForHumans() : $opinion->collected_at->diffForHumans() }}
                                    </span>
                                </div>

                                <!-- Source / Business Name -->
                                @if($opinion->source)
                                    <div class="mb-2">
                                        @if($opinion->source->url)
                                            <a href="{{ $opinion->source->url }}" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-slate-600 hover:text-emerald-600 hover:underline flex items-center gap-1">
                                                {{ $opinion->source->name }}
                                                <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                                            </a>
                                        @else
                                            <span class="text-xs font-semibold text-slate-600">{{ $opinion->source->name }}</span>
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
        <p>Pemantau Sentimen Inovasi UMKM &mdash; Berbasis Laravel 11/12, MySQL, Apify, & YouTube Data API v3</p>
    </footer>

</body>
</html>
