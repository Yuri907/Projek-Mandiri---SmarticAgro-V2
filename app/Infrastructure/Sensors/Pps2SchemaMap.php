<?php

namespace App\Infrastructure\Sensors;

class Pps2SchemaMap
{
    /**
     * Verified column mapping from database to DTO field keys.
     * Guaranteed allowlisted to prevent SQL injection.
     *
     * @var array<string, string>
     */
    protected array $mapping;

    public function __construct(?array $customMapping = null)
    {
        $this->mapping = $customMapping ?? [
            'record_key' => 'id',
            'device_id' => 'device_id',
            'sample_id' => 'sample_id',
            'soil_temperature' => 'soil_temperature',
            'soil_moisture' => 'soil_moisture',
            'soil_ec' => 'soil_ec',
            'soil_ph' => 'soil_ph',
            'nitrogen' => 'nitrogen',
            'phosphorus' => 'phosphorus',
            'potassium' => 'potassium',
            'air_temperature' => 'air_temperature',
            'air_humidity' => 'air_humidity',
            'altitude' => 'altitude',
            'latitude' => 'latitude',
            'longitude' => 'longitude',
            'received_at' => 'received_at',
        ];
    }

    public function getColumn(string $field): ?string
    {
        return $this->mapping[$field] ?? null;
    }

    public function getTable(): string
    {
        $table = (string) config('sensors.postgres.table', 'sensor_data');
        // Validate table identifier is alphanumeric + underscores only
        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $table)) {
            throw new \InvalidArgumentException('Tabel database tidak valid.');
        }

        return $table;
    }

    public function getSchema(): string
    {
        $schema = (string) config('sensors.postgres.schema', 'public');
        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $schema)) {
            throw new \InvalidArgumentException('Skema database tidak valid.');
        }

        return $schema;
    }

    public function getQualifiedTable(): string
    {
        return sprintf('"%s"."%s"', $this->getSchema(), $this->getTable());
    }

    public function getPrimaryKey(): string
    {
        $pk = (string) config('sensors.postgres.primary_key', 'id');
        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $pk)) {
            throw new \InvalidArgumentException('Primary key database tidak valid.');
        }

        return $pk;
    }
}
