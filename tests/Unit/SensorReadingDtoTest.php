<?php

namespace Tests\Unit;

use App\Domain\Sensors\DTOs\SensorReading;
use Tests\TestCase;

class SensorReadingDtoTest extends TestCase
{
    public function test_sensor_reading_preserves_zero_values(): void
    {
        $payload = [
            'record_key' => 'test-record-zero',
            'device_id' => 'ESP32_AGRO_01',
            'sample_id' => 10,
            'received_at' => '2026-11-15T07:30:00Z',
            'latitude' => -6.597629,
            'longitude' => 106.799571,
            'altitude_m' => 0.0,
            'temperature_c' => 0.0,
            'humidity_percent' => 0.0,
            'soil_temperature_c' => 0.0,
            'soil_moisture_raw' => 0.0,
            'soil_ec_raw' => 0.0,
            'soil_ph' => 0.0,
            'nitrogen' => 0,
            'phosphorus' => 0,
            'potassium' => 0,
        ];

        $reading = SensorReading::fromArray($payload);

        // Numeric 0 must be strictly preserved as 0.0 / 0, not converted to null
        $this->assertEquals(0, $reading->nitrogen);
        $this->assertEquals(0, $reading->phosphorus);
        $this->assertEquals(0, $reading->potassium);
        $this->assertEquals(0.0, $reading->soil_temperature);
        $this->assertEquals(0.0, $reading->soil_moisture);
        $this->assertEquals(0.0, $reading->soil_ec);
        $this->assertEquals(0.0, $reading->soil_ph);
        $this->assertEquals(0.0, $reading->air_temperature);
        $this->assertEquals(0.0, $reading->air_humidity);
        $this->assertEquals(0.0, $reading->altitude);

        $array = $reading->toArray();
        $this->assertEquals(0, $array['nitrogen']);
        $this->assertEquals(0, $array['phosphorus']);
        $this->assertEquals(0, $array['potassium']);
    }

    public function test_invalid_or_null_coordinates_handled_gracefully(): void
    {
        $nullCoords = SensorReading::fromArray([
            'record_key' => 'test-null-coords',
            'device_id' => 'ESP32_AGRO_01',
            'sample_id' => 11,
            'received_at' => '2026-11-15T07:30:00Z',
            'latitude' => null,
            'longitude' => null,
            'nitrogen' => 12,
        ]);

        $this->assertFalse($nullCoords->hasValidCoordinates());
        $this->assertNull($nullCoords->latitude);
        $this->assertNull($nullCoords->longitude);

        $outOfRange = SensorReading::fromArray([
            'record_key' => 'test-out-of-range',
            'device_id' => 'ESP32_AGRO_01',
            'sample_id' => 12,
            'received_at' => '2026-11-15T07:30:00Z',
            'latitude' => 95.0, // Invalid latitude > 90
            'longitude' => 106.799571,
        ]);

        $this->assertFalse($outOfRange->hasValidCoordinates());
    }

    public function test_null_received_at_handled_as_null(): void
    {
        $noTimestamp = SensorReading::fromArray([
            'record_key' => 'test-no-timestamp',
            'device_id' => 'ESP32_AGRO_01',
            'sample_id' => 13,
            'received_at' => null,
            'latitude' => -6.597629,
            'longitude' => 106.799571,
        ]);

        $this->assertNull($noTimestamp->received_at);
    }

    public function test_valid_received_at_preserved(): void
    {
        $reading = SensorReading::fromArray([
            'record_key' => 'test-wib-format',
            'device_id' => 'ESP32_AGRO_01',
            'sample_id' => 14,
            'received_at' => '2026-11-15T07:30:00Z',
            'latitude' => -6.597629,
            'longitude' => 106.799571,
        ]);

        $this->assertEquals('2026-11-15T07:30:00Z', $reading->received_at);
        $this->assertTrue($reading->hasValidCoordinates());
    }
}
