<?php

namespace Tests\Feature;

use Tests\Concerns\LogsIn;
use Tests\TestCase;

class SensorPagesTest extends TestCase
{
    use LogsIn;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logIn();
    }

    /**
     * T-01: Dashboard page loads successfully in demo mode.
     */
    public function test_dashboard_page_loads_with_required_elements(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);

        // Branding and header
        $response->assertSee('Smartic Agro');
        $response->assertSee('Monitoring Geospasial');

        // Interactive Map container
        $response->assertSee('id="monitoring-leaflet-map"', false);

        // Bento grid metric labels
        $response->assertSee('Kelembapan Udara');
        $response->assertSee('Kelembapan Tanah');
        $response->assertSee('pH Tanah');
        $response->assertSee('EC Tanah');
        $response->assertSee('Nitrogen');
        $response->assertSee('Fosfor');
        $response->assertSee('Kalium');
        $response->assertSee('Ketinggian');
    }

    /**
     * T-01: Raw data page loads successfully with 15-column table and export modal.
     */
    public function test_raw_data_page_loads_with_table_and_export_modal(): void
    {
        $response = $this->get('/raw-data');

        $response->assertStatus(200);

        // Header and page description
        $response->assertSee('Riwayat Pembacaan Sensor');
        $response->assertSee('Ekspor Data');

        // Table headers (15 columns)
        $response->assertSee('Waktu Diterima (WIB)');
        $response->assertSee('Perangkat');
        $response->assertSee('ID Sampel');
        $response->assertSee('Suhu Tanah');
        $response->assertSee('Lembap Tanah');
        $response->assertSee('EC Tanah');
        $response->assertSee('pH Tanah');
        $response->assertSee('N');
        $response->assertSee('P');
        $response->assertSee('K');
        $response->assertSee('Suhu Udara');
        $response->assertSee('Lembap Udara');
        $response->assertSee('Ketinggian');
        $response->assertSee('Latitude');
        $response->assertSee('Longitude');

        // Range selector buttons
        $response->assertSee('Semua Data');
        $response->assertSee('Hari Ini');
        $response->assertSee('7 Hari Terakhir');

        // Export dialog elements
        $response->assertSee('Ekspor Data Sensor');
        $response->assertSee('CSV (Streaming)');
        $response->assertSee('Microsoft Excel');
    }
}
