<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine\Http\Requests;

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
            'format' => ['sometimes', 'string', 'in:csv,xlsx,pdf'],
            'columns' => ['sometimes', 'string'],
            'sort' => ['sometimes', 'string'],
            'order' => ['sometimes', 'string', 'in:asc,desc'],
            'search' => ['sometimes', 'string', 'max:255'],
            'search_column' => ['sometimes', 'string'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50000'],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date'],
            'date_column' => ['sometimes', 'string'],
        ];
    }

    public function getFormat(): string
    {
        return $this->input('format', config('export-engine.default_format', 'csv'));
    }

    public function getColumns(): ?array
    {
        $columns = $this->input('columns');

        return $columns ? explode(',', $columns) : null;
    }

    public function getSortColumn(): ?string
    {
        return $this->input('sort');
    }

    public function getSortOrder(): string
    {
        return $this->input('order', 'asc');
    }
}
