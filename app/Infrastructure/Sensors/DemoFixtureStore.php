<?php

namespace App\Infrastructure\Sensors;

use App\Domain\Sensors\DTOs\SensorReading;
use Carbon\CarbonImmutable;

class DemoFixtureStore
{
    /**
     * @var array<int, array>|null
     */
    protected static ?array $fixtures = null;

    /**
     * Clear cached fixtures (useful for testing).
     */
    public static function reset(): void
    {
        self::$fixtures = null;
    }

    /**
     * Dynamically append a simulated record (for testing polling).
     */
    public static function appendRecord(array $data): void
    {
        if (self::$fixtures === null) {
            self::getRawFixtures();
        }
        self::$fixtures[] = $data;
    }

    /**
     * Generate or return deterministic 70 fixture records.
     *
     * @return array<int, array>
     */
    public static function getRawFixtures(): array
    {
        if (self::$fixtures !== null) {
            return self::$fixtures;
        }

        $now = CarbonImmutable::now('UTC');
        $baseLat = -5.35642400;
        $baseLon = 105.23003417;

        $records = [];

        // 1. Generate 70 deterministic records
        for ($i = 1; $i <= 70; $i++) {
            $key = sprintf('fixture-%06d', $i);
            $deviceId = ($i % 3 === 0) ? 'smartic_agro_02' : (($i % 7 === 0) ? 'smartic_field_beta' : 'smartic_agro_01');

            // Sample IDs: mostly incrementing, with record 45 having sample_id 39 (to duplicate record 70's sample_id)
            $sampleId = ($i === 70 || $i === 45) ? 39 : $i;

            // Timestamp distribution relative to $now:
            // 61..70: Today (0 to 10 hours ago)
            // 31..60: 1 to 6 days ago (last 7 days)
            // 1..30: 8 to 25 days ago (older)
            // Record 5 has NULL timestamp
            if ($i === 5) {
                $receivedAt = null;
            } elseif ($i >= 61) {
                $hoursAgo = (70 - $i) * 1.0 + 0.1;
                $receivedAt = $now->subMinutes((int) ($hoursAgo * 60))->toISOString();
            } elseif ($i >= 31) {
                $daysAgo = 1 + (int) ((60 - $i) / 5);
                $hours = ($i % 24);
                $receivedAt = $now->subDays($daysAgo)->subHours($hours)->toISOString();
            } else {
                $daysAgo = 8 + (30 - $i);
                $receivedAt = $now->subDays($daysAgo)->toISOString();
            }

            // Coordinates:
            // Records 70, 65, 50, 30 share EXACT base coordinates
            // Record 12 has INVALID coordinates (null)
            // Record 25 has INVALID out-of-range latitude (999.0)
            // Others have slight, realistic GPS cluster points around Lampung
            if ($i === 12) {
                $lat = null;
                $lon = null;
            } elseif ($i === 25) {
                $lat = 999.0;
                $lon = 105.2300;
            } elseif (in_array($i, [70, 65, 50, 30], true)) {
                $lat = $baseLat;
                $lon = $baseLon;
            } else {
                // Deterministic jitter around agricultural research field
                $jitterLat = (($i * 17) % 50 - 25) * 0.0012;
                $jitterLon = (($i * 31) % 50 - 25) * 0.0015;
                $lat = round($baseLat + $jitterLat, 8);
                $lon = round($baseLon + $jitterLon, 8);
            }

            // Readings
            if ($i === 70) {
                // Exactly matches ORIGINAL_SENSOR_PAYLOAD.json
                $soilTemp = 29.80;
                $soilMoisture = 23.40;
                $soilEc = 17.0;
                $soilPh = 4.70;
                $n = 0.0;
                $p = 1.0;
                $k = 3.0;
                $airTemp = 28.60;
                $airHumidity = 81.10;
                $altitude = 125.30;
            } elseif ($i === 20) {
                // Explicit zero test
                $soilTemp = 27.50;
                $soilMoisture = 20.00;
                $soilEc = 12.0;
                $soilPh = 6.20;
                $n = 0.0;
                $p = 0.0;
                $k = 0.0;
                $airTemp = 26.40;
                $airHumidity = 78.50;
                $altitude = 120.00;
            } else {
                $soilTemp = round(25.0 + (($i * 7) % 80) / 10.0, 2);
                $soilMoisture = round(18.0 + (($i * 13) % 150) / 10.0, 2);
                $soilEc = (float) (10 + (($i * 5) % 25));
                $soilPh = round(4.5 + (($i * 3) % 30) / 10.0, 2);
                $n = (float) (($i * 2) % 15);
                $p = (float) (($i * 3) % 12);
                $k = (float) (($i * 5) % 20);
                $airTemp = round(24.0 + (($i * 9) % 90) / 10.0, 2);
                $airHumidity = round(65.0 + (($i * 11) % 250) / 10.0, 2);
                $altitude = round(110.0 + (($i * 4) % 400) / 10.0, 2);
            }

            $records[] = [
                'record_key' => $key,
                'device_id' => $deviceId,
                'sample_id' => $sampleId,
                'soil_temperature' => $soilTemp,
                'soil_moisture' => $soilMoisture,
                'soil_ec' => $soilEc,
                'soil_ph' => $soilPh,
                'nitrogen' => $n,
                'phosphorus' => $p,
                'potassium' => $k,
                'air_temperature' => $airTemp,
                'air_humidity' => $airHumidity,
                'altitude' => $altitude,
                'latitude' => $lat,
                'longitude' => $lon,
                'received_at' => $receivedAt,
            ];
        }

        self::$fixtures = $records;

        return self::$fixtures;
    }

    /**
     * @return array<int, SensorReading>
     */
    public static function getSensorReadings(): array
    {
        return array_map(
            fn (array $data) => SensorReading::fromArray($data),
            self::getRawFixtures()
        );
    }
}
