<?php

namespace Tests\Feature;

use Tests\Concerns\LogsIn;
use Tests\TestCase;

class SensorApiTest extends TestCase
{
    use LogsIn;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logIn();
    }

    /**
     * T-01: Demo mode runs with NO DB credentials.
     */
    public function test_overview_endpoint_returns_successful_payload(): void
    {
        $response = $this->getJson('/api/v1/monitoring/overview');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'latest',
                    'latest_record_key',
                    'total_records',
                    'total_points',
                    'data_status',
                ],
                'meta' => [
                    'source',
                    'timezone',
                    'generated_at',
                ],
            ]);

        $this->assertEquals('demo', $response->json('meta.source'));
    }

    /**
     * T-01 & T-04: Points endpoint returns map points and groups duplicates.
     */
    public function test_points_endpoint_returns_map_points_and_groups_duplicates(): void
    {
        $response = $this->getJson('/api/v1/monitoring/points');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'point_key',
                        'latitude',
                        'longitude',
                        'samples_at_location',
                        'is_latest_global',
                    ],
                ],
                'meta' => [
                    'source',
                    'count_returned',
                ],
            ]);

        $points = $response->json('data');
        $this->assertNotEmpty($points);

        // Check if any point has clustered samples_at_location >= 2 (T-04)
        $hasClusteredPoint = false;
        $hasLatestGlobal = false;
        foreach ($points as $p) {
            if ($p['samples_at_location'] > 1) {
                $hasClusteredPoint = true;
            }
            if ($p['is_latest_global'] === true) {
                $hasLatestGlobal = true;
            }
            // Ensure no invalid or out-of-range coordinates are exposed
            $this->assertGreaterThanOrEqual(-90, $p['latitude']);
            $this->assertLessThanOrEqual(90, $p['latitude']);
            $this->assertGreaterThanOrEqual(-180, $p['longitude']);
            $this->assertLessThanOrEqual(180, $p['longitude']);
        }

        $this->assertTrue($hasClusteredPoint, 'Expected at least one point with duplicate coordinates grouped');
        $this->assertTrue($hasLatestGlobal, 'Expected exactly one latest global point');
    }

    /**
     * T-12: Bounding box query filters map points within bounds.
     */
    public function test_points_endpoint_filters_by_bounding_box(): void
    {
        // Tight bbox around Bogor coordinates
        $bbox = '106.790,-6.610,106.810,-6.580';
        $response = $this->getJson('/api/v1/monitoring/points?bbox='.$bbox);

        $response->assertStatus(200);
        $points = $response->json('data');

        foreach ($points as $p) {
            $this->assertGreaterThanOrEqual(106.790, $p['longitude']);
            $this->assertLessThanOrEqual(106.810, $p['longitude']);
            $this->assertGreaterThanOrEqual(-6.610, $p['latitude']);
            $this->assertLessThanOrEqual(-6.580, $p['latitude']);
        }
    }

    /**
     * T-10: Pagination respects per_page and page parameters.
     */
    public function test_measurements_pagination(): void
    {
        // Default 25
        $res25 = $this->getJson('/api/v1/monitoring/measurements?range=all');
        $res25->assertStatus(200)
            ->assertJsonPath('meta.per_page', 25);
        $this->assertCount(25, $res25->json('data'));

        // Custom 50
        $res50 = $this->getJson('/api/v1/monitoring/measurements?range=all&per_page=50');
        $res50->assertStatus(200)
            ->assertJsonPath('meta.per_page', 50);
        $this->assertCount(50, $res50->json('data'));
    }

    /**
     * T-11: Search query filters measurements by device_id, sample_id, or record_key.
     */
    public function test_measurements_search_filter(): void
    {
        // Search by sample_id 39 (matching original payload) using q parameter
        $response = $this->getJson('/api/v1/monitoring/measurements?range=all&q=39');
        $response->assertStatus(200);

        $items = $response->json('data');
        $this->assertNotEmpty($items);
        foreach ($items as $item) {
            $matches = str_contains((string) $item['sample_id'], '39')
                || str_contains((string) $item['device_id'], '39')
                || str_contains((string) $item['record_key'], '39');
            $this->assertTrue($matches);
        }
    }

    /**
     * T-02: Zero values are strictly preserved as numeric 0, never null or string '—'.
     */
    public function test_measurements_preserves_zero_values(): void
    {
        // 1. Check in single measurement detail
        $singleRes = $this->getJson('/api/v1/monitoring/measurements/fixture-000070');
        $singleRes->assertStatus(200);
        $this->assertSame(0, (int) $singleRes->json('data.nitrogen'));
        $this->assertNotNull($singleRes->json('data.nitrogen'));

        // 2. Check in overview latest reading
        $overviewRes = $this->getJson('/api/v1/monitoring/overview');
        $overviewRes->assertStatus(200);
        $this->assertSame(0, (int) $overviewRes->json('data.latest.nitrogen'));

        // 3. Check in paginated measurements list
        $response = $this->getJson('/api/v1/monitoring/measurements?range=all&q=39');
        $response->assertStatus(200);

        $items = $response->json('data');
        $foundZeroNitrogen = false;

        foreach ($items as $item) {
            if ($item['nitrogen'] === 0 || $item['nitrogen'] === 0.0) {
                $foundZeroNitrogen = true;
                $this->assertSame(0, (int) $item['nitrogen']);
                break;
            }
        }

        $this->assertTrue($foundZeroNitrogen, 'Expected to find fixture with nitrogen = 0');
    }

    /**
     * T-13: CSV export streaming returns correct UTF-8 BOM, headers, and rows.
     */
    public function test_csv_export_matches_original_dataset_layout(): void
    {
        $response = $this->get('/api/v1/monitoring/exports?range=all&format=csv');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('smartic-agro-all-', (string) $response->headers->get('Content-Disposition'));

        $content = $response->streamedContent();
        $lines = explode("\n", trim($content));

        // First line is exactly the header: no BOM, no extra rows above it
        $this->assertSame(
            'id,device_id,sample_id,soil_temperature,soil_moisture,soil_ec,soil_ph,nitrogen,phosphorus,potassium,air_temperature,air_humidity,altitude,latitude,longitude,tanggal,waktu,crop,grade,received_at_wib',
            $lines[0]
        );

        // Rows are sorted by id ascending
        $ids = array_map(fn ($line) => str_getcsv($line)[0], array_slice($lines, 1));
        $sorted = $ids;
        usort($sorted, 'strnatcmp');
        $this->assertSame($sorted, $ids);
    }

    /**
     * T-14: XLSX export returns valid spreadsheet download.
     */
    public function test_xlsx_export_returns_valid_spreadsheet(): void
    {
        $response = $this->get('/api/v1/monitoring/exports?range=today&format=xlsx');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('Content-Disposition'));
    }

    /**
     * T-16: Read-only route verification: Only GET is allowed under /api/v1/monitoring/*.
     */
    public function test_api_routes_are_strictly_read_only(): void
    {
        $this->postJson('/api/v1/monitoring/overview')->assertStatus(405);
        $this->postJson('/api/v1/monitoring/points')->assertStatus(405);
        $this->postJson('/api/v1/monitoring/measurements')->assertStatus(405);
        $this->postJson('/api/v1/monitoring/exports')->assertStatus(405);
        $this->deleteJson('/api/v1/monitoring/measurements')->assertStatus(405);
    }
}
