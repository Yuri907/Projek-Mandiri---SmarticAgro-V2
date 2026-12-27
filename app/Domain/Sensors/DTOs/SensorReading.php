<?php

namespace App\Domain\Sensors\DTOs;

use App\Domain\Sensors\Support\HarvestLabels;

class SensorReading
{
    public function __construct(
        public readonly string $record_key,
        public readonly string $device_id,
        public readonly int|string $sample_id,
        public readonly ?float $soil_temperature,
        public readonly ?float $soil_moisture,
        public readonly ?float $soil_ec,
        public readonly ?float $soil_ph,
        public readonly ?float $nitrogen,
        public readonly ?float $phosphorus,
        public readonly ?float $potassium,
        public readonly ?float $air_temperature,
        public readonly ?float $air_humidity,
        public readonly ?float $altitude,
        public readonly ?float $latitude,
        public readonly ?float $longitude,
        public readonly ?string $received_at = null,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            record_key: (string) ($data['record_key'] ?? ''),
            device_id: (string) ($data['device_id'] ?? ''),
            sample_id: $data['sample_id'] ?? 0,
            soil_temperature: isset($data['soil_temperature']) && $data['soil_temperature'] !== '' ? (float) $data['soil_temperature'] : null,
            soil_moisture: isset($data['soil_moisture']) && $data['soil_moisture'] !== '' ? (float) $data['soil_moisture'] : null,
            soil_ec: isset($data['soil_ec']) && $data['soil_ec'] !== '' ? (float) $data['soil_ec'] : null,
            soil_ph: isset($data['soil_ph']) && $data['soil_ph'] !== '' ? (float) $data['soil_ph'] : null,
            nitrogen: isset($data['nitrogen']) && $data['nitrogen'] !== '' ? (float) $data['nitrogen'] : null,
            phosphorus: isset($data['phosphorus']) && $data['phosphorus'] !== '' ? (float) $data['phosphorus'] : null,
            potassium: isset($data['potassium']) && $data['potassium'] !== '' ? (float) $data['potassium'] : null,
            air_temperature: isset($data['air_temperature']) && $data['air_temperature'] !== '' ? (float) $data['air_temperature'] : null,
            air_humidity: isset($data['air_humidity']) && $data['air_humidity'] !== '' ? (float) $data['air_humidity'] : null,
            altitude: isset($data['altitude']) && $data['altitude'] !== '' ? (float) $data['altitude'] : null,
            latitude: isset($data['latitude']) && $data['latitude'] !== '' ? (float) $data['latitude'] : null,
            longitude: isset($data['longitude']) && $data['longitude'] !== '' ? (float) $data['longitude'] : null,
            received_at: ! empty($data['received_at']) ? (string) $data['received_at'] : null,
        );
    }

    public function hasValidCoordinates(): bool
    {
        if ($this->latitude === null || $this->longitude === null) {
            return false;
        }

        if (is_nan($this->latitude) || is_nan($this->longitude) || is_infinite($this->latitude) || is_infinite($this->longitude)) {
            return false;
        }

        return $this->latitude >= -90.0
            && $this->latitude <= 90.0
            && $this->longitude >= -180.0
            && $this->longitude <= 180.0;
    }

    public function toArray(): array
    {
        return [
            'record_key' => $this->record_key,
            'device_id' => $this->device_id,
            'sample_id' => $this->sample_id,
            'soil_temperature' => $this->soil_temperature,
            'soil_moisture' => $this->soil_moisture,
            'soil_ec' => $this->soil_ec,
            'soil_ph' => $this->soil_ph,
            'nitrogen' => $this->nitrogen,
            'phosphorus' => $this->phosphorus,
            'potassium' => $this->potassium,
            'air_temperature' => $this->air_temperature,
            'air_humidity' => $this->air_humidity,
            'altitude' => $this->altitude,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'received_at' => $this->received_at,
            ...HarvestLabels::for($this->device_id, $this->received_at),
        ];
    }
}
