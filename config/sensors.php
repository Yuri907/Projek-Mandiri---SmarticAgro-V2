<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Sensor Data Source
    |--------------------------------------------------------------------------
    |
    | Supported: "demo", "postgres"
    | In demo mode, deterministic local simulated fixtures are used.
    | In postgres mode, reads from the named sensor_pgsql connection.
    |
    */
    'source' => env('SENSOR_DATA_SOURCE', 'demo'),

    /*
    |--------------------------------------------------------------------------
    | Polling Interval
    |--------------------------------------------------------------------------
    |
    | Number of seconds between frontend overview poll requests.
    |
    */
    'poll_seconds' => (int) env('SENSOR_POLL_SECONDS', 10),

    /*
    |--------------------------------------------------------------------------
    | Map Cartography
    |--------------------------------------------------------------------------
    |
    | Leaflet tile server URL and attribution conforming to OSM policy.
    |
    */
    'map' => [
        'tile_url' => env('SENSOR_MAP_TILE_URL', 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => env('SENSOR_MAP_ATTRIBUTION', '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> kontributor'),
        'default_center' => [
            'lat' => (float) env('SENSOR_MAP_DEFAULT_LAT', -5.356424),
            'lon' => (float) env('SENSOR_MAP_DEFAULT_LON', 105.23003417),
        ],
        'default_zoom' => (int) env('SENSOR_MAP_DEFAULT_ZOOM', 13),
    ],

    /*
    |--------------------------------------------------------------------------
    | Export Guardrails
    |--------------------------------------------------------------------------
    |
    | Maximum rows allowed for in-memory / streaming XLSX export before
    | advising the user to use CSV format instead.
    |
    */
    'export' => [
        'max_xlsx_rows' => (int) env('SENSOR_MAX_XLSX_ROWS', 50000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Display Timezone
    |--------------------------------------------------------------------------
    |
    | Canonical timezone for user interface calculations and export boundaries.
    |
    */
    'timezone' => env('SENSOR_TIMEZONE', 'Asia/Jakarta'),

    /*
    |--------------------------------------------------------------------------
    | PostgreSQL Schema Mapping (For Phase 5 / 6)
    |--------------------------------------------------------------------------
    */
    'postgres' => [
        'connection' => 'sensor_pgsql',
        'schema' => env('SENSOR_PG_SCHEMA', 'public'),
        'table' => env('SENSOR_PG_TABLE', 'sensor_data'),
        'primary_key' => env('SENSOR_PG_PK', 'id'),
        'has_received_at' => env('SENSOR_PG_HAS_RECEIVED_AT', true),
    ],
];
