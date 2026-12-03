<?php

namespace App\Domain\Sensors\Contracts;

use App\Domain\Sensors\DTOs\MapPoint;
use App\Domain\Sensors\DTOs\SensorReading;

interface SensorReadRepository
{
    /**
     * Get the single global latest recorded sample.
     */
    public function latest(): ?SensorReading;

    /**
     * Get lightweight overview data for polling (~10 seconds).
     *
     * @return array{
     *     latest: ?array,
     *     latest_record_key: ?string,
     *     total_records: int,
     *     total_points: int,
     *     data_status: string
     * }
     */
    public function overview(): array;

    /**
     * Get distinct geographic locations with their most recent measurement.
     *
     * @param  array{min_lon: float, min_lat: float, max_lon: float, max_lat: float}|null  $bbox
     * @return array{
     *     points: array<MapPoint>,
     *     has_more: bool,
     *     next_cursor: ?string,
     *     count_returned: int
     * }
     */
    public function mapPoints(?array $bbox = null, int $limit = 500, ?string $cursor = null): array;

    /**
     * Look up a single measurement by its unique record key.
     */
    public function findByRecordKey(string $recordKey): ?SensorReading;

    /**
     * Server-side paginated measurement list with search and date range filtering.
     *
     * @return array{
     *     data: array<SensorReading>,
     *     meta: array{
     *         page: int,
     *         per_page: int,
     *         total: int,
     *         from: ?int,
     *         to: ?int,
     *         last_page: int,
     *         source: string,
     *         range: string
     *     }
     * }
     */
    public function paginate(int $page = 1, int $perPage = 25, ?string $query = null, string $range = 'all'): array;

    /**
     * Stream readings matching the date range and optional query for memory-efficient exports.
     *
     * @return \Generator<int, SensorReading>
     */
    public function streamForExport(string $range = 'all', ?string $query = null): \Generator;

    /**
     * Total number of matching rows for an export query.
     */
    public function countForExport(string $range = 'all', ?string $query = null): int;
}
