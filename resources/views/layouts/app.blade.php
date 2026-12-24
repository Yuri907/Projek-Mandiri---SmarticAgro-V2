<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Monitoring Geospasial') — Smartic Agro</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <script>
        // Sesi habis: API menjawab 401, arahkan kembali ke halaman login.
        const originalFetch = window.fetch;
        window.fetch = async (...args) => {
            const response = await originalFetch(...args);
            if (response.status === 401) window.location.href = @json(route('login'));
            return response;
        };
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }
        .font-mono-numbers {
            font-family: 'JetBrains Mono', monospace;
            font-feature-settings: "tnum";
            font-variant-numeric: tabular-nums;
        }
    </style>
</head>
<body class="{{ request()->routeIs('dashboard') ? 'lg:h-screen lg:overflow-hidden min-h-screen' : 'min-h-full' }} flex flex-col selection:bg-[#d8f8de] selection:text-[#0d2014]">
    <!-- Apple macOS-style Floating Frosted Glass Header & Navigation (Pure Minimalist Segmented Pill) -->
    <header class="relative z-20 pt-2 sm:pt-2.5 pb-1 shrink-0 w-full max-w-[1720px] mx-auto px-3 sm:px-4 flex items-center justify-center">
        <!-- Pure Apple Mac Frosted Glass Segmented Control -->
        <nav class="inline-flex items-center bg-white/50 backdrop-blur-2xl border border-white/80 p-1 rounded-full shadow-[0_4px_20px_rgba(10,35,18,0.08),inset_0_1px_1px_rgba(255,255,255,0.9)]" aria-label="Navigasi Utama">
            <a href="{{ route('dashboard') }}"
               class="px-4 sm:px-5 py-1.5 rounded-full text-xs sm:text-sm font-semibold transition-all duration-200 flex items-center gap-1.5 {{ request()->routeIs('dashboard') ? 'bg-[#dcfce7]/75 text-[#0d2014] shadow-xs border border-white/90 font-bold' : 'text-[#1e3825] hover:text-[#0d2014] hover:bg-white/40' }}">
                <i data-lucide="map" class="w-3.5 h-3.5 {{ request()->routeIs('dashboard') ? 'text-[#1b5e32]' : '' }}"></i>
                <span>Dashboard</span>
            </a>
            <a href="{{ route('raw-data') }}"
               class="px-4 sm:px-5 py-1.5 rounded-full text-xs sm:text-sm font-semibold transition-all duration-200 flex items-center gap-1.5 {{ request()->routeIs('raw-data') ? 'bg-[#dcfce7]/75 text-[#0d2014] shadow-xs border border-white/90 font-bold' : 'text-[#1e3825] hover:text-[#0d2014] hover:bg-white/40' }}">
                <i data-lucide="database" class="w-3.5 h-3.5 {{ request()->routeIs('raw-data') ? 'text-[#1b5e32]' : '' }}"></i>
                <span>Raw Data</span>
            </a>
        </nav>

        @include('partials.logout')
    </header>

    <!-- Main Content Slot -->
    <main class="relative z-10 flex-1 w-full {{ request()->routeIs('dashboard') ? 'max-w-[1720px] mx-auto p-2 sm:p-3 lg:p-3 lg:min-h-0 flex flex-col lg:overflow-hidden' : 'max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8' }}">
        @yield('content')
    </main>

    @unless(request()->routeIs('dashboard'))
    <!-- Refined Minimalist Footer with Frosted Glass (Raw Data page) -->
    <footer class="relative z-10 border-t border-white/60 bg-white/50 backdrop-blur-md mt-auto py-5 text-xs text-[#647d6e]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <span class="font-bold text-[#14281d]">Smartic Agro</span>
                <span>— Platform Pemantauan Sensor Tanah & Lingkungan Real-time</span>
            </div>
            <div class="flex items-center gap-4">
                <span>Peta: &copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer" class="underline hover:text-emerald-700">OpenStreetMap</a></span>
                <span>Zona Waktu: <strong class="text-[#14281d]">WIB (Asia/Jakarta)</strong></span>
            </div>
        </div>
    </footer>
    @endunless
</body>
</html>
