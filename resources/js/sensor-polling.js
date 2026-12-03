export function sensorPolling(config = {}) {
    return {
        pollSeconds: config.pollSeconds || 10,
        isDemo: config.isDemo ?? true,
        latest: config.initialOverview?.latest || null,
        latestRecordKey: config.initialOverview?.latest_record_key || null,
        totalRecords: config.initialOverview?.total_records || 0,
        totalPoints: config.initialOverview?.total_points || 0,
        dataStatus: config.initialOverview?.data_status || 'available',

        isOnline: true,
        isPolling: false,
        lastSyncTime: new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' }),
        errorMessage: null,
        updatedMetrics: {},

        timerId: null,
        abortController: null,

        init() {
            this.startPolling();

            // Handle tab visibility change
            document.addEventListener('visibilitychange', () => {
                if (document.hidden) {
                    this.stopPolling();
                } else {
                    this.poll(); // Poll immediately when returning to tab
                    this.startPolling();
                }
            });

            // Listen for map point events if needed
            window.addEventListener('online', () => { this.isOnline = true; this.poll(); });
            window.addEventListener('offline', () => { this.isOnline = false; });
        },

        startPolling() {
            this.stopPolling();
            this.timerId = setInterval(() => {
                this.poll();
            }, this.pollSeconds * 1000);
        },

        stopPolling() {
            if (this.timerId) {
                clearInterval(this.timerId);
                this.timerId = null;
            }
        },

        async poll() {
            if (this.isPolling) return;

            if (this.abortController) {
                this.abortController.abort();
            }
            this.abortController = new AbortController();

            this.isPolling = true;

            try {
                const response = await fetch('/api/v1/monitoring/overview', {
                    signal: this.abortController.signal,
                    headers: {
                        'Accept': 'application/json',
                    }
                });

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const json = await response.json();
                const overview = json.data;

                this.isOnline = true;
                this.errorMessage = null;
                this.lastSyncTime = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });

                this.totalRecords = overview.total_records;
                this.totalPoints = overview.total_points;
                this.dataStatus = overview.data_status;

                // Check if latest record changed
                if (overview.latest_record_key !== this.latestRecordKey) {
                    const oldLatest = this.latest;
                    this.latest = overview.latest;
                    this.latestRecordKey = overview.latest_record_key;

                    // Trigger pulse / flash animation on updated metrics
                    this.triggerMetricFlash();

                    // Dispatch event for map to refresh points seamlessly
                    window.dispatchEvent(new CustomEvent('sensor-latest-updated', {
                        detail: overview
                    }));
                }
            } catch (err) {
                if (err.name === 'AbortError') return;

                console.warn('Sensor polling warning:', err);
                this.isOnline = false;
                this.errorMessage = 'Koneksi terputus — menampilkan data terakhir';
            } finally {
                this.isPolling = false;
            }
        },

        triggerMetricFlash() {
            this.updatedMetrics = { flash: true };
            setTimeout(() => {
                this.updatedMetrics = {};
            }, 1500);
        },

        formatNumber(val, decimals = 2, unit = '') {
            if (val === null || val === undefined) return '—';
            // 0 is valid and must display as 0!
            const num = Number(val);
            if (isNaN(num)) return '—';
            return num.toFixed(decimals) + (unit ? unit : '');
        },

        formatInteger(val, unit = '') {
            if (val === null || val === undefined) return '—';
            const num = Number(val);
            if (isNaN(num)) return '—';
            return Math.round(num).toString() + (unit ? unit : '');
        },

        formatTimeWib(isoString) {
            if (!isoString) return 'Waktu tidak tersedia';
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
