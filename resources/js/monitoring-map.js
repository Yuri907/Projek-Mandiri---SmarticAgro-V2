import L from 'leaflet';

/**
 * SMARTIC AGRO — Geospatial Monitoring Map
 * Distribution-first mapping engine centered on Bandar Lampung.
 * Clean, lightweight, uncrowded sample distribution plotting.
 */
export function createMonitoringMap(containerId, options = {}) {
    // Bandar Lampung City Framing Constants
    const BANDAR_LAMPUNG_CENTER = [-5.3680, 105.2380];
    const BANDAR_LAMPUNG_ZOOM = 13;

    const defaultCenter = options.defaultCenter || BANDAR_LAMPUNG_CENTER;
    const defaultZoom = options.defaultZoom || BANDAR_LAMPUNG_ZOOM;

    const map = L.map(containerId, {
        center: defaultCenter,
        zoom: defaultZoom,
        zoomControl: false,
        attributionControl: false,
        maxZoom: 22,
        minZoom: 5,
    });

    // Custom attribution control
    const attributionControl = L.control.attribution({
        position: 'bottomright',
        prefix: false,
    }).addTo(map);

    // 1. Basemap Tile Layers
    // maxNativeZoom: 19 prevents 404s/blank tiles, while maxZoom: 22 allows close field-level inspection
    // High-performance tile caching & throttling options (keepBuffer: 6, updateWhenIdle: true)
    const basemaps = {
        street: {
            layers: [
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 22,
                    maxNativeZoom: 19,
                    subdomains: 'abc',
                    updateWhenZooming: false,
                    updateWhenIdle: true,
                    keepBuffer: 6,
                })
            ],
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> kontributor',
        },
        satellite: {
            layers: [
                L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
                    maxZoom: 22,
                    maxNativeZoom: 19,
                    updateWhenZooming: false,
                    updateWhenIdle: true,
                    keepBuffer: 6,
                })
            ],
            attribution: 'Tiles &copy; Esri &mdash; Source: Esri, i-cubed, USDA, USGS, AEX, GeoEye, Getmapping, Aerogrid, IGN, IGP, UPR-EGP',
        },
        hybrid: {
            layers: [
                L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
                    maxZoom: 22,
                    maxNativeZoom: 19,
                    updateWhenZooming: false,
                    updateWhenIdle: true,
                    keepBuffer: 6,
                }),
                L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}', {
                    maxZoom: 22,
                    maxNativeZoom: 19,
                    updateWhenZooming: false,
                    updateWhenIdle: true,
                    keepBuffer: 6,
                })
            ],
            attribution: 'Tiles &copy; Esri &mdash; Boundaries & Places',
        },
    };

    let activeBasemap = options.defaultBasemap || 'street';
    basemaps[activeBasemap].layers.forEach(l => l.addTo(map));
    attributionControl.addAttribution(basemaps[activeBasemap].attribution);

    function setBasemap(type) {
        if (!basemaps[type] || activeBasemap === type) return;

        // Remove old basemap layers
        basemaps[activeBasemap].layers.forEach(l => map.removeLayer(l));
        attributionControl.removeAttribution(basemaps[activeBasemap].attribution);

        // Add new basemap layers (insert below data layers)
        basemaps[type].layers.forEach(l => {
            l.addTo(map);
            if (l.bringToBack) l.bringToBack();
        });
        attributionControl.addAttribution(basemaps[type].attribution);

        activeBasemap = type;
    }

    // 2. State & Layers
    // Modes: 'distribution' (Sebaran Sampel) | 'detail' (Titik Detail) | 'radius' (Radius Visualisasi)
    let currentMode = options.defaultMode || 'distribution';
    let currentRadius = 5; // meters
    let radiusTarget = 'selected'; // 'selected' | 'all'
    let selectedPoint = null;
    let latestGlobalPoint = null;
    let pointsData = [];
    let markersMap = new Map(); // point_key -> L.marker

    // Layer groups:
    // - distributionLayerGroup: for clean, uncrowded, zoom-adaptive distribution dots
    // - clusterGroup: for interactive clustered markers in 'detail' mode
    // - radiusLayerGroup: for meter-based circle overlays in 'radius' mode
    // - heatLayer: for subtle ambient density glow in 'distribution' mode
    const distributionLayerGroup = L.layerGroup().addTo(map);
    const radiusLayerGroup = L.layerGroup().addTo(map);
    let clusterGroup = null;
    let heatLayer = null;

    // Custom Icon Function for MarkerCluster (used in 'detail' mode)
    function customClusterIconCreate(cluster) {
        const count = cluster.getChildCount();
        const children = cluster.getAllChildMarkers();
        const hasLatest = children.some(m => m.options && m.options.isLatestGlobal);

        let sizeCategory = 'small';
        let size = 36;
        if (count >= 150) {
            sizeCategory = 'xlarge';
            size = 56;
        } else if (count >= 50) {
            sizeCategory = 'large';
            size = 48;
        } else if (count >= 10) {
            sizeCategory = 'medium';
            size = 42;
        }

        const latestClass = hasLatest ? ' smartic-cluster-has-latest' : '';

        return L.divIcon({
            html: `
                <div class="smartic-cluster smartic-cluster-${sizeCategory}${latestClass}" style="width: ${size}px; height: ${size}px;">
                    <div class="smartic-cluster-halo"></div>
                    <div class="smartic-cluster-core">
                        <span class="smartic-cluster-count">${count}</span>
                        ${hasLatest ? '<span class="smartic-cluster-tag">TERBARU</span>' : ''}
                    </div>
                </div>
            `,
            className: 'smartic-cluster-wrapper',
            iconSize: [size, size],
            iconAnchor: [size / 2, size / 2],
        });
    }

    if (typeof L.markerClusterGroup === 'function') {
        clusterGroup = L.markerClusterGroup({
            spiderfyOnMaxZoom: true,
            showCoverageOnHover: false,
            zoomToBoundsOnClick: true,
            disableClusteringAtZoom: 17,
            maxClusterRadius: function(zoom) {
                if (zoom <= 12) return 50;
                if (zoom <= 14) return 36;
                if (zoom <= 16) return 22;
                return 15;
            },
            iconCreateFunction: customClusterIconCreate,
            spiderLegPolylineOptions: { weight: 1.5, color: '#16a34a', opacity: 0.75 },
        });
    } else {
        clusterGroup = L.layerGroup();
    }

    // 3. Zoom-Adaptive Point Sizing via CSS Container Classes (0ms DOM overhead)
    function updateZoomClass() {
        const zoom = map.getZoom();
        const container = map.getContainer();
        if (!container) return;
        container.classList.remove('map-zoom-city', 'map-zoom-mid', 'map-zoom-close');
        if (zoom <= 13) {
            container.classList.add('map-zoom-city');
        } else if (zoom <= 16) {
            container.classList.add('map-zoom-mid');
        } else {
            container.classList.add('map-zoom-close');
        }
    }
    updateZoomClass();
    map.on('zoomend', updateZoomClass);

    function createDistributionIcon(point, isSelected) {
        const isLatest = point.is_latest_global;

        let dotClass = 'dist-dot';
        if (isSelected) {
            dotClass += ' dist-dot-selected';
        } else if (isLatest) {
            dotClass += ' dist-dot-latest';
        }

        // 20px touch hit-area for comfortable interaction, while inner dot size is controlled by CSS variables
        return L.divIcon({
            className: dotClass,
            html: '<div class="dist-dot-inner"></div>',
            iconSize: [20, 20],
            iconAnchor: [10, 10],
            popupAnchor: [0, -10],
        });
    }

    function formatTimeWib(isoString) {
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
    }

    function formatNum(val, dec = 2) {
        if (val === null || val === undefined) return '—';
        const num = Number(val);
        if (isNaN(num)) return '—';
        return num.toFixed(dec);
    }

    function createPopupContent(point) {
        const timeFormatted = formatTimeWib(point.received_at);
        const countNotice = point.samples_at_location > 1
            ? `<span class="text-[9px] font-bold px-1.5 py-0.5 rounded-md bg-stone-100/90 text-stone-600 border border-stone-200/50">${point.samples_at_location} sampel</span>`
            : '';

        const latestBadge = point.is_latest_global
            ? `<span class="text-[9px] font-bold px-1.5 py-0.5 rounded-full bg-[#1e7039]/12 text-[#15552b] border border-[#1e7039]/25">Teranyar</span>`
            : '';

        return `
            <div class="p-2.5 w-[215px] sm:w-[225px] text-[#0d2014] font-sans text-xs">
                <!-- Popup Header -->
                <div class="flex items-center justify-between gap-1.5 border-b border-stone-200/60 pb-1.5 mb-1.5">
                    <div class="flex items-baseline gap-1">
                        <span class="text-xs font-black text-[#0d2014] font-mono">#${point.sample_id}</span>
                        <span class="text-[10px] text-[#52755e] truncate max-w-[85px]">${point.device_id || 'smartic_agro_01'}</span>
                    </div>
                    ${latestBadge || countNotice}
                </div>

                <!-- Coordinates & Timestamp -->
                <div class="text-[9px] font-mono text-[#52755e] mb-2 flex items-center justify-between">
                    <span>${point.latitude.toFixed(4)}, ${point.longitude.toFixed(4)}</span>
                    <span>${timeFormatted}</span>
                </div>

                <!-- Compact 2x2 Telemetry Grid -->
                <div class="grid grid-cols-2 gap-1.5 mb-2">
                    <div class="bg-white/70 p-1.5 rounded-lg border border-stone-200/50 shadow-xs">
                        <span class="text-[9px] text-[#24432f] block font-medium">Suhu Tanah</span>
                        <div class="text-xs font-black text-[#0d2014] font-mono">${formatNum(point.soil_temperature, 1)}<span class="text-[9px] font-normal text-[#52755e]">°C</span></div>
                    </div>
                    <div class="bg-white/70 p-1.5 rounded-lg border border-stone-200/50 shadow-xs">
                        <span class="text-[9px] text-[#24432f] block font-medium">Lembap Tanah</span>
                        <div class="text-xs font-black text-[#0d2014] font-mono">${formatNum(point.soil_moisture, 1)}<span class="text-[9px] font-normal text-[#52755e]">%</span></div>
                    </div>
                    <div class="bg-white/70 p-1.5 rounded-lg border border-stone-200/50 shadow-xs">
                        <span class="text-[9px] text-[#24432f] block font-medium">pH Tanah</span>
                        <div class="text-xs font-black text-[#0d2014] font-mono">${formatNum(point.soil_ph, 2)}</div>
                    </div>
                    <div class="bg-white/70 p-1.5 rounded-lg border border-stone-200/50 shadow-xs">
                        <span class="text-[9px] text-[#24432f] block font-medium">EC Tanah</span>
                        <div class="text-xs font-black text-[#0d2014] font-mono">${formatNum(point.soil_ec, 0)}<span class="text-[9px] font-normal text-[#52755e]"> µS</span></div>
                    </div>
                </div>

                <!-- Footer with Radius and Action -->
                <div class="pt-1.5 border-t border-stone-200/60 flex items-center justify-between">
                    <span class="text-[9px] text-[#52755e]">Radius: ${currentRadius}m</span>
                    <button type="button" 
                            id="btn-popup-select-${point.sample_id}"
                            class="px-2.5 py-0.5 rounded-md bg-gradient-to-r from-[#1e7039] to-[#15552b] hover:brightness-105 text-white text-[10px] font-bold shadow-[0_2px_8px_rgba(21,85,43,0.30)] active:scale-95 transition-all cursor-pointer">
                        Pilih Titik Ini
                    </button>
                </div>
            </div>
        `;
    }

    // 4. Render Markers & Layers based on Mode
    function renderLayers() {
        // Clear all dynamic layers
        distributionLayerGroup.clearLayers();
        radiusLayerGroup.clearLayers();
        if (clusterGroup && map.hasLayer(clusterGroup)) {
            clusterGroup.clearLayers();
            map.removeLayer(clusterGroup);
        }
        if (heatLayer) {
            map.removeLayer(heatLayer);
            heatLayer = null;
        }

        if (pointsData.length === 0) return;

        const currentZoom = map.getZoom();

        // ------------------------------------------------------------------
        // MODE A: Sebaran Sampel (Default)
        // Clean distribution dots (6–8px) + subtle ambient density layer
        // ------------------------------------------------------------------
        if (currentMode === 'distribution') {
            // 1. Add subtle soft density heatmap layer underneath (optimized radius and blur)
            if (typeof L.heatLayer === 'function') {
                const heatPoints = pointsData.map(p => [
                    p.latitude,
                    p.longitude,
                    Math.min(1.0, 0.35 + (p.samples_at_location || 1) * 0.15)
                ]);

                heatLayer = L.heatLayer(heatPoints, {
                    radius: 22,
                    blur: 14,
                    maxZoom: 16,
                    max: 1.0,
                    minOpacity: 0.15,
                    gradient: {
                        0.2: '#dcfce7',
                        0.4: '#86efac',
                        0.6: '#4ade80',
                        0.8: '#16a34a',
                        1.0: '#166534',
                    }
                }).addTo(map);
            }

            // 2. Add individual small distribution dots directly to distributionLayerGroup
            markersMap.clear();
            pointsData.forEach(point => {
                const isSelected = selectedPoint && selectedPoint.point_key === point.point_key;
                const marker = L.marker([point.latitude, point.longitude], {
                    icon: createDistributionIcon(point, isSelected),
                    title: `Sampel #${point.sample_id} - ${point.device_id}`,
                    riseOnHover: true,
                    isLatestGlobal: point.is_latest_global,
                });

                marker.bindPopup(() => createPopupContent(point), {
                    maxWidth: 240,
                    minWidth: 210,
                    className: 'custom-leaflet-popup',
                });

                marker.on('click', () => {
                    selectPoint(point);
                });

                marker.on('popupopen', () => {
                    const selectBtn = document.getElementById(`btn-popup-select-${point.sample_id}`);
                    if (selectBtn) {
                        selectBtn.onclick = () => {
                            selectPoint(point);
                            marker.closePopup();
                        };
                    }
                });

                distributionLayerGroup.addLayer(marker);
                markersMap.set(point.point_key, marker);
            });
            return;
        }

        // ------------------------------------------------------------------
        // MODE B: Titik Detail
        // Interactive clustered markers with spiderfy for close inspection
        // ------------------------------------------------------------------
        if (currentMode === 'detail') {
            map.addLayer(clusterGroup);
            markersMap.clear();

            pointsData.forEach(point => {
                const isSelected = selectedPoint && selectedPoint.point_key === point.point_key;
                const marker = L.marker([point.latitude, point.longitude], {
                    icon: createDistributionIcon(point, isSelected),
                    title: `Sampel #${point.sample_id} - ${point.device_id}`,
                    riseOnHover: true,
                    isLatestGlobal: point.is_latest_global,
                });

                marker.bindPopup(() => createPopupContent(point), {
                    maxWidth: 240,
                    minWidth: 210,
                    className: 'custom-leaflet-popup',
                });

                marker.on('click', () => {
                    selectPoint(point);
                });

                marker.on('popupopen', () => {
                    const selectBtn = document.getElementById(`btn-popup-select-${point.sample_id}`);
                    if (selectBtn) {
                        selectBtn.onclick = () => {
                            selectPoint(point);
                            marker.closePopup();
                        };
                    }
                });

                clusterGroup.addLayer(marker);
                markersMap.set(point.point_key, marker);
            });
            return;
        }

        // ------------------------------------------------------------------
        // MODE C: Radius Visualisasi
        // Compact center dots (6px) + geographic distance circles in meters
        // ------------------------------------------------------------------
        if (currentMode === 'radius') {
            markersMap.clear();

            pointsData.forEach(point => {
                const isSelected = selectedPoint && selectedPoint.point_key === point.point_key;
                const marker = L.marker([point.latitude, point.longitude], {
                    icon: createDistributionIcon(point, isSelected),
                    title: `Sampel #${point.sample_id} - ${point.device_id}`,
                    riseOnHover: true,
                    isLatestGlobal: point.is_latest_global,
                });

                marker.bindPopup(() => createPopupContent(point), {
                    maxWidth: 240,
                    minWidth: 210,
                    className: 'custom-leaflet-popup',
                });

                marker.on('click', () => {
                    selectPoint(point);
                });

                distributionLayerGroup.addLayer(marker);
                markersMap.set(point.point_key, marker);
            });

            // Draw geographic circle overlays
            const pointsToDraw = (radiusTarget === 'all')
                ? pointsData
                : (selectedPoint ? [selectedPoint] : (latestGlobalPoint ? [latestGlobalPoint] : []));

            pointsToDraw.forEach(pt => {
                const circle = L.circle([pt.latitude, pt.longitude], {
                    radius: currentRadius, // in actual meters
                    color: '#15552b',
                    weight: 1.5,
                    fillColor: '#1e7039',
                    fillOpacity: 0.20,
                    interactive: false,
                });
                radiusLayerGroup.addLayer(circle);
            });
        }
    }

    function selectPoint(point) {
        if (selectedPoint && markersMap.has(selectedPoint.point_key)) {
            const prevMarker = markersMap.get(selectedPoint.point_key);
            const el = prevMarker?.getElement();
            if (el) el.classList.remove('dist-dot-selected');
        }

        selectedPoint = point;

        if (point && markersMap.has(point.point_key)) {
            const nextMarker = markersMap.get(point.point_key);
            const el = nextMarker?.getElement();
            if (el) el.classList.add('dist-dot-selected');
        }

        // Re-render radius if in radius mode
        if (currentMode === 'radius' && radiusTarget === 'selected') {
            radiusLayerGroup.clearLayers();
            if (point) {
                const circle = L.circle([point.latitude, point.longitude], {
                    radius: currentRadius,
                    color: '#1da82d',
                    weight: 2,
                    fillColor: '#2CC93C',
                    fillOpacity: 0.32,
                    interactive: false,
                });
                radiusLayerGroup.addLayer(circle);
            }
        }

        // Dispatch selection event
        window.dispatchEvent(new CustomEvent('sensor-point-selected', { detail: point }));
    }

    // 5. Load Points from API with Change Detection (Skip unnecessary DOM wiping)
    let lastLoadedCount = 0;
    let lastLoadedLatestKey = null;
    let isInitialLoad = true;

    async function loadPoints() {
        try {
            const response = await fetch('/api/v1/monitoring/points?limit=10000', {
                headers: { 'Accept': 'application/json' }
            });

            if (!response.ok) {
                throw new Error(`Gagal memuat titik peta: ${response.status}`);
            }

            const json = await response.json();
            const newPoints = json.data || [];
            const newLatest = newPoints.find(p => p.is_latest_global) || newPoints[0] || null;

            // Performance check: skip re-rendering if data is unchanged during background polling
            if (!isInitialLoad && newPoints.length === lastLoadedCount && newLatest?.record_key === lastLoadedLatestKey) {
                return;
            }

            pointsData = newPoints;
            latestGlobalPoint = newLatest;
            lastLoadedCount = newPoints.length;
            lastLoadedLatestKey = newLatest?.record_key;

            renderLayers();

            if (isInitialLoad) {
                resetBandarLampung();
                isInitialLoad = false;
            }

            // Notify UI of updated point counts
            window.dispatchEvent(new CustomEvent('sensor-points-loaded', {
                detail: {
                    count: pointsData.length,
                    totalSamples: json.meta?.count_returned || pointsData.length,
                }
            }));
        } catch (error) {
            console.error('Error loading map points:', error);
        }
    }

    function setMode(newMode) {
        if (!['distribution', 'detail', 'radius'].includes(newMode)) return;
        currentMode = newMode;
        renderLayers();
    }

    function setRadius(meters) {
        currentRadius = Math.max(1, Number(meters) || 5);
        if (currentMode === 'radius') {
            renderLayers();
        }
    }

    function setRadiusTarget(target) {
        if (!['selected', 'all'].includes(target)) return;
        radiusTarget = target;
        if (currentMode === 'radius') {
            renderLayers();
        }
    }

    function centerOnLatest() {
        if (!latestGlobalPoint) return;
        map.flyTo([latestGlobalPoint.latitude, latestGlobalPoint.longitude], Math.max(map.getZoom(), 19), {
            duration: 1.0
        });

        const marker = markersMap.get(latestGlobalPoint.point_key);
        if (marker) {
            setTimeout(() => {
                if (currentMode === 'detail' && clusterGroup && clusterGroup.zoomToShowLayer) {
                    clusterGroup.zoomToShowLayer(marker, () => marker.openPopup());
                } else {
                    marker.openPopup();
                }
            }, 600);
        }
    }

    function resetBandarLampung() {
        map.flyTo(BANDAR_LAMPUNG_CENTER, BANDAR_LAMPUNG_ZOOM, {
            duration: 1.2,
            easeLinearity: 0.25,
        });
    }

    function fitAllPoints() {
        if (pointsData.length === 0) return;
        // Filter out extreme geographical outliers (beyond Lampung province)
        const lampungPoints = pointsData.filter(p =>
            p.latitude >= -6.0 && p.latitude <= -5.0 && p.longitude >= 104.5 && p.longitude <= 106.0
        );
        const pts = lampungPoints.length > 0 ? lampungPoints : pointsData;
        const bounds = L.latLngBounds(pts.map(p => [p.latitude, p.longitude]));
        if (bounds.isValid()) {
            map.fitBounds(bounds.pad(0.2), { maxZoom: 16 });
        }
    }

    function zoomIn() {
        map.zoomIn();
    }

    function zoomOut() {
        map.zoomOut();
    }

    // Initial load
    loadPoints();

    // Auto-refresh map points seamlessly when live sensor polling detects new data
    window.addEventListener('sensor-latest-updated', () => {
        loadPoints();
    });

    // Invalidate map size on window resize
    window.addEventListener('resize', () => {
        map.invalidateSize();
    });

    const instance = {
        map,
        getMap: () => map,
        setBasemap,
        setMode,
        setRadius,
        setRadiusTarget,
        centerOnLatest,
        resetBandarLampung,
        fitAllPoints,
        zoomIn,
        zoomOut,
        loadPoints,
        selectPoint,
        getMode: () => currentMode,
        getBasemap: () => activeBasemap,
        getRadius: () => currentRadius,
    };

    window.SmarticMap = instance;

    return instance;
}
