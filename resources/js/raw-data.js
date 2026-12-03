export function rawDataExplorer(config = {}) {
    return {
        items: config.initialData || [],
        meta: config.initialMeta || {
            page: 1,
            per_page: 25,
            total: 0,
            from: null,
            to: null,
            last_page: 1,
            range: 'all',
        },

        page: config.initialMeta?.page || 1,
        perPage: config.initialMeta?.per_page || 25,
        searchQuery: config.initialSearch || '',
        range: config.initialRange || 'all',

        isLoading: false,
        errorMessage: null,
        searchTimeout: null,

        // Export modal state
        exportModalOpen: false,
        exportRange: 'all',
        exportFormat: 'csv',
        isExporting: false,
        exportError: null,

        init() {
            // Keep in sync
        },

        onSearchInput() {
            if (this.searchTimeout) {
                clearTimeout(this.searchTimeout);
            }
            this.searchTimeout = setTimeout(() => {
                this.page = 1;
                this.fetchData();
            }, 300);
        },

        clearSearch() {
            this.searchQuery = '';
            this.page = 1;
            this.fetchData();
        },

        changePerPage(newPerPage) {
            this.perPage = Number(newPerPage);
            this.page = 1;
            this.fetchData();
        },

        changeRange(newRange) {
            this.range = newRange;
            this.page = 1;
            this.fetchData();
        },

        goToPage(targetPage) {
            if (targetPage < 1 || targetPage > this.meta.last_page || targetPage === this.page) {
                return;
            }
            this.page = targetPage;
            this.fetchData();
        },

        async fetchData() {
            this.isLoading = true;
            this.errorMessage = null;

            try {
                const params = new URLSearchParams({
                    page: this.page,
                    per_page: this.perPage,
                    range: this.range,
                });

                if (this.searchQuery && this.searchQuery.trim() !== '') {
                    params.append('q', this.searchQuery.trim());
                }

                const response = await fetch(`/api/v1/monitoring/measurements?${params.toString()}`, {
                    headers: { 'Accept': 'application/json' }
                });

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const json = await response.json();
                this.items = json.data;
                this.meta = json.meta;
                this.page = json.meta.page;

                // Update browser URL query params without reloading
                const newUrl = new URL(window.location.href);
                newUrl.searchParams.set('page', this.page);
                newUrl.searchParams.set('per_page', this.perPage);
                newUrl.searchParams.set('range', this.range);
                if (this.searchQuery.trim()) {
                    newUrl.searchParams.set('q', this.searchQuery.trim());
                } else {
                    newUrl.searchParams.delete('q');
                }
                window.history.replaceState({}, '', newUrl.toString());

                // Scroll table to top smoothly
                const tableContainer = document.getElementById('table-scroll-container');
                if (tableContainer) {
                    tableContainer.scrollTop = 0;
                }
            } catch (err) {
                console.error('Fetch measurements error:', err);
                this.errorMessage = 'Gagal memuat data sensor. Silakan coba lagi.';
            } finally {
                this.isLoading = false;
                this.$nextTick(() => {
                    if (window.createIcons && window.lucideIcons) {
                        window.createIcons({ icons: window.lucideIcons });
                    }
                });
            }
        },

        openExportModal() {
            this.exportRange = this.range;
            this.exportFormat = 'csv';
            this.exportError = null;
            this.isExporting = false;
            this.exportModalOpen = true;

            this.$nextTick(() => {
                if (window.createIcons && window.lucideIcons) {
                    window.createIcons({ icons: window.lucideIcons });
                }
            });
        },

        closeExportModal() {
            if (this.isExporting) return;
            this.exportModalOpen = false;
            this.exportError = null;
        },

        async downloadExport() {
            this.isExporting = true;
            this.exportError = null;

            try {
                const params = new URLSearchParams({
                    range: this.exportRange,
                    format: this.exportFormat,
                });

                if (this.searchQuery && this.searchQuery.trim() !== '') {
                    params.append('q', this.searchQuery.trim());
                }

                const exportUrl = `/api/v1/monitoring/exports?${params.toString()}`;

                const response = await fetch(exportUrl);

                if (!response.ok) {
                    let errMsg = 'Gagal mengunduh file ekspor.';
                    try {
                        const json = await response.json();
                        if (json && json.message) errMsg = json.message;
                        if (json && json.error && json.error.message) errMsg = json.error.message;
                    } catch {}
                    throw new Error(errMsg);
                }

                // Trigger browser file save
                const blob = await response.blob();
                const disposition = response.headers.get('Content-Disposition') || '';
                let filename = `smartic-agro-${this.exportRange}.${this.exportFormat}`;
                const filenameMatch = disposition.match(/filename="?([^"]+)"?/);
                if (filenameMatch && filenameMatch[1]) {
                    filename = filenameMatch[1];
                }

                const downloadUrl = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = downloadUrl;
                a.download = filename;
                document.body.appendChild(a);
                a.click();
                a.remove();
                window.URL.revokeObjectURL(downloadUrl);

                // Auto-close modal after successful download
                setTimeout(() => {
                    this.exportModalOpen = false;
                    this.isExporting = false;
                }, 500);
            } catch (err) {
                console.error('Download export error:', err);
                this.exportError = err.message || 'Gagal mengekspor data.';
                this.isExporting = false;
            }
        },

        formatNumber(val, decimals = 2) {
            if (val === null || val === undefined) return '—';
            const num = Number(val);
            if (isNaN(num)) return '—';
            return num.toFixed(decimals);
        },

        formatTimeWib(isoString) {
            if (!isoString) return 'Tidak tersedia';
            try {
                const date = new Date(isoString);
                return new Intl.DateTimeFormat('id-ID', {
                    dateStyle: 'medium',
                    timeStyle: 'medium',
                    timeZone: 'Asia/Jakarta',
                }).format(date) + ' WIB';
            } catch {
                return isoString;
            }
        },
    };
}
