@extends('layouts.app')

@section('title', 'Monitoring Geospasial')

@section('content')
<div x-data="{
        // Polling controller
        polling: null,
        
        // Map controller state
        mapInstance: null,
        activeBasemap: 'satellite',
        activeMode: 'distribution',
        activeRadius: 5,
        radiusTarget: 'selected',
        customRadiusInput: 5,
        legendOpen: false,
        totalLocations: {{ $overview['total_points'] ?? 0 }},
        totalMeasurements: {{ $overview['total_records'] ?? 0 }},
        selectedPoint: null,
        isFullscreen: false,

        init() {
            // Listen for map point events
            window.addEventListener('sensor-points-loaded', (e) => {
                if (e.detail) {
                    this.totalLocations = e.detail.count;
                    this.totalMeasurements = e.detail.totalSamples;
                }
            });

            window.addEventListener('sensor-point-selected', (e) => {
                this.selectedPoint = e.detail;
            });

            // Sync with browser native fullscreen exit
            document.addEventListener('fullscreenchange', () => {
                if (!document.fullscreenElement && this.isFullscreen) {
                    this.isFullscreen = false;
                    this.$nextTick(() => {
                        if (this.mapInstance && this.mapInstance.map) {
                            this.mapInstance.map.invalidateSize();
                        }
                        if (window.lucide) window.lucide.createIcons();
                    });
                }
            });
        },

        toggleFullscreen() {
            this.isFullscreen = !this.isFullscreen;
            const el = this.$refs.mapCard;
            if (this.isFullscreen) {
                if (el && el.requestFullscreen && !document.fullscreenElement) {
                    el.requestFullscreen().catch(() => {});
                }
            } else {
                if (document.fullscreenElement) {
                    document.exitFullscreen().catch(() => {});
                }
            }

            this.$nextTick(() => {
                if (this.mapInstance && this.mapInstance.map) {
                    this.mapInstance.map.invalidateSize();
                }
                setTimeout(() => {
                    if (this.mapInstance && this.mapInstance.map) {
                        this.mapInstance.map.invalidateSize();
                    }
                    if (window.lucide) window.lucide.createIcons();
                }, 300);
            });
        },

        setBasemap(type) {
            this.activeBasemap = type;
            if (this.mapInstance) this.mapInstance.setBasemap(type);
        },

        setMode(mode) {
            this.activeMode = mode;
            if (this.mapInstance) this.mapInstance.setMode(mode);
        },

        setRadius(meters) {
            this.activeRadius = Number(meters);
            if (this.mapInstance) this.mapInstance.setRadius(this.activeRadius);
        },

        setRadiusTarget(target) {
            this.radiusTarget = target;
            if (this.mapInstance) this.mapInstance.setRadiusTarget(target);
        },

        applyCustomRadius() {
            const r = Math.max(1, Math.min(500, Number(this.customRadiusInput) || 5));
            this.activeRadius = r;
            if (this.mapInstance) this.mapInstance.setRadius(r);
        },

        recenterLatest() {
            if (this.mapInstance) this.mapInstance.centerOnLatest();
        },

        resetBandarLampung() {
            if (this.mapInstance) this.mapInstance.resetBandarLampung();
        },

        fitAll() {
            if (this.mapInstance) this.mapInstance.fitAllPoints();
        },

        zoomIn() {
            if (this.mapInstance) this.mapInstance.zoomIn();
        },

        zoomOut() {
            if (this.mapInstance) this.mapInstance.zoomOut();
        }
     }"
     x-init="init()"
     @keydown.escape.window="if (isFullscreen) toggleFullscreen()"
     class="flex flex-col lg:h-full lg:overflow-hidden">

    <div x-data="sensorPolling({
            initialOverview: @js($overview),
            pollSeconds: {{ $pollSeconds }},
            isDemo: {{ $isDemo ? 'true' : 'false' }}
         })"
         class="flex flex-col lg:h-full lg:overflow-hidden gap-2.5 sm:gap-3">

        <!-- ========================================================================= -->
        <!-- TOP ROW: 3 LEFT CARDS + LARGE MAP CANVAS (USER WIREFRAME ALIGNMENT)       -->
        <!-- ========================================================================= -->
        <div class="grid grid-cols-1 lg:grid-cols-5 lg:flex-1 lg:min-h-0 gap-2.5 sm:gap-3">

            <!-- LEFT COLUMN: 3 CARDS STACKED VERTICALLY (COL 1 / 5 = 20% WIDTH) -->
            <div class="lg:col-span-1 flex flex-col gap-2.5 sm:gap-3 lg:h-full min-h-0">
                
                <!-- 1. Suhu Tanah -->
                <div class="glass-card p-3 sm:p-3.5 flex-1 min-h-[110px] lg:min-h-0 flex flex-col justify-between group"
                     :class="updatedMetrics.flash ? 'metric-updated' : ''">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <div class="w-7 h-7 rounded-full bg-[#1e7039]/20 border border-[#1e7039]/30 flex items-center justify-center text-[#134424] shrink-0">
                                <i data-lucide="thermometer" class="w-3.5 h-3.5"></i>
                            </div>
                            <span class="text-xs font-bold text-[#0d2014]">Suhu Tanah</span>
                        </div>
                        <div class="w-6 h-6 rounded-full bg-white/40 hover:bg-white/70 border border-white/60 flex items-center justify-center text-[#1e4028]/60 group-hover:text-[#134424] transition-colors">
                            <i data-lucide="arrow-up-right" class="w-3 h-3"></i>
                        </div>
                    </div>
                    <div class="my-auto py-1">
                        <div class="text-2xl sm:text-3xl font-black text-[#0d2014] font-mono-numbers tracking-tight flex items-baseline gap-1">
                            <span x-text="formatNumber(latest ? latest.soil_temperature : null, 1)">
                                {{ $latest && $latest->soil_temperature !== null ? number_format($latest->soil_temperature, 1) : '—' }}
                            </span>
                            <span class="text-xs font-semibold text-[#52755e]">°C</span>
                        </div>
                    </div>
                    <!-- Visual Accent: Frequency Spectrum Bars & Dot Capsule Row -->
                    <div class="pt-1 border-t border-stone-200/40">
                        <div class="flex items-center justify-between gap-1">
                            <!-- 10-bar mini thermal frequency spectrum (Reference design style) -->
                            <div class="flex items-end gap-1 h-4">
                                <span class="w-1 h-1.5 rounded-full bg-[#dcfce7]"></span>
                                <span class="w-1 h-2.5 rounded-full bg-[#dcfce7]"></span>
                                <span class="w-1 h-2 rounded-full bg-[#dcfce7]"></span>
                                <span class="w-1 h-3.5 rounded-full bg-[#1e7039]"></span>
                                <span class="w-1 h-4 rounded-full bg-[#15552b]"></span>
                                <span class="w-1 h-3 rounded-full bg-[#1e7039]"></span>
                                <span class="w-1 h-2 rounded-full bg-[#dcfce7]"></span>
                                <span class="w-1 h-1.5 rounded-full bg-[#dcfce7]"></span>
                            </div>
                            <!-- Dot capsules -->
                            <div class="flex items-center gap-1">
                                <span class="w-2.5 h-1.5 rounded-full bg-[#dcfce7]"></span>
                                <span class="w-2.5 h-1.5 rounded-full bg-[#dcfce7]"></span>
                                <span class="w-2.5 h-1.5 rounded-full bg-[#1e7039]"></span>
                                <span class="w-2.5 h-1.5 rounded-full bg-[#15552b]"></span>
                                <span class="w-2.5 h-1.5 rounded-full bg-[#1e7039]"></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2. Kelembapan Tanah -->
                <div class="glass-card p-3 sm:p-3.5 flex-1 min-h-[110px] lg:min-h-0 flex flex-col justify-between group"
                     :class="updatedMetrics.flash ? 'metric-updated' : ''">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <div class="w-7 h-7 rounded-full bg-[#1e7039]/20 border border-[#1e7039]/30 flex items-center justify-center text-[#134424] shrink-0">
                                <i data-lucide="droplet" class="w-3.5 h-3.5"></i>
                            </div>
                            <span class="text-xs font-bold text-[#0d2014]">Kelembapan Tanah</span>
                        </div>
                        <div class="w-6 h-6 rounded-full bg-white/40 hover:bg-white/70 border border-white/60 flex items-center justify-center text-[#1e4028]/60 group-hover:text-[#134424] transition-colors">
                            <i data-lucide="arrow-up-right" class="w-3 h-3"></i>
                        </div>
                    </div>
                    <div class="my-auto py-1">
                        <div class="text-2xl sm:text-3xl font-black text-[#0d2014] font-mono-numbers tracking-tight flex items-baseline gap-1">
                            <span x-text="formatNumber(latest ? latest.soil_moisture : null, 1)">
                                {{ $latest && $latest->soil_moisture !== null ? number_format($latest->soil_moisture, 1) : '—' }}
                            </span>
                            <span class="text-xs font-semibold text-[#52755e]">%</span>
                        </div>
                    </div>
                    <!-- Visual Accent: Segmented Moisture Level Track (8 capsules) -->
                    <div class="pt-1 border-t border-stone-200/40">
                        <div class="flex items-center justify-between gap-1">
                            <!-- Moisture capacity track: 3 active, 5 inactive -->
                            <div class="flex items-center gap-1 w-full">
                                <span class="h-1.5 flex-1 rounded-full bg-[#15552b]"></span>
                                <span class="h-1.5 flex-1 rounded-full bg-[#1e7039]"></span>
                                <span class="h-1.5 flex-1 rounded-full bg-[#1e7039]"></span>
                                <span class="h-1.5 flex-1 rounded-full bg-[#dcfce7]"></span>
                                <span class="h-1.5 flex-1 rounded-full bg-[#dcfce7]"></span>
                                <span class="h-1.5 flex-1 rounded-full bg-[#dcfce7]"></span>
                                <span class="h-1.5 flex-1 rounded-full bg-[#dcfce7]"></span>
                                <span class="h-1.5 flex-1 rounded-full bg-[#dcfce7]"></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 3. pH Tanah -->
                <div class="glass-card p-3 sm:p-3.5 flex-1 min-h-[110px] lg:min-h-0 flex flex-col justify-between group"
                     :class="updatedMetrics.flash ? 'metric-updated' : ''">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <div class="w-7 h-7 rounded-full bg-[#1e7039]/20 border border-[#1e7039]/30 flex items-center justify-center text-[#134424] shrink-0">
                                <i data-lucide="flask-conical" class="w-3.5 h-3.5"></i>
                            </div>
                            <span class="text-xs font-bold text-[#0d2014]">pH Tanah</span>
                        </div>
                        <div class="w-6 h-6 rounded-full bg-white/40 hover:bg-white/70 border border-white/60 flex items-center justify-center text-[#1e4028]/60 group-hover:text-[#134424] transition-colors">
                            <i data-lucide="arrow-up-right" class="w-3 h-3"></i>
                        </div>
                    </div>
                    <div class="my-auto py-1">
                        <div class="text-2xl sm:text-3xl font-black text-[#0d2014] font-mono-numbers tracking-tight flex items-baseline gap-1">
                            <span x-text="formatNumber(latest ? latest.soil_ph : null, 2)">
                                {{ $latest && $latest->soil_ph !== null ? number_format($latest->soil_ph, 2) : '—' }}
                            </span>
                            <span class="text-xs font-semibold text-[#52755e]">pH</span>
                        </div>
                    </div>
                    <!-- Visual Accent: Clean Scientific pH Spectrum Rail (0 - 14) with Floating Indicator -->
                    <div class="pt-1 border-t border-stone-200/40">
                        <div class="relative w-full h-2 rounded-full bg-gradient-to-r from-amber-500 via-[#1e7039] to-indigo-600 p-[1px]">
                            <!-- Floating circular indicator needle based on current pH (0 to 14) -->
                            <div class="absolute top-1/2 -translate-y-1/2 -translate-x-1/2 w-3 h-3 rounded-full bg-white border-2 border-[#0d2014] shadow-xs transition-all duration-300 pointer-events-none"
                                 :style="`left: ${Math.min(95, Math.max(5, ((latest ? Number(latest.soil_ph) : {{ $latest->soil_ph ?? 4.7 }}) / 14) * 100))}%`">
                            </div>
                        </div>
                        <div class="flex items-center justify-between text-[9px] font-mono text-[#52755e] mt-1 px-0.5">
                            <span>0</span>
                            <span class="font-bold text-[#15552b]">7.0</span>
                            <span>14</span>
                        </div>
                    </div>
                </div>

            </div>

            <!-- RIGHT MAIN: LARGE INTERACTIVE GEOSPATIAL MAP (COLS 2-5 / 5 = 80% WIDTH, FULLSCREEN CAPABLE) -->
            <div x-ref="mapCard"
                 :class="isFullscreen ? 'fixed inset-0 z-[9999] rounded-none p-3 sm:p-4 bg-stone-900/90 backdrop-blur-2xl h-screen w-screen space-y-2' : 'lg:col-span-4 glass-panel rounded-[24px] p-2 sm:p-2.5 flex flex-col h-[520px] lg:h-full min-h-0 space-y-1.5'"
                 class="transition-all duration-300 flex flex-col">
                
                <!-- DEDICATED COMPACT MAP TOOLBAR (RAZOR-SHARP SINGLE ROW, NO OVER-INFORMATION, NO PULSING DOT) -->
                <div class="flex items-center justify-between gap-2 bg-white/55 backdrop-blur-xl px-3 py-1.5 rounded-2xl border border-white/80 shadow-xs shrink-0 overflow-x-auto">
                    
                    <!-- Left: Basemap & Mode Segmented Controls -->
                    <div class="flex items-center gap-1.5 shrink-0">
                        
                        <!-- Basemap Switcher -->
                        <div class="flex items-center bg-white/80 p-0.5 rounded-lg border border-white/90 shadow-xs">
                            <button type="button"
                                    @click="setBasemap('street')"
                                    :class="activeBasemap === 'street' ? 'glass-button-active font-bold shadow-xs' : 'text-[#3b5344] hover:text-[#0d2014]'"
                                    class="px-2 py-1 rounded-md text-xs transition-all cursor-pointer">
                                Peta Jalan
                            </button>
                            <button type="button"
                                    @click="setBasemap('satellite')"
                                    :class="activeBasemap === 'satellite' ? 'glass-button-active font-bold shadow-xs' : 'text-[#3b5344] hover:text-[#0d2014]'"
                                    class="px-2 py-1 rounded-md text-xs transition-all cursor-pointer">
                                Satelit
                            </button>
                            <button type="button"
                                    @click="setBasemap('hybrid')"
                                    :class="activeBasemap === 'hybrid' ? 'glass-button-active font-bold shadow-xs' : 'text-[#3b5344] hover:text-[#0d2014]'"
                                    class="px-2 py-1 rounded-md text-xs transition-all cursor-pointer">
                                Hybrid
                            </button>
                        </div>

                        <div class="h-4 w-px bg-stone-300/80 mx-0.5 hidden sm:block"></div>

                        <!-- Mode Switcher -->
                        <div class="flex items-center bg-white/80 p-0.5 rounded-lg border border-white/90 shadow-xs">
                            <button type="button"
                                    @click="setMode('distribution')"
                                    :class="activeMode === 'distribution' ? 'glass-button-active font-bold shadow-xs' : 'text-[#3b5344] hover:text-[#0d2014]'"
                                    class="px-2 py-1 rounded-md text-xs transition-all cursor-pointer flex items-center gap-1"
                                    title="Sebaran Sampel Bandar Lampung">
                                <i data-lucide="activity" class="w-3 h-3 text-[#1e7039]" :class="activeMode === 'distribution' ? 'text-white' : ''"></i>
                                <span>Sebaran</span>
                            </button>
                            <button type="button"
                                    @click="setMode('detail')"
                                    :class="activeMode === 'detail' ? 'glass-button-active font-bold shadow-xs' : 'text-[#3b5344] hover:text-[#0d2014]'"
                                    class="px-2 py-1 rounded-md text-xs transition-all cursor-pointer flex items-center gap-1"
                                    title="Titik Detail Marker">
                                <i data-lucide="map-pin" class="w-3 h-3 text-[#1e7039]" :class="activeMode === 'detail' ? 'text-white' : ''"></i>
                                <span>Detail</span>
                            </button>
                            <button type="button"
                                    @click="setMode('radius')"
                                    :class="activeMode === 'radius' ? 'glass-button-active font-bold shadow-xs' : 'text-[#3b5344] hover:text-[#0d2014]'"
                                    class="px-2 py-1 rounded-md text-xs transition-all cursor-pointer flex items-center gap-1"
                                    title="Radius Jarak Pengukuran">
                                <i data-lucide="circle-dot" class="w-3 h-3 text-[#1e7039]" :class="activeMode === 'radius' ? 'text-white' : ''"></i>
                                <span>Radius</span>
                            </button>
                        </div>

                    </div>

                    <!-- Right: Quick Actions (Clean, No Verbose Strings, No Pulsing Dot) -->
                    <div class="flex items-center gap-1 shrink-0">
                        
                        <!-- Reset Bandar Lampung -->
                        <button type="button"
                                @click="resetBandarLampung()"
                                title="Reset Tinjauan Bandar Lampung"
                                class="px-2 py-1 rounded-lg bg-white/80 hover:bg-white active:scale-95 text-[#0d2014] text-xs font-semibold border border-white shadow-xs transition-all flex items-center gap-1 cursor-pointer">
                            <i data-lucide="rotate-ccw" class="w-3 h-3 text-[#1e7039]"></i>
                            <span class="hidden md:inline">Reset</span>
                        </button>

                        <!-- Focus Latest -->
                        <button type="button"
                                @click="recenterLatest()"
                                title="Fokus Sampel Teranyar"
                                class="px-2 py-1 rounded-lg bg-white/80 hover:bg-white active:scale-95 text-[#0d2014] text-xs font-semibold border border-white shadow-xs transition-all flex items-center gap-1 cursor-pointer">
                            <i data-lucide="crosshair" class="w-3 h-3 text-[#1e7039]"></i>
                            <span class="hidden md:inline">Fokus</span>
                        </button>

                        <!-- Full Screen Toggle Button (Replacing Semua) -->
                        <button type="button"
                                @click="toggleFullscreen()"
                                :title="isFullscreen ? 'Keluar Layar Penuh (Esc)' : 'Tampilan Peta Layar Penuh (Full Screen)'"
                                :class="isFullscreen ? 'glass-button-active font-bold shadow-xs' : 'bg-white/80 hover:bg-white text-[#3b5344] hover:text-[#0d2014]'"
                                class="px-2.5 py-1 rounded-lg active:scale-95 text-xs font-semibold border border-white shadow-xs transition-all flex items-center gap-1.5 cursor-pointer">
                            <i :data-lucide="isFullscreen ? 'minimize-2' : 'maximize-2'" class="w-3.5 h-3.5 text-[#1e7039]" :class="isFullscreen ? 'text-white' : ''"></i>
                            <span class="hidden md:inline" x-text="isFullscreen ? 'Keluar' : 'Full Screen'">Full Screen</span>
                        </button>

                    </div>

                </div>

                <!-- Radius Configuration Drawer (Expands smoothly above map when Mode === 'radius') -->
                <div x-show="activeMode === 'radius'"
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="opacity-0 -translate-y-1"
                     x-transition:enter-end="opacity-100 translate-y-0"
                     x-transition:leave="transition ease-in duration-100"
                     x-transition:leave-start="opacity-100 translate-y-0"
                     x-transition:leave-end="opacity-0 -translate-y-1"
                     class="bg-white/70 border border-white/90 p-1.5 rounded-xl flex items-center justify-between gap-2 text-xs backdrop-blur-md shadow-xs shrink-0">
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-[#14281d]">Radius:</span>
                        <div class="flex items-center gap-1">
                            <template x-for="r in [1, 3, 5, 10, 25]" :key="r">
                                <button type="button"
                                        @click="setRadius(r)"
                                        :class="activeRadius === r ? 'glass-button-active font-bold' : 'bg-white/80 text-[#3b5344] hover:bg-white border border-white'"
                                        class="px-2 py-0.5 rounded-lg text-xs transition-all cursor-pointer"
                                        x-text="`${r}m`">
                                </button>
                            </template>
                            <input type="number"
                                   x-model="customRadiusInput"
                                   @change="applyCustomRadius()"
                                   min="1"
                                   max="500"
                                   placeholder="Custom"
                                   class="w-14 px-1.5 py-0.5 text-xs rounded-lg border border-white bg-white font-mono text-center focus:outline-none focus:ring-1 focus:ring-emerald-600 shadow-xs">
                            <span class="text-[#4a6355]">m</span>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="text-[#4a6355]">Target:</span>
                        <div class="flex items-center gap-0.5 bg-white/70 p-0.5 rounded-lg border border-white">
                            <button type="button"
                                    @click="setRadiusTarget('selected')"
                                    :class="radiusTarget === 'selected' ? 'glass-button-active font-bold shadow-xs' : 'text-[#3b5344]'"
                                    class="px-2 py-0.5 rounded-md text-[10px] transition-all cursor-pointer">
                                Titik Terpilih
                            </button>
                            <button type="button"
                                    @click="setRadiusTarget('all')"
                                    :class="radiusTarget === 'all' ? 'glass-button-active font-bold shadow-xs' : 'text-[#3b5344]'"
                                    class="px-2 py-0.5 rounded-md text-[10px] transition-all cursor-pointer">
                                Semua Titik
                            </button>
                        </div>
                    </div>
                </div>

                <!-- MAP CANVAS SURFACE (100% UNOBSTRUCTED VIEW) -->
                <div class="relative w-full flex-1 min-h-[300px] rounded-[18px] overflow-hidden border border-white/80 shadow-inner">
                    
                    <!-- Leaflet DOM Element -->
                    <div id="monitoring-leaflet-map" class="w-full h-full z-0"></div>

                    <!-- Zoom Controls: Compact top-right -->
                    <div class="absolute top-2.5 right-2.5 z-[400] flex flex-col gap-0.5 bg-white/80 backdrop-blur-md p-0.5 rounded-xl border border-white/90 shadow-md">
                        <button type="button"
                                @click="zoomIn()"
                                title="Perbesar Peta"
                                class="w-7 h-7 rounded-lg text-[#14281d] hover:bg-white active:scale-95 flex items-center justify-center transition-all cursor-pointer font-bold">
                            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                        </button>
                        <div class="h-px bg-white/90 mx-1"></div>
                        <button type="button"
                                @click="zoomOut()"
                                title="Perkecil Peta"
                                class="w-7 h-7 rounded-lg text-[#14281d] hover:bg-white active:scale-95 flex items-center justify-center transition-all cursor-pointer font-bold">
                            <i data-lucide="minus" class="w-3.5 h-3.5"></i>
                        </button>
                    </div>

                    <!-- Collapsible Distribution Legend: Bottom-Left -->
                    <div x-show="activeMode === 'distribution'"
                         x-transition:enter="transition ease-out duration-150"
                         x-transition:enter-start="opacity-0 translate-y-1"
                         x-transition:enter-end="opacity-100 translate-y-0"
                         class="absolute bottom-2.5 left-2.5 z-[400] flex flex-col items-start gap-1 pointer-events-auto">
                        
                        <!-- Expanded Legend -->
                        <div x-show="legendOpen"
                             x-transition:enter="transition ease-out duration-150"
                             x-transition:enter-start="opacity-0 scale-95"
                             x-transition:enter-end="opacity-100 scale-100"
                             x-transition:leave="transition ease-in duration-100"
                             x-transition:leave-start="opacity-100 scale-100"
                             x-transition:leave-end="opacity-0 scale-95"
                             @click.outside="legendOpen = false"
                             class="glass-panel p-2.5 rounded-xl flex flex-col gap-2 text-xs shadow-xl max-w-[220px]">
                            <div class="flex items-center justify-between border-b border-white/80 pb-1">
                                <span class="font-bold text-[#14281d] text-[11px] flex items-center gap-1">
                                    <i data-lucide="activity" class="w-3 h-3 text-[#1e7039]"></i>
                                    <span>Legenda Kepadatan</span>
                                </span>
                                <button type="button"
                                        @click="legendOpen = false"
                                        class="w-4 h-4 rounded text-[#647d6e] hover:text-[#14281d] flex items-center justify-center cursor-pointer">
                                    <i data-lucide="x" class="w-3 h-3"></i>
                                </button>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <span class="text-[9px] text-[#4a6355]">Rendah</span>
                                <div class="h-2 flex-1 rounded-full bg-gradient-to-r from-[#dcfce7] via-[#1e7039] to-[#0f3d1e]"></div>
                                <span class="text-[9px] text-[#4a6355]">Tinggi</span>
                            </div>
                        </div>

                        <!-- Minimal Collapsed Button -->
                        <button type="button"
                                @click="legendOpen = !legendOpen"
                                class="glass-panel px-2.5 py-1 rounded-lg text-xs font-bold text-[#14281d] hover:bg-white active:scale-95 transition-all flex items-center gap-1 shadow-md cursor-pointer">
                            <i data-lucide="activity" class="w-3 h-3 text-[#1e7039]"></i>
                            <span class="text-[10px]">Legenda</span>
                            <i data-lucide="chevron-up" class="w-2.5 h-2.5 text-[#647d6e] transition-transform duration-200" :class="legendOpen ? 'rotate-180' : ''"></i>
                        </button>
                    </div>

                </div>

            </div>

        </div>

        <!-- ========================================================================= -->
        <!-- BOTTOM ROW: 5 CARDS IN HORIZONTAL ROW (BALANCED HEIGHT & VISUAL ACCENTS)  -->
        <!-- ========================================================================= -->
        <div class="shrink-0 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5 sm:gap-3 lg:h-[125px]">
            
            <!-- 4. EC Tanah (Column 1: Directly under Left Column) -->
            <div class="glass-card p-3 sm:p-3.5 flex flex-col justify-between group h-full"
                 :class="updatedMetrics.flash ? 'metric-updated' : ''">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <div class="w-7 h-7 rounded-full bg-[#1e7039]/20 border border-[#1e7039]/30 flex items-center justify-center text-[#134424] shrink-0">
                            <i data-lucide="zap" class="w-3.5 h-3.5"></i>
                        </div>
                        <span class="text-xs font-bold text-[#0d2014]">EC Tanah</span>
                    </div>
                    <div class="w-6 h-6 rounded-full bg-white/40 hover:bg-white/70 border border-white/60 flex items-center justify-center text-[#1e4028]/60 group-hover:text-[#134424] transition-colors">
                        <i data-lucide="arrow-up-right" class="w-3 h-3"></i>
                    </div>
                </div>
                <div class="my-auto py-0.5">
                    <div class="text-2xl sm:text-3xl font-black text-[#14281d] font-mono-numbers tracking-tight flex items-baseline gap-1">
                        <span x-text="formatInteger(latest ? latest.soil_ec : null)">
                            {{ $latest && $latest->soil_ec !== null ? (int)$latest->soil_ec : '—' }}
                        </span>
                        <span class="text-xs font-semibold text-[#4a6355]">µS/cm</span>
                    </div>
                </div>
                <!-- Visual Accent: 8-dot conductivity capsule bar -->
                <div class="pt-1 border-t border-stone-200/40">
                    <div class="flex items-center gap-1">
                        <span class="w-3 h-1.5 rounded-full bg-[#1e7039]"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#1e7039]/80"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#dcfce7]"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#dcfce7]"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#dcfce7]"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#dcfce7]"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#dcfce7]"></span>
                        <span class="w-3 h-1.5 rounded-full bg-[#dcfce7]"></span>
                    </div>
                </div>
            </div>

            <!-- 5. Hara Makro NPK (Column 2: Under Map) -->
            <div class="glass-card p-3 sm:p-3.5 flex flex-col justify-between group h-full"
                 :class="updatedMetrics.flash ? 'metric-updated' : ''">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <div class="w-7 h-7 rounded-full bg-[#1e7039]/20 border border-[#1e7039]/30 flex items-center justify-center text-[#134424] shrink-0">
                            <i data-lucide="sprout" class="w-3.5 h-3.5"></i>
                        </div>
                        <span class="text-xs font-bold text-[#0d2014]">Hara Makro NPK</span>
                    </div>
                    <div class="w-6 h-6 rounded-full bg-white/40 hover:bg-white/70 border border-white/60 flex items-center justify-center text-[#1e4028]/60 group-hover:text-[#134424] transition-colors">
                        <i data-lucide="arrow-up-right" class="w-3 h-3"></i>
                    </div>
                </div>
                <div class="my-auto py-0.5">
                    <div class="grid grid-cols-3 gap-1.5 text-center">
                        <div class="bg-white/60 backdrop-blur-md py-1 px-1 rounded-xl border border-white/80 shadow-xs flex flex-col items-center">
                            <span class="text-[9px] font-bold text-[#4a6355]">Nitrogen</span>
                            <span class="text-base font-black text-[#0d2014] font-mono-numbers leading-tight" x-text="formatInteger(latest ? latest.nitrogen : null)">
                                {{ $latest && $latest->nitrogen !== null ? (int)$latest->nitrogen : '—' }}
                            </span>
                            <!-- Vertical micro-meter dot ladder -->
                            <div class="flex gap-0.5 mt-1">
                                <span class="w-1.5 h-1 rounded-full bg-[#dcfce7]"></span>
                                <span class="w-1.5 h-1 rounded-full bg-[#dcfce7]"></span>
                                <span class="w-1.5 h-1 rounded-full bg-[#dcfce7]"></span>
                            </div>
                        </div>
                        <div class="bg-white/60 backdrop-blur-md py-1 px-1 rounded-xl border border-white/80 shadow-xs flex flex-col items-center">
                            <span class="text-[9px] font-bold text-[#4a6355]">Fosfor</span>
                            <span class="text-base font-black text-[#0d2014] font-mono-numbers leading-tight" x-text="formatInteger(latest ? latest.phosphorus : null)">
                                {{ $latest && $latest->phosphorus !== null ? (int)$latest->phosphorus : '—' }}
                            </span>
                            <div class="flex gap-0.5 mt-1">
                                <span class="w-1.5 h-1 rounded-full bg-[#1e7039]"></span>
                                <span class="w-1.5 h-1 rounded-full bg-[#dcfce7]"></span>
                                <span class="w-1.5 h-1 rounded-full bg-[#dcfce7]"></span>
                            </div>
                        </div>
                        <div class="bg-white/60 backdrop-blur-md py-1 px-1 rounded-xl border border-white/80 shadow-xs flex flex-col items-center">
                            <span class="text-[9px] font-bold text-[#4a6355]">Kalium</span>
                            <span class="text-base font-black text-[#0d2014] font-mono-numbers leading-tight" x-text="formatInteger(latest ? latest.potassium : null)">
                                {{ $latest && $latest->potassium !== null ? (int)$latest->potassium : '—' }}
                            </span>
                            <div class="flex gap-0.5 mt-1">
                                <span class="w-1.5 h-1 rounded-full bg-[#1e7039]"></span>
                                <span class="w-1.5 h-1 rounded-full bg-[#1e7039]"></span>
                                <span class="w-1.5 h-1 rounded-full bg-[#1e7039]/80"></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 6. Suhu Udara (Column 3: Under Map) -->
            <div class="glass-card p-3 sm:p-3.5 flex flex-col justify-between group h-full"
                 :class="updatedMetrics.flash ? 'metric-updated' : ''">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <div class="w-7 h-7 rounded-full bg-[#1e7039]/20 border border-[#1e7039]/30 flex items-center justify-center text-[#134424] shrink-0">
                            <i data-lucide="sun" class="w-3.5 h-3.5"></i>
                        </div>
                        <span class="text-xs font-bold text-[#0d2014]">Suhu Udara</span>
                    </div>
                    <div class="w-6 h-6 rounded-full bg-white/40 hover:bg-white/70 border border-white/60 flex items-center justify-center text-[#1e4028]/60 group-hover:text-[#134424] transition-colors">
                        <i data-lucide="arrow-up-right" class="w-3 h-3"></i>
                    </div>
                </div>
                <div class="my-auto py-0.5">
                    <div class="text-2xl sm:text-3xl font-black text-[#14281d] font-mono-numbers tracking-tight flex items-baseline gap-1">
                        <span x-text="formatNumber(latest ? latest.air_temperature : null, 1)">
                            {{ $latest && $latest->air_temperature !== null ? number_format($latest->air_temperature, 1) : '—' }}
                        </span>
                        <span class="text-xs font-semibold text-[#4a6355]">°C</span>
                    </div>
                </div>
                <!-- Visual Accent: 8-dot temperature capsule bar -->
                <div class="pt-1 border-t border-stone-200/40">
                    <div class="flex items-center gap-1">
                        <span class="w-2.5 h-1.5 rounded-full bg-[#dcfce7]"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#dcfce7]"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#1e7039]/80"></span>
                        <span class="w-3 h-1.5 rounded-full bg-[#1e7039]"></span>
                        <span class="w-3 h-1.5 rounded-full bg-[#1e7039]"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#1e7039]/80"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#dcfce7]"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#dcfce7]"></span>
                    </div>
                </div>
            </div>

            <!-- 7. Kelembapan Udara (Column 4: Under Map) -->
            <div class="glass-card p-3 sm:p-3.5 flex flex-col justify-between group h-full"
                 :class="updatedMetrics.flash ? 'metric-updated' : ''">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <div class="w-7 h-7 rounded-full bg-[#1e7039]/20 border border-[#1e7039]/30 flex items-center justify-center text-[#134424] shrink-0">
                            <i data-lucide="wind" class="w-3.5 h-3.5"></i>
                        </div>
                        <span class="text-xs font-bold text-[#0d2014]">Kelembapan Udara</span>
                    </div>
                    <div class="w-6 h-6 rounded-full bg-white/40 hover:bg-white/70 border border-white/60 flex items-center justify-center text-[#1e4028]/60 group-hover:text-[#134424] transition-colors">
                        <i data-lucide="arrow-up-right" class="w-3 h-3"></i>
                    </div>
                </div>
                <div class="my-auto py-0.5">
                    <div class="text-2xl sm:text-3xl font-black text-[#14281d] font-mono-numbers tracking-tight flex items-baseline gap-1">
                        <span x-text="formatNumber(latest ? latest.air_humidity : null, 1)">
                            {{ $latest && $latest->air_humidity !== null ? number_format($latest->air_humidity, 1) : '—' }}
                        </span>
                        <span class="text-xs font-semibold text-[#4a6355]">%</span>
                    </div>
                </div>
                <!-- Visual Accent: 8-dot humidity capsule bar (7 filled for 81.1%) -->
                <div class="pt-1 border-t border-stone-200/40">
                    <div class="flex items-center gap-1">
                        <span class="w-2.5 h-1.5 rounded-full bg-[#1e7039]"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#1e7039]"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#1e7039]"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#1e7039]"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#1e7039]"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#1e7039]/80"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#1e7039]/80"></span>
                        <span class="w-2.5 h-1.5 rounded-full bg-[#dcfce7]"></span>
                    </div>
                </div>
            </div>

            <!-- 8. Ketinggian & GPS (Column 5: Under Map) -->
            <div class="glass-card p-3 sm:p-3.5 flex flex-col justify-between group h-full"
                 :class="updatedMetrics.flash ? 'metric-updated' : ''">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <div class="w-7 h-7 rounded-full bg-[#1e7039]/20 border border-[#1e7039]/30 flex items-center justify-center text-[#134424] shrink-0">
                            <i data-lucide="map-pin" class="w-3.5 h-3.5"></i>
                        </div>
                        <span class="text-xs font-bold text-[#0d2014]">Ketinggian & GPS</span>
                    </div>
                    <div class="w-6 h-6 rounded-full bg-white/40 hover:bg-white/70 border border-white/60 flex items-center justify-center text-[#1e4028]/60 group-hover:text-[#134424] transition-colors">
                        <i data-lucide="arrow-up-right" class="w-3 h-3"></i>
                    </div>
                </div>
                <div class="my-auto py-0.5">
                    <div class="text-2xl sm:text-3xl font-black text-[#0d2014] font-mono-numbers tracking-tight flex items-baseline gap-1">
                        <span x-text="formatNumber(latest ? latest.altitude : null, 1)">
                            {{ $latest && $latest->altitude !== null ? number_format($latest->altitude, 1) : '—' }}
                        </span>
                        <span class="text-xs font-semibold text-[#4a6355]">m dpl</span>
                    </div>
                </div>
                <!-- Visual Accent: Clean GPS coordinate pill with signal indicator -->
                <div class="pt-1 border-t border-stone-200/40">
                    <div class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-lg bg-white/60 backdrop-blur-md border border-white/80 text-[10px] font-mono text-[#0d2014] w-full justify-between shadow-xs">
                        <div class="flex items-center gap-1 truncate">
                            <i data-lucide="map-pin" class="w-2.5 h-2.5 text-[#1e7039] shrink-0"></i>
                            <span class="truncate" x-text="latest && latest.latitude !== null ? `${Number(latest.latitude).toFixed(6)}, ${Number(latest.longitude).toFixed(6)}` : '—'">
                                {{ $latest && $latest->latitude !== null ? number_format($latest->latitude, 6) . ', ' . number_format($latest->longitude, 6) : '—' }}
                            </span>
                        </div>
                        <!-- 3-bar GPS Satellite signal meter -->
                        <div class="flex items-end gap-0.5 shrink-0" title="Sinyal Satelit GPS Baik">
                            <span class="w-0.5 h-1.5 rounded-full bg-[#1e7039]"></span>
                            <span class="w-0.5 h-2 rounded-full bg-[#1e7039]"></span>
                            <span class="w-0.5 h-2.5 rounded-full bg-[#1e7039]"></span>
                        </div>
                    </div>
                </div>
            </div>

        </div>

    </div>

</div>

<!-- Initialize Leaflet Map Integration Script -->
<script>
document.addEventListener('DOMContentLoaded', () => {
    const mapOptions = {
        defaultCenter: [-5.3680, 105.2380],
        defaultZoom: 13,
        defaultMode: 'distribution',
        defaultBasemap: 'satellite',
    };

    const monitoringMap = window.createMonitoringMap('monitoring-leaflet-map', mapOptions);

    // Provide instance to Alpine root scope
    const alpineRoot = document.querySelector('[x-data]');
    if (alpineRoot && alpineRoot._x_dataStack) {
        alpineRoot._x_dataStack[0].mapInstance = monitoringMap;
    }

    // Force size invalidation so Leaflet canvas fits the flex container seamlessly
    setTimeout(() => {
        monitoringMap.getMap().invalidateSize();
    }, 200);

    window.addEventListener('resize', () => {
        monitoringMap.getMap().invalidateSize();
    });

    // Background polling update event
    window.addEventListener('sensor-latest-updated', (e) => {
        monitoringMap.loadPoints();
    });
});
</script>
@endsection
