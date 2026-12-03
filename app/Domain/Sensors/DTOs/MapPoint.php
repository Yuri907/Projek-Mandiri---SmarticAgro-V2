<?php

namespace App\Domain\Sensors\DTOs;

class MapPoint
{
    public function __construct(
        public readonly string $point_key,
        public readonly float $latitude,
        public readonly float $longitude,
        public readonly string $record_key,
        public readonly string $device_id,
        public readonly int|string $sample_id,
        public readonly ?string $received_at,
        public readonly int $samples_at_location,
        public readonly bool $is_latest_global,
        public readonly ?float $soil_temperature = null,
        public readonly ?float $air_temperature = null,
        public readonly ?float $soil_moisture = null,
        public readonly ?float $soil_ph = null,
    ) {}

    public static function generatePointKey(float $lat, float $lon): string
    {
        return sprintf('lat:%.8f|lon:%.8f', $lat, $lon);
    }

    public static function fromArray(array $data): self
    {
        return new self(
            point_key: (string) ($data['point_key'] ?? ''),
            latitude: (float) ($data['latitude'] ?? 0),
            longitude: (float) ($data['longitude'] ?? 0),
            record_key: (string) ($data['record_key'] ?? ''),
            device_id: (string) ($data['device_id'] ?? ''),
            sample_id: $data['sample_id'] ?? 0,
            received_at: $data['received_at'] ?? null,
            samples_at_location: (int) ($data['samples_at_location'] ?? 1),
            is_latest_global: (bool) ($data['is_latest_global'] ?? false),
            soil_temperature: isset($data['soil_temperature']) && $data['soil_temperature'] !== null ? (float) $data['soil_temperature'] : null,
            air_temperature: isset($data['air_temperature']) && $data['air_temperature'] !== null ? (float) $data['air_temperature'] : null,
            soil_moisture: isset($data['soil_moisture']) && $data['soil_moisture'] !== null ? (float) $data['soil_moisture'] : null,
            soil_ph: isset($data['soil_ph']) && $data['soil_ph'] !== null ? (float) $data['soil_ph'] : null,
        );
    }

    public function toArray(): array
    {
        return [
            'point_key' => $this->point_key,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'record_key' => $this->record_key,
            'device_id' => $this->device_id,
            'sample_id' => $this->sample_id,
            'received_at' => $this->received_at,
            'samples_at_location' => $this->samples_at_location,
            'is_latest_global' => $this->is_latest_global,
            'soil_temperature' => $this->soil_temperature,
            'air_temperature' => $this->air_temperature,
            'soil_moisture' => $this->soil_moisture,
            'soil_ph' => $this->soil_ph,
        ];
    }
}
