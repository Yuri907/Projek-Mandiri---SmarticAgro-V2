<?php

namespace App\Infrastructure\Sensors;

use App\Domain\Sensors\Contracts\SensorReadRepository;
use App\Domain\Sensors\DTOs\MapPoint;
use App\Domain\Sensors\DTOs\SensorReading;
use App\Domain\Sensors\Support\DateRange;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PostgresSensorRepository implements SensorReadRepository
{
    protected Pps2SchemaMap $schemaMap;

    public function __construct(?Pps2SchemaMap $schemaMap = null)
    {
        $this->schemaMap = $schemaMap ?? new Pps2SchemaMap;
    }

    protected function getConnection(): ConnectionInterface
    {
        $connectionName = config('sensors.postgres.connection', 'sensor_pgsql');

        return DB::connection($connectionName);
    }

    protected function newBaseQuery(): Builder
    {
        $table = $this->schemaMap->getTable();

        return $this->getConnection()->table($table);
    }

    protected function mapRowToDTO(object|array $row): SensorReading
    {
        $arr = (array) $row;
        $pkCol = $this->schemaMap->getColumn('record_key') ?? 'id';

        return new SensorReading(
            record_key: (string) ($arr[$pkCol] ?? ''),
            device_id: (string) ($arr[$this->schemaMap->getColumn('device_id') ?? 'device_id'] ?? ''),
            sample_id: $arr[$this->schemaMap->getColumn('sample_id') ?? 'sample_id'] ?? 0,
            soil_temperature: isset($arr['soil_temperature']) ? (float) $arr['soil_temperature'] : null,
            soil_moisture: isset($arr['soil_moisture']) ? (float) $arr['soil_moisture'] : null,
            soil_ec: isset($arr['soil_ec']) ? (float) $arr['soil_ec'] : null,
            soil_ph: isset($arr['soil_ph']) ? (float) $arr['soil_ph'] : null,
            nitrogen: isset($arr['nitrogen']) ? (float) $arr['nitrogen'] : null,
            phosphorus: isset($arr['phosphorus']) ? (float) $arr['phosphorus'] : null,
            potassium: isset($arr['potassium']) ? (float) $arr['potassium'] : null,
            air_temperature: isset($arr['air_temperature']) ? (float) $arr['air_temperature'] : null,
            air_humidity: isset($arr['air_humidity']) ? (float) $arr['air_humidity'] : null,
            altitude: isset($arr['altitude']) ? (float) $arr['altitude'] : null,
            latitude: isset($arr['latitude']) ? (float) $arr['latitude'] : null,
            longitude: isset($arr['longitude']) ? (float) $arr['longitude'] : null,
            received_at: ! empty($arr['received_at']) ? (string) $arr['received_at'] : null,
        );
    }

    public function latest(): ?SensorReading
    {
        $cached = Cache::remember('sensor_latest_reading_v2', 3, function () {
            $pkCol = $this->schemaMap->getPrimaryKey();
            $receivedAtCol = $this->schemaMap->getColumn('received_at');

            $query = $this->newBaseQuery();

            if ($receivedAtCol) {
                $query->orderByRaw(sprintf('"%s" DESC NULLS LAST', $receivedAtCol));
            }
            $query->orderByRaw(sprintf('"%s" DESC', $pkCol));

            $row = $query->first();

            return $row ? $this->mapRowToDTO($row)->toArray() : null;
        });

        return $cached ? SensorReading::fromArray($cached) : null;
    }

    public function overview(): array
    {
        return Cache::remember('sensor_overview_data_v2', 3, function () {
            $latest = $this->latest();
            $totalRecords = $this->newBaseQuery()->count();

            // Distinct valid coordinates count
            $distinctPoints = DB::connection(config('sensors.postgres.connection', 'sensor_pgsql'))
                ->table(function ($sub) {
                    $sub->select('latitude', 'longitude')
                        ->from($this->schemaMap->getTable())
                        ->whereNotNull('latitude')
                        ->whereNotNull('longitude')
                        ->whereBetween('latitude', [-90, 90])
                        ->whereBetween('longitude', [-180, 180])
                        ->distinct();
                }, 'distinct_coords')
                ->count();

            return [
                'latest' => $latest?->toArray(),
                'latest_record_key' => $latest?->record_key,
                'total_records' => $totalRecords,
                'total_points' => $distinctPoints,
                'data_status' => $totalRecords > 0 ? 'available' : 'empty',
            ];
        });
    }

    public function mapPoints(?array $bbox = null, int $limit = 500, ?string $cursor = null): array
    {
        $cacheKey = 'sensor_map_points_v2_'.md5(json_encode($bbox).'_'.$limit.'_'.$cursor);

        $cachedResult = Cache::remember($cacheKey, 5, function () use ($bbox, $limit) {
            $latestGlobal = $this->latest();
            $pkCol = $this->schemaMap->getPrimaryKey();
            $receivedAtCol = $this->schemaMap->getColumn('received_at');

            // High-performance single-pass PostgreSQL query
            // Uses DISTINCT ON and window function to prevent N+1 serial network round trips.
            $query = $this->newBaseQuery()
                ->selectRaw('DISTINCT ON ("latitude", "longitude") *, COUNT(*) OVER (PARTITION BY "latitude", "longitude") AS samples_count')
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->whereBetween('latitude', [-90, 90])
                ->whereBetween('longitude', [-180, 180]);

            if ($bbox !== null) {
                $query->where('longitude', '>=', $bbox['min_lon'])
                    ->where('longitude', '<=', $bbox['max_lon'])
                    ->where('latitude', '>=', $bbox['min_lat'])
                    ->where('latitude', '<=', $bbox['max_lat']);
            }

            $orderExpr = '"latitude", "longitude"';
            if ($receivedAtCol) {
                $orderExpr .= sprintf(', "%s" DESC NULLS LAST', $receivedAtCol);
            }
            $orderExpr .= sprintf(', "%s" DESC', $pkCol);

            $rows = $query->orderByRaw($orderExpr)->limit($limit)->get();

            $points = [];
            foreach ($rows as $row) {
                $lat = (float) $row->latitude;
                $lon = (float) $row->longitude;
                $pointKey = MapPoint::generatePointKey($lat, $lon);
                $repDTO = $this->mapRowToDTO($row);
                $isLatestGlobal = ($latestGlobal !== null && $repDTO->record_key === $latestGlobal->record_key);

                $points[] = [
                    'point_key' => $pointKey,
                    'latitude' => $lat,
                    'longitude' => $lon,
                    'record_key' => $repDTO->record_key,
                    'device_id' => $repDTO->device_id,
                    'sample_id' => $repDTO->sample_id,
                    'received_at' => $repDTO->received_at,
                    'samples_at_location' => (int) ($row->samples_count ?? 1),
                    'is_latest_global' => $isLatestGlobal,
                    'soil_temperature' => $repDTO->soil_temperature,
                    'air_temperature' => $repDTO->air_temperature,
                    'soil_moisture' => $repDTO->soil_moisture,
                    'soil_ph' => $repDTO->soil_ph,
                ];
            }

            return [
                'points' => $points,
                'has_more' => false,
                'next_cursor' => null,
                'count_returned' => count($points),
            ];
        });

        $points = array_map(fn ($p) => MapPoint::fromArray($p), $cachedResult['points']);

        return [
            'points' => $points,
            'has_more' => $cachedResult['has_more'],
            'next_cursor' => $cachedResult['next_cursor'],
            'count_returned' => $cachedResult['count_returned'],
        ];
    }

    public function findByRecordKey(string $recordKey): ?SensorReading
    {
        $pkCol = $this->schemaMap->getPrimaryKey();
        $row = $this->newBaseQuery()->where($pkCol, $recordKey)->first();

        return $row ? $this->mapRowToDTO($row) : null;
    }

    protected function applyFilters(Builder $query, string $range = 'all', ?string $search = null): void
    {
        $dateRange = DateRange::fromKey($range);
        $receivedAtCol = $this->schemaMap->getColumn('received_at');

        if ($dateRange->key !== DateRange::RANGE_ALL && $receivedAtCol) {
            if ($dateRange->startUtc) {
                $query->where($receivedAtCol, '>=', $dateRange->startUtc->toDateTimeString());
            }
            if ($dateRange->endUtc) {
                $query->where($receivedAtCol, '<=', $dateRange->endUtc->toDateTimeString());
            }
        }

        if ($search !== null && trim($search) !== '') {
            $term = '%'.trim(addcslashes($search, '%_')).'%';
            $deviceIdCol = $this->schemaMap->getColumn('device_id') ?? 'device_id';
            $sampleIdCol = $this->schemaMap->getColumn('sample_id') ?? 'sample_id';
            $pkCol = $this->schemaMap->getPrimaryKey();

            $query->where(function ($q) use ($deviceIdCol, $sampleIdCol, $pkCol, $term) {
                $q->where($deviceIdCol, 'ILIKE', $term)
                    ->orWhereRaw(sprintf('CAST("%s" AS TEXT) ILIKE ?', $sampleIdCol), [$term])
                    ->orWhereRaw(sprintf('CAST("%s" AS TEXT) ILIKE ?', $pkCol), [$term]);
            });
        }
    }

    public function paginate(int $page = 1, int $perPage = 25, ?string $query = null, string $range = 'all'): array
    {
        $page = max(1, $page);
        if (! in_array($perPage, [25, 50, 100], true)) {
            $perPage = 25;
        }

        $builder = $this->newBaseQuery();
        $this->applyFilters($builder, $range, $query);

        $total = $builder->count();
        $lastPage = max(1, (int) ceil($total / $perPage));

        $pkCol = $this->schemaMap->getPrimaryKey();
        $receivedAtCol = $this->schemaMap->getColumn('received_at');

        if ($receivedAtCol) {
            $builder->orderByRaw(sprintf('"%s" DESC NULLS LAST', $receivedAtCol));
        }
        $builder->orderByRaw(sprintf('"%s" DESC', $pkCol));

        $offset = ($page - 1) * $perPage;
        $rows = $builder->offset($offset)->limit($perPage)->get();

        $items = $rows->map(fn ($r) => $this->mapRowToDTO($r))->all();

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
                'source' => 'postgres',
                'range' => $range,
            ],
        ];
    }

    public function streamForExport(string $range = 'all', ?string $query = null): \Generator
    {
        $builder = $this->newBaseQuery();
        $this->applyFilters($builder, $range, $query);

        $pkCol = $this->schemaMap->getPrimaryKey();
        $receivedAtCol = $this->schemaMap->getColumn('received_at');

        if ($receivedAtCol) {
            $builder->orderByRaw(sprintf('"%s" DESC NULLS LAST', $receivedAtCol));
        }
        $builder->orderByRaw(sprintf('"%s" DESC', $pkCol));

        foreach ($builder->cursor() as $row) {
            yield $this->mapRowToDTO($row);
        }
    }

    public function countForExport(string $range = 'all', ?string $query = null): int
    {
        $builder = $this->newBaseQuery();
        $this->applyFilters($builder, $range, $query);

        return $builder->count();
    }
}
