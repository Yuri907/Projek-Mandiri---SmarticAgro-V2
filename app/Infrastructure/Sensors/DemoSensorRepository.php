<?php

namespace App\Infrastructure\Sensors;

use App\Domain\Sensors\Contracts\SensorReadRepository;
use App\Domain\Sensors\DTOs\MapPoint;
use App\Domain\Sensors\DTOs\SensorReading;
use App\Domain\Sensors\Support\DateRange;

class DemoSensorRepository implements SensorReadRepository
{
    /**
     * @return array<int, SensorReading>
     */
    protected function getAllReadingsSorted(): array
    {
        $readings = DemoFixtureStore::getSensorReadings();

        // Sort: received_at DESC NULLS LAST, record_key DESC
        usort($readings, function (SensorReading $a, SensorReading $b) {
            if ($a->received_at === $b->received_at) {
                return strcmp($b->record_key, $a->record_key);
            }
            if ($a->received_at === null) {
                return 1; // nulls last
            }
            if ($b->received_at === null) {
                return -1;
            }

            return strcmp($b->received_at, $a->received_at);
        });

        return $readings;
    }

    public function latest(): ?SensorReading
    {
        $sorted = $this->getAllReadingsSorted();

        return $sorted[0] ?? null;
    }

    public function overview(): array
    {
        $latest = $this->latest();
        $all = $this->getAllReadingsSorted();
        $totalRecords = count($all);

        // Count distinct valid coordinate points
        $pointsMap = [];
        foreach ($all as $reading) {
            if ($reading->hasValidCoordinates()) {
                $pointKey = MapPoint::generatePointKey($reading->latitude, $reading->longitude);
                $pointsMap[$pointKey] = true;
            }
        }

        return [
            'latest' => $latest?->toArray(),
            'latest_record_key' => $latest?->record_key,
            'total_records' => $totalRecords,
            'total_points' => count($pointsMap),
            'data_status' => $totalRecords > 0 ? 'available' : 'empty',
        ];
    }

    public function mapPoints(?array $bbox = null, int $limit = 500, ?string $cursor = null): array
    {
        $all = $this->getAllReadingsSorted();
        $latestGlobal = $this->latest();

        /** @var array<string, array{reading: SensorReading, count: int}> $grouped */
        $grouped = [];

        foreach ($all as $reading) {
            if (! $reading->hasValidCoordinates()) {
                continue;
            }

            // Apply bounding box filter if provided: [min_lon, min_lat, max_lon, max_lat]
            if ($bbox !== null) {
                if ($reading->longitude < $bbox['min_lon'] || $reading->longitude > $bbox['max_lon']
                    || $reading->latitude < $bbox['min_lat'] || $reading->latitude > $bbox['max_lat']) {
                    continue;
                }
            }

            $pointKey = MapPoint::generatePointKey($reading->latitude, $reading->longitude);

            if (! isset($grouped[$pointKey])) {
                // First reading encountered is the latest at this location due to pre-sorting
                $grouped[$pointKey] = [
                    'reading' => $reading,
                    'count' => 1,
                ];
            } else {
                $grouped[$pointKey]['count']++;
            }
        }

        $points = [];
        foreach ($grouped as $pointKey => $item) {
            $reading = $item['reading'];
            $isLatestGlobal = ($latestGlobal !== null && $reading->record_key === $latestGlobal->record_key);

            $points[] = new MapPoint(
                point_key: $pointKey,
                latitude: $reading->latitude,
                longitude: $reading->longitude,
                record_key: $reading->record_key,
                device_id: $reading->device_id,
                sample_id: $reading->sample_id,
                received_at: $reading->received_at,
                samples_at_location: $item['count'],
                is_latest_global: $isLatestGlobal,
                soil_temperature: $reading->soil_temperature,
                air_temperature: $reading->air_temperature,
                soil_moisture: $reading->soil_moisture,
                soil_ph: $reading->soil_ph,
            );

            if (count($points) >= $limit) {
                break;
            }
        }

        return [
            'points' => $points,
            'has_more' => count($grouped) > count($points),
            'next_cursor' => null,
            'count_returned' => count($points),
        ];
    }

    public function findByRecordKey(string $recordKey): ?SensorReading
    {
        $all = $this->getAllReadingsSorted();
        foreach ($all as $reading) {
            if ($reading->record_key === $recordKey) {
                return $reading;
            }
        }

        return null;
    }

    /**
     * @return array<int, SensorReading>
     */
    protected function filterReadings(string $range = 'all', ?string $query = null): array
    {
        $all = $this->getAllReadingsSorted();
        $dateRange = DateRange::fromKey($range);
        $trimmedQuery = $query !== null ? trim($query) : '';

        return array_values(array_filter($all, function (SensorReading $r) use ($dateRange, $trimmedQuery) {
            // Date filter
            if (! $dateRange->matchesUtc($r->received_at)) {
                return false;
            }

            // Search filter: device_id, sample_id, record_key
            if ($trimmedQuery !== '') {
                $searchMatched = stripos($r->device_id, $trimmedQuery) !== false
                    || stripos((string) $r->sample_id, $trimmedQuery) !== false
                    || stripos($r->record_key, $trimmedQuery) !== false;

                if (! $searchMatched) {
                    return false;
                }
            }

            return true;
        }));
    }

    public function paginate(int $page = 1, int $perPage = 25, ?string $query = null, string $range = 'all'): array
    {
        $page = max(1, $page);
        if (! in_array($perPage, [25, 50, 100], true)) {
            $perPage = 25;
        }

        $filtered = $this->filterReadings($range, $query);
        $total = count($filtered);
        $lastPage = max(1, (int) ceil($total / $perPage));

        if ($page > $lastPage && $total > 0) {
            $page = $lastPage;
        }

        $offset = ($page - 1) * $perPage;
        $items = array_slice($filtered, $offset, $perPage);

        $from = $total > 0 ? $offset + 1 : null;
        $to = $total > 0 ? min($offset + count($items), $total) : null;

        return [
            'data' => $items,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'from' => $from,
                'to' => $to,
                'last_page' => $lastPage,
                'source' => 'demo',
                'range' => $range,
            ],
        ];
    }

    public function streamForExport(string $range = 'all', ?string $query = null): \Generator
    {
        $filtered = $this->filterReadings($range, $query);

        // Exports follow the original dataset layout: oldest record (smallest key) first.
        usort($filtered, fn (SensorReading $a, SensorReading $b) => strnatcmp($a->record_key, $b->record_key));

        foreach ($filtered as $reading) {
            yield $reading;
        }
    }

    public function countForExport(string $range = 'all', ?string $query = null): int
    {
        return count($this->filterReadings($range, $query));
    }
}
