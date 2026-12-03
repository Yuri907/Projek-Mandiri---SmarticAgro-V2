<?php

namespace App\Domain\Sensors\Support;

use Carbon\CarbonImmutable;

class DateRange
{
    public const RANGE_TODAY = 'today';

    public const RANGE_LAST7 = 'last7';

    public const RANGE_ALL = 'all';

    public function __construct(
        public readonly string $key,
        public readonly ?CarbonImmutable $startUtc,
        public readonly ?CarbonImmutable $endUtc,
        public readonly string $timezone = 'Asia/Jakarta'
    ) {}

    public static function fromKey(string $key, ?string $timezone = null, ?CarbonImmutable $now = null): self
    {
        $timezone = $timezone ?? config('sensors.timezone', 'Asia/Jakarta');
        $now = $now ?? CarbonImmutable::now($timezone);

        return match ($key) {
            self::RANGE_TODAY => self::today($timezone, $now),
            self::RANGE_LAST7 => self::last7($timezone, $now),
            default => self::all($timezone),
        };
    }

    public static function today(string $timezone = 'Asia/Jakarta', ?CarbonImmutable $now = null): self
    {
        $now = $now ?? CarbonImmutable::now($timezone);
        $startLocal = $now->startOfDay();
        $endLocal = $now;

        return new self(
            key: self::RANGE_TODAY,
            startUtc: $startLocal->setTimezone('UTC'),
            endUtc: $endLocal->setTimezone('UTC'),
            timezone: $timezone
        );
    }

    public static function last7(string $timezone = 'Asia/Jakarta', ?CarbonImmutable $now = null): self
    {
        $now = $now ?? CarbonImmutable::now($timezone);
        // "00:00:00 six calendar days before current local day through current request time (today plus previous six days)"
        $startLocal = $now->subDays(6)->startOfDay();
        $endLocal = $now;

        return new self(
            key: self::RANGE_LAST7,
            startUtc: $startLocal->setTimezone('UTC'),
            endUtc: $endLocal->setTimezone('UTC'),
            timezone: $timezone
        );
    }

    public static function all(string $timezone = 'Asia/Jakarta'): self
    {
        return new self(
            key: self::RANGE_ALL,
            startUtc: null,
            endUtc: null,
            timezone: $timezone
        );
    }

    public function matchesUtc(?string $isoUtcString): bool
    {
        if ($this->key === self::RANGE_ALL) {
            return true;
        }

        if ($isoUtcString === null || $isoUtcString === '') {
            // Null timestamps cannot truthfully be included in date-limited exports
            return false;
        }

        try {
            $recordTime = CarbonImmutable::parse($isoUtcString, 'UTC');
        } catch (\Throwable) {
            return false;
        }

        if ($this->startUtc && $recordTime->lessThan($this->startUtc)) {
            return false;
        }

        if ($this->endUtc && $recordTime->greaterThan($this->endUtc)) {
            return false;
        }

        return true;
    }

    public function getLabel(): string
    {
        return match ($this->key) {
            self::RANGE_TODAY => 'Hari Ini',
            self::RANGE_LAST7 => '7 Hari Terakhir',
            default => 'Seluruh Data',
        };
    }
}
