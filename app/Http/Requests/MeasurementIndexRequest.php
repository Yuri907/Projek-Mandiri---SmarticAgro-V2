<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MeasurementIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
            'q' => ['nullable', 'string', 'max:100'],
            'range' => ['nullable', 'string', 'in:today,last7,all'],
        ];
    }

    public function getPage(): int
    {
        return max(1, (int) $this->query('page', 1));
    }

    public function getPerPage(): int
    {
        $perPage = (int) $this->query('per_page', 25);

        return in_array($perPage, [25, 50, 100], true) ? $perPage : 25;
    }

    public function getSearchQuery(): ?string
    {
        $q = $this->query('q');

        return $q !== null ? trim($q) : null;
    }

    public function getRange(): string
    {
        $range = (string) $this->query('range', 'all');

        return in_array($range, ['today', 'last7', 'all'], true) ? $range : 'all';
    }
}
