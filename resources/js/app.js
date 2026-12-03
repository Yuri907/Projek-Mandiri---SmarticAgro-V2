import Alpine from 'alpinejs';
import L from 'leaflet';
import 'leaflet.markercluster';
import 'leaflet.heat';
import { createIcons, icons } from 'lucide';
import { createMonitoringMap } from './monitoring-map.js';
import { sensorPolling } from './sensor-polling.js';
import { rawDataExplorer } from './raw-data.js';

window.Alpine = Alpine;
window.L = L;
window.createIcons = createIcons;
window.lucideIcons = icons;
window.createMonitoringMap = createMonitoringMap;
window.sensorPolling = sensorPolling;
window.rawDataExplorer = rawDataExplorer;

Alpine.data('sensorPolling', sensorPolling);
Alpine.data('rawDataExplorer', rawDataExplorer);

Alpine.start();

document.addEventListener('DOMContentLoaded', () => {
    createIcons({ icons });
});
