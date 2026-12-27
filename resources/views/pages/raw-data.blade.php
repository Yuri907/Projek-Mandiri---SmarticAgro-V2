@extends('layouts.app')

@section('title', 'Raw Data Pengukuran')

@section('content')
<div x-data="rawDataExplorer({
        initialData: @js($paginated['data']),
        initialMeta: @js($paginated['meta']),
        initialPage: {{ $initialPage }},
        initialPerPage: {{ $initialPerPage }},
        initialSearch: @js($initialSearch),
        initialRange: @js($initialRange)
     })"
     class="space-y-4">

    <!-- Header & Controls Card (High-Contrast Frosted Glass Card) -->
    <div class="bg-white/95 backdrop-blur-2xl p-4 sm:p-5 rounded-[22px] border border-white/90 shadow-[0_10px_30px_rgba(10,35,18,0.08)] space-y-3.5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-xl bg-[#1e7039]/10 border border-[#1e7039]/20 flex items-center justify-center text-[#15552b] shrink-0">
                    <i data-lucide="database" class="w-4 h-4"></i>
                </div>
                <div>
                    <h1 class="text-lg sm:text-xl font-black text-[#0d2014] tracking-tight">
                        Riwayat Pembacaan Sensor
                    </h1>
                    <p class="text-xs text-[#3b5344] mt-0.5">
                        Daftar lengkap 15 parameter rekaman sensor geospasial dengan filter rentang waktu dan pencarian.
                    </p>
                </div>
            </div>

            <!-- Primary Export Button -->
            <button type="button"
                    @click="openExportModal()"
                    class="self-start sm:self-auto px-4 py-1.5 rounded-xl bg-gradient-to-r from-[#1b5e32] to-[#134424] hover:brightness-105 active:scale-95 text-white text-xs font-bold shadow-[0_3px_12px_rgba(21,85,43,0.30)] transition-all flex items-center gap-1.5 cursor-pointer">
                <i data-lucide="download" class="w-3.5 h-3.5 text-white"></i>
                <span>Ekspor Data</span>
            </button>
        </div>

        <!-- Filter Bar: Search, Date Range, Page Size -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-2.5 pt-3 border-t border-stone-200/70">
            <!-- Search Field -->
            <div class="relative flex-1 max-w-sm">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-[#52755e]">
                    <i data-lucide="search" class="w-3.5 h-3.5"></i>
                </div>
                <input type="text"
                       x-model="searchQuery"
                       @input="onSearchInput()"
                       placeholder="Cari ID Perangkat / ID Sampel..."
                       class="w-full pl-8 pr-7 py-1.5 rounded-xl bg-stone-50 hover:bg-white focus:bg-white text-xs text-[#0d2014] font-medium border border-stone-200 focus:border-[#1b5e32] focus:outline-none focus:ring-1 focus:ring-[#1b5e32]/30 transition-all placeholder:text-[#647d6e] shadow-2xs">
                <button type="button"
                        x-show="searchQuery.length > 0"
                        @click="clearSearch()"
                        class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-[#647d6e] hover:text-[#0d2014] cursor-pointer"
                        title="Hapus pencarian">
                    <i data-lucide="x" class="w-3 h-3"></i>
                </button>
            </div>

            <div class="flex items-center gap-2 sm:gap-2.5 flex-wrap">
                <!-- Date Range Selector (Synced Segmented Pill) -->
                <div class="flex items-center bg-stone-100 p-0.5 rounded-xl border border-stone-200 shadow-2xs text-xs font-semibold">
                    <button type="button"
                            @click="changeRange('all')"
                            :class="range === 'all' ? 'glass-button-active font-bold shadow-xs' : 'text-[#3b5344] hover:text-[#0d2014]'"
                            class="px-3 py-1 rounded-lg transition-all cursor-pointer">
                        Semua Data
                    </button>
                    <button type="button"
                            @click="changeRange('today')"
                            :class="range === 'today' ? 'glass-button-active font-bold shadow-xs' : 'text-[#3b5344] hover:text-[#0d2014]'"
                            class="px-3 py-1 rounded-lg transition-all cursor-pointer">
                        Hari Ini
                    </button>
                    <button type="button"
                            @click="changeRange('last7')"
                            :class="range === 'last7' ? 'glass-button-active font-bold shadow-xs' : 'text-[#3b5344] hover:text-[#0d2014]'"
                            class="px-3 py-1 rounded-lg transition-all cursor-pointer">
                        7 Hari Terakhir
                    </button>
                </div>

                <!-- Per Page Selector -->
                <div class="flex items-center gap-1.5 bg-stone-100 px-2.5 py-1 rounded-xl border border-stone-200 text-xs text-[#3b5344] shadow-2xs">
                    <span class="text-[10px] text-[#52755e] font-semibold">Tampilkan:</span>
                    <select x-model="perPage"
                            @change="changePerPage($event.target.value)"
                            class="bg-transparent font-bold text-[#0d2014] focus:outline-none cursor-pointer">
                        <option value="25">25</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- Data Table Container (Solid White High-Contrast Card) -->
    <div class="bg-white rounded-[22px] overflow-hidden border border-stone-200 shadow-[0_16px_40px_rgba(10,35,18,0.10)]">

        <!-- Loading Overlay -->
        <div x-show="isLoading" class="p-4 text-center text-xs text-[#0d2014] font-bold flex items-center justify-center gap-2 bg-[#dcfce7] border-b border-stone-200">
            <span class="w-3.5 h-3.5 border-2 border-[#1b5e32] border-t-transparent rounded-full animate-spin"></span>
            <span>Memperbarui data tabel...</span>
        </div>

        <!-- Scrollable Table -->
        <div id="table-scroll-container" class="overflow-x-auto max-h-[640px] relative">
            <table class="w-full text-left text-xs border-collapse bg-white">
                <thead class="bg-[#edf6f0] text-[#0d2014] font-black text-[11px] uppercase tracking-wider sticky top-0 z-20 border-b-2 border-stone-200 shadow-xs">
                    <tr>
                        <th scope="col" class="py-3.5 px-3.5 sticky left-0 bg-[#e3efe6] z-30 min-w-[165px] border-r-2 border-stone-200 font-black text-[#0d2014] shadow-xs">Waktu Diterima (WIB)</th>
                        <th scope="col" class="py-3.5 px-3 min-w-[125px]">Perangkat</th>
                        <th scope="col" class="py-3.5 px-3 text-right min-w-[90px]">ID Sampel</th>
                        <th scope="col" class="py-3.5 px-3 min-w-[105px]">Crop</th>
                        <th scope="col" class="py-3.5 px-3 text-center min-w-[70px]">Grade</th>
                        <th scope="col" class="py-3.5 px-3 text-right min-w-[105px]">Suhu Tanah</th>
                        <th scope="col" class="py-3.5 px-3 text-right min-w-[105px]">Lembap Tanah</th>
                        <th scope="col" class="py-3.5 px-3 text-right min-w-[90px]">EC Tanah</th>
                        <th scope="col" class="py-3.5 px-3 text-right min-w-[90px]">pH Tanah</th>
                        <th scope="col" class="py-3.5 px-3 text-right min-w-[70px]">N</th>
                        <th scope="col" class="py-3.5 px-3 text-right min-w-[70px]">P</th>
                        <th scope="col" class="py-3.5 px-3 text-right min-w-[70px]">K</th>
                        <th scope="col" class="py-3.5 px-3 text-right min-w-[105px]">Suhu Udara</th>
                        <th scope="col" class="py-3.5 px-3 text-right min-w-[105px]">Lembap Udara</th>
                        <th scope="col" class="py-3.5 px-3 text-right min-w-[100px]">Ketinggian</th>
                        <th scope="col" class="py-3.5 px-3 text-right min-w-[110px]">Latitude</th>
                        <th scope="col" class="py-3.5 px-3.5 text-right min-w-[110px]">Longitude</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-100 text-[#0d2014] font-mono-numbers bg-white">
                    <template x-for="(row, idx) in items" :key="row.record_key">
                        <tr class="odd:bg-white even:bg-[#f9fbf9] hover:bg-[#eaf7ee] transition-colors group">
                            <!-- Sticky Waktu Diterima -->
                            <td class="py-3 px-3.5 font-bold text-xs sticky left-0 bg-white group-hover:bg-[#eaf7ee] z-10 border-r-2 border-stone-200 text-[#0d2014] shadow-xs"
                                x-text="formatTimeWib(row.received_at)">
                            </td>
                            <!-- Perangkat -->
                            <td class="py-3 px-3 font-sans text-xs">
                                <span class="bg-stone-100 px-2 py-0.5 rounded-md text-[#0d2014] border border-stone-200 text-[11px] font-bold" x-text="row.device_id"></span>
                            </td>
                            <!-- ID Sampel -->
                            <td class="py-3 px-3 text-right">
                                <span class="bg-[#dcfce7] text-[#134424] font-black px-2 py-0.5 rounded-md text-xs border border-[#16a34a]/30" x-text="`#${row.sample_id}`"></span>
                            </td>
                            <!-- Crop & Grade -->
                            <td class="py-3 px-3 font-sans text-xs font-bold text-[#0d2014]" x-text="row.crop || '—'"></td>
                            <td class="py-3 px-3 text-center font-black text-sm text-[#0d2014]" x-text="row.grade || '—'"></td>
                            <!-- Suhu Tanah -->
                            <td class="py-3 px-3 text-right">
                                <span class="text-sm font-black text-[#0d2014]" x-text="formatNumber(row.soil_temperature, 2)"></span>
                                <span class="text-[10px] font-bold text-[#1e7039] font-sans">°C</span>
                            </td>
                            <!-- Lembap Tanah -->
                            <td class="py-3 px-3 text-right">
                                <span class="text-sm font-black text-[#0d2014]" x-text="formatNumber(row.soil_moisture, 2)"></span>
                                <span class="text-[10px] font-bold text-[#1e7039] font-sans">%</span>
                            </td>
                            <!-- EC Tanah -->
                            <td class="py-3 px-3 text-right">
                                <span class="text-sm font-black text-[#0d2014]" x-text="formatNumber(row.soil_ec, 0)"></span>
                                <span class="text-[10px] font-bold text-[#1e7039] font-sans">µS</span>
                            </td>
                            <!-- pH Tanah -->
                            <td class="py-3 px-3 text-right font-black text-sm text-[#0d2014]" x-text="formatNumber(row.soil_ph, 2)"></td>
                            <!-- N (Preserve 0) -->
                            <td class="py-3 px-3 text-right font-black text-sm text-[#0d2014]" x-text="formatNumber(row.nitrogen, 0)"></td>
                            <!-- P (Preserve 0) -->
                            <td class="py-3 px-3 text-right font-black text-sm text-[#0d2014]" x-text="formatNumber(row.phosphorus, 0)"></td>
                            <!-- K (Preserve 0) -->
                            <td class="py-3 px-3 text-right font-black text-sm text-[#0d2014]" x-text="formatNumber(row.potassium, 0)"></td>
                            <!-- Suhu Udara -->
                            <td class="py-3 px-3 text-right">
                                <span class="text-sm font-black text-[#0d2014]" x-text="formatNumber(row.air_temperature, 2)"></span>
                                <span class="text-[10px] font-bold text-[#1e7039] font-sans">°C</span>
                            </td>
                            <!-- Lembap Udara -->
                            <td class="py-3 px-3 text-right">
                                <span class="text-sm font-black text-[#0d2014]" x-text="formatNumber(row.air_humidity, 2)"></span>
                                <span class="text-[10px] font-bold text-[#1e7039] font-sans">%</span>
                            </td>
                            <!-- Ketinggian -->
                            <td class="py-3 px-3 text-right">
                                <span class="text-sm font-black text-[#0d2014]" x-text="formatNumber(row.altitude, 1)"></span>
                                <span class="text-[10px] font-bold text-[#1e7039] font-sans">m</span>
                            </td>
                            <!-- Latitude -->
                            <td class="py-3 px-3 text-right text-xs font-bold text-[#1e4028]" x-text="formatNumber(row.latitude, 6)"></td>
                            <!-- Longitude -->
                            <td class="py-3 px-3.5 text-right text-xs font-bold text-[#1e4028]" x-text="formatNumber(row.longitude, 6)"></td>
                        </tr>
                    </template>

                    <!-- Empty State -->
                    <template x-if="items.length === 0">
                        <tr>
                            <td colspan="17" class="py-12 text-center text-sm text-[#52755e] bg-white">
                                <div class="max-w-xs mx-auto space-y-2">
                                    <div class="w-10 h-10 rounded-full bg-stone-100 mx-auto flex items-center justify-center text-[#1b5e32]">
                                        <i data-lucide="database-zap" class="w-5 h-5"></i>
                                    </div>
                                    <div class="font-bold text-[#0d2014]">Tidak ada data ditemukan</div>
                                    <div class="text-xs">Coba sesuaikan kata kunci pencarian atau ganti filter rentang tanggal.</div>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <!-- Pagination Controls Footer -->
        <div class="p-3.5 bg-[#f6faf7] border-t-2 border-stone-200 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-[#0d2014]">
            <div class="font-medium text-[#24432f]">
                Menampilkan <strong class="text-[#0d2014] font-black" x-text="meta.from || 0">1</strong> –
                <strong class="text-[#0d2014] font-black" x-text="meta.to || 0">25</strong> dari
                <strong class="text-[#0d2014] font-black" x-text="meta.total || 0">70</strong> total data
            </div>

            <!-- Page Navigation Buttons -->
            <div class="flex items-center gap-1.5" x-show="meta.last_page > 1">
                <button type="button"
                        @click="goToPage(page - 1)"
                        :disabled="page <= 1"
                        :class="page <= 1 ? 'opacity-40 cursor-not-allowed' : 'hover:bg-white cursor-pointer'"
                        class="px-3 py-1.5 rounded-lg border border-stone-300 bg-white text-[#0d2014] transition-all flex items-center gap-1 font-bold shadow-2xs text-xs">
                    <i data-lucide="chevron-left" class="w-3.5 h-3.5"></i>
                    <span class="hidden sm:inline">Sebelumnya</span>
                </button>

                <div class="flex items-center gap-1 font-bold">
                    <template x-for="p in meta.last_page" :key="p">
                        <button type="button"
                                x-show="p === 1 || p === meta.last_page || Math.abs(p - page) <= 1"
                                @click="goToPage(p)"
                                :class="p === page ? 'bg-[#1b5e32] text-white shadow-xs font-black' : 'bg-white hover:bg-stone-100 text-[#0d2014] border border-stone-300 shadow-2xs'"
                                class="w-7 h-7 rounded-lg text-xs transition-all flex items-center justify-center cursor-pointer"
                                x-text="p">
                        </button>
                    </template>
                </div>

                <button type="button"
                        @click="goToPage(page + 1)"
                        :disabled="page >= meta.last_page"
                        :class="page >= meta.last_page ? 'opacity-40 cursor-not-allowed' : 'hover:bg-white cursor-pointer'"
                        class="px-3 py-1.5 rounded-lg border border-stone-300 bg-white text-[#0d2014] transition-all flex items-center gap-1 font-bold shadow-2xs text-xs">
                    <span class="hidden sm:inline">Selanjutnya</span>
                    <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- Export Modal Dialog (Frosted Glass Modal) -->
    <div x-show="exportModalOpen"
         style="display: none;"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/25 backdrop-blur-md"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @keydown.escape.window="closeExportModal()">

        <div class="relative glass-panel rounded-[24px] max-w-lg w-full p-5 sm:p-6 shadow-2xl space-y-4 border border-white/90"
             @click.outside="closeExportModal()">

            <!-- Modal Header -->
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-[#1e7039]/10 border border-[#1e7039]/20 text-[#15552b] flex items-center justify-center shadow-xs">
                        <i data-lucide="file-spreadsheet" class="w-4 h-4 text-[#15552b]"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-black text-[#14281d]">Ekspor Data Sensor</h3>
                        <p class="text-xs text-[#4a6355]">Pilih rentang tanggal dan format unduhan yang diinginkan.</p>
                    </div>
                </div>

                <button type="button"
                        @click="closeExportModal()"
                        class="p-1.5 rounded-full hover:bg-white/80 text-[#647d6e] hover:text-[#14281d] transition-colors cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <!-- Error Banner in Modal if any -->
            <div x-show="exportError" class="p-3 rounded-xl bg-rose-50/90 border border-rose-200 text-rose-900 text-xs font-medium">
                <span x-text="exportError"></span>
            </div>

            <!-- Range Selection Options -->
            <div class="space-y-1.5">
                <label class="text-[11px] font-extrabold uppercase tracking-wider text-[#3b5344]">1. Rentang Waktu (Zona WIB)</label>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <!-- Option: Hari Ini -->
                    <label class="relative flex flex-col p-2.5 rounded-xl border cursor-pointer transition-all"
                           :class="exportRange === 'today' ? 'bg-white border-[#1e7039] ring-1 ring-[#1e7039]/30 shadow-xs' : 'bg-white/50 border-white/80 hover:bg-white/80'">
                        <input type="radio" name="export_range" value="today" x-model="exportRange" class="sr-only">
                        <span class="text-xs font-bold text-[#14281d]">Hari Ini</span>
                        <span class="text-[10px] text-[#647d6e] mt-0.5">Mulai 00:00 WIB</span>
                    </label>

                    <!-- Option: 7 Hari Terakhir -->
                    <label class="relative flex flex-col p-2.5 rounded-xl border cursor-pointer transition-all"
                           :class="exportRange === 'last7' ? 'bg-white border-[#1e7039] ring-1 ring-[#1e7039]/30 shadow-xs' : 'bg-white/50 border-white/80 hover:bg-white/80'">
                        <input type="radio" name="export_range" value="last7" x-model="exportRange" class="sr-only">
                        <span class="text-xs font-bold text-[#14281d]">7 Hari Terakhir</span>
                        <span class="text-[10px] text-[#647d6e] mt-0.5">7 hari ke belakang</span>
                    </label>

                    <!-- Option: Seluruh Data -->
                    <label class="relative flex flex-col p-2.5 rounded-xl border cursor-pointer transition-all"
                           :class="exportRange === 'all' ? 'bg-white border-[#1e7039] ring-1 ring-[#1e7039]/30 shadow-xs' : 'bg-white/50 border-white/80 hover:bg-white/80'">
                        <input type="radio" name="export_range" value="all" x-model="exportRange" class="sr-only">
                        <span class="text-xs font-bold text-[#14281d]">Semua Data</span>
                        <span class="text-[10px] text-[#647d6e] mt-0.5">Seluruh riwayat</span>
                    </label>
                </div>
            </div>

            <!-- Format Selection Options -->
            <div class="space-y-1.5">
                <label class="text-[11px] font-extrabold uppercase tracking-wider text-[#3b5344]">2. Format Berkas</label>
                <div class="grid grid-cols-2 gap-2.5">
                    <label class="relative flex items-center gap-2.5 p-3 rounded-xl border cursor-pointer transition-all"
                           :class="exportFormat === 'csv' ? 'bg-white border-[#1e7039] ring-1 ring-[#1e7039]/30 shadow-xs' : 'bg-white/50 border-white/80 hover:bg-white/80'">
                        <input type="radio" name="export_format" value="csv" x-model="exportFormat" class="sr-only">
                        <div class="w-7 h-7 rounded-lg bg-[#1e7039]/15 border border-[#1e7039]/30 flex items-center justify-center font-black text-xs text-[#0d2014] shrink-0">
                            CSV
                        </div>
                        <div>
                            <div class="text-xs font-bold text-[#14281d]">CSV (Streaming)</div>
                            <div class="text-[10px] text-[#647d6e]">Cepat & aman untuk data besar</div>
                        </div>
                    </label>

                    <label class="relative flex items-center gap-2.5 p-3 rounded-xl border cursor-pointer transition-all"
                           :class="exportFormat === 'xlsx' ? 'bg-white border-[#1e7039] ring-1 ring-[#1e7039]/30 shadow-xs' : 'bg-white/50 border-white/80 hover:bg-white/80'">
                        <input type="radio" name="export_format" value="xlsx" x-model="exportFormat" class="sr-only">
                        <div class="w-7 h-7 rounded-lg bg-[#1e7039]/15 border border-[#1e7039]/30 flex items-center justify-center font-black text-xs text-[#0d2014] shrink-0">
                            XLSX
                        </div>
                        <div>
                            <div class="text-xs font-bold text-[#14281d]">Microsoft Excel</div>
                            <div class="text-[10px] text-[#647d6e]">Format spreadsheet biner</div>
                        </div>
                    </label>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="pt-2.5 border-t border-stone-200/50 flex items-center justify-end gap-2.5">
                <button type="button"
                        @click="closeExportModal()"
                        :disabled="isExporting"
                        class="px-3.5 py-1.5 rounded-xl border border-stone-200/60 bg-white/70 hover:bg-white text-xs font-bold text-[#3b5344] transition-all cursor-pointer">
                    Batal
                </button>

                <button type="button"
                        @click="downloadExport()"
                        :disabled="isExporting"
                        class="px-4 py-1.5 rounded-xl bg-gradient-to-r from-[#1e7039] to-[#15552b] hover:brightness-105 active:scale-95 text-white text-xs font-bold shadow-[0_3px_12px_rgba(21,85,43,0.25)] transition-all flex items-center gap-1.5 cursor-pointer disabled:opacity-50">
                    <template x-if="isExporting">
                        <span class="w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                    </template>
                    <template x-if="!isExporting">
                        <i data-lucide="download" class="w-3.5 h-3.5 text-white"></i>
                    </template>
                    <span x-text="isExporting ? 'Menyiapkan Unduhan...' : 'Unduh Berkas'">Unduh Berkas</span>
                </button>
            </div>
        </div>
    </div>

</div>
@endsection
