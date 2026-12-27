<?php

namespace App\Domain\Sensors\Support;

use Carbon\CarbonImmutable;

/**
 * Crop and grade labels for recorded readings, kept outside the sensor database.
 *
 * The labels come from the team's labelled dataset (resources/data/label-panen.csv)
 * and are matched by device and WIB time, to the second. Readings that are not in
 * the file have no label.
 */
class HarvestLabels
{
    private const NONE = ['crop' => null, 'grade' => null];

    /** @var array<string, array{crop: string, grade: string}>|null */
    private static ?array $labels = null;

    /**
     * @return array{crop: ?string, grade: ?string}
     */
    public static function for(string $deviceId, ?string $receivedAt): array
    {
        if (empty($receivedAt)) {
            return self::NONE;
        }

        try {
            $local = CarbonImmutable::parse($receivedAt)
                ->setTimezone(config('sensors.timezone', 'Asia/Jakarta'));
        } catch (\Throwable) {
            return self::NONE;
        }

        self::$labels ??= self::load(resource_path('data/label-panen.csv'));

        return self::$labels[$deviceId.'|'.$local->format('Y-m-d H:i:s')] ?? self::NONE;
    }

    /**
     * @return array<string, array{crop: string, grade: string}>
     */
    private static function load(string $path): array
    {
        $handle = is_readable($path) ? fopen($path, 'r') : false;

        if ($handle === false) {
            return [];
        }

        $labels = [];
        fgetcsv($handle, null, ',', '"', '\\'); // header row

        while (($row = fgetcsv($handle, null, ',', '"', '\\')) !== false) {
            if (count($row) === 4) {
                [$deviceId, $time, $crop, $grade] = $row;
                $labels[$deviceId.'|'.$time] = ['crop' => $crop, 'grade' => $grade];
            }
        }

        fclose($handle);

        return $labels;
    }
}
