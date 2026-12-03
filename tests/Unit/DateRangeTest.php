<?php

namespace Tests\Unit;

use App\Domain\Sensors\Support\DateRange;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class DateRangeTest extends TestCase
{
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_today_range_calculates_wib_boundaries_converted_to_utc(): void
    {
        // Freeze time at 2026-11-15 14:30:00 WIB (which is 2026-11-15 07:30:00 UTC)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-15 14:30:00', 'Asia/Jakarta'));

        $range = DateRange::fromKey('today');

        $this->assertEquals('today', $range->key);
        $this->assertFalse($range->matchesUtc(null));
        $this->assertNotNull($range->startUtc);
        $this->assertNotNull($range->endUtc);

        // WIB start is 2026-11-15 00:00:00 WIB -> 2026-11-14 17:00:00 UTC
        $this->assertEquals('2026-11-14 17:00:00', $range->startUtc->format('Y-m-d H:i:s'));

        // WIB end is current request time 2026-11-15 14:30:00 WIB -> 2026-11-15 07:30:00 UTC
        $this->assertEquals('2026-11-15 07:30:00', $range->endUtc->format('Y-m-d H:i:s'));
    }

    public function test_last7_range_calculates_7_day_wib_boundaries(): void
    {
        // Freeze time at 2026-11-15 14:30:00 WIB
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-15 14:30:00', 'Asia/Jakarta'));

        $range = DateRange::fromKey('last7');

        $this->assertEquals('last7', $range->key);
        $this->assertFalse($range->matchesUtc(null));
        $this->assertNotNull($range->startUtc);
        $this->assertNotNull($range->endUtc);

        // WIB 6 days ago start: 2026-11-09 00:00:00 WIB -> 2026-11-08 17:00:00 UTC
        $this->assertEquals('2026-11-08 17:00:00', $range->startUtc->format('Y-m-d H:i:s'));

        // WIB end is current request time: 2026-11-15 14:30:00 WIB -> 2026-11-15 07:30:00 UTC
        $this->assertEquals('2026-11-15 07:30:00', $range->endUtc->format('Y-m-d H:i:s'));
    }

    public function test_all_range_has_no_bounds_and_includes_null_timestamps(): void
    {
        $range = DateRange::fromKey('all');

        $this->assertEquals('all', $range->key);
        $this->assertTrue($range->matchesUtc(null));
        $this->assertNull($range->startUtc);
        $this->assertNull($range->endUtc);
    }

    public function test_invalid_range_defaults_to_all(): void
    {
        $range = DateRange::fromKey('invalid_key');
        $this->assertEquals('all', $range->key);
    }
}
