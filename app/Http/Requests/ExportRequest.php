<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'range' => ['required', 'string', 'in:today,last7,all'],
            'format' => ['required', 'string', 'in:csv,xlsx'],
            'q' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function getRange(): string
    {
        return (string) $this->query('range', 'all');
    }

    public function getExportFormat(): string
    {
        return strtolower((string) $this->query('format', 'csv'));
    }

    public function getSearchQuery(): ?string
    {
        $q = $this->query('q');

        return $q !== null ? trim($q) : null;
    }
}
