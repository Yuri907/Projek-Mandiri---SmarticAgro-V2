<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MapPointsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'bbox' => ['nullable', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'cursor' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array{min_lon: float, min_lat: float, max_lon: float, max_lat: float}|null
     */
    public function getParsedBbox(): ?array
    {
        $raw = $this->query('bbox');
        if (! $raw) {
            return null;
        }

        $parts = explode(',', $raw);
        if (count($parts) !== 4) {
            return null;
        }

        $floats = array_map('floatval', $parts);
        [$minLon, $minLat, $maxLon, $maxLat] = $floats;

        if ($minLon < -180.0 || $maxLon > 180.0 || $minLat < -90.0 || $maxLat > 90.0) {
            return null;
        }

        if ($minLon > $maxLon || $minLat > $maxLat) {
            return null;
        }

        return [
            'min_lon' => $minLon,
            'min_lat' => $minLat,
            'max_lon' => $maxLon,
            'max_lat' => $maxLat,
        ];
    }

    public function getLimit(): int
    {
        return (int) $this->query('limit', 500);
    }
}
