<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use ZakariaDev\ExportEngine\ExportBuilder;
use ZakariaDev\ExportEngine\Http\Requests\ExportRequest;

class ExportController extends Controller
{
    public function __construct(
        private readonly ExportBuilder $builder,
    ) {}

    /**
     * GET /api/export/{model}
     *
     * Query params: format, columns, sort, order, search, search_column, limit,
     *               date_from, date_to, date_column, and any model-specific filters.
     */
    public function __invoke(ExportRequest $request, string $model): mixed
    {
        $modelClass = $this->resolveModelClass($model);

        if (! $modelClass) {
            return new JsonResponse(['error' => "Model '{$model}' is not allowed for export."], 403);
        }

        $export = $this->builder->from($modelClass);

        // Columns
        if ($columns = $request->getColumns()) {
            $export->columns($columns);
        }

        // Sort
        if ($sort = $request->getSortColumn()) {
            $export->sortBy($sort, $request->getSortOrder());
        }

        // Search
        if ($search = $request->input('search')) {
            $searchColumn = $request->input('search_column', 'name');
            $export->search($searchColumn, $search);
        }

        // Date range
        if ($request->filled('date_from') && $request->filled('date_to')) {
            $dateColumn = $request->input('date_column', 'created_at');
            $export->dateRange($dateColumn, $request->input('date_from'), $request->input('date_to'));
        }

        // Limit
        if ($limit = $request->input('limit')) {
            $export->limit((int) $limit);
        }

        // Apply dynamic where filters (any query param that matches a model column)
        $reserved = ['format', 'columns', 'sort', 'order', 'search', 'search_column', 'limit', 'date_from', 'date_to', 'date_column'];
        foreach ($request->except($reserved) as $key => $value) {
            if (is_string($value) && $value !== '') {
                $export->where($key, $value);
            }
        }

        // Build filename
        $format = $request->getFormat();
        $extension = match ($format) {
            'xlsx' => 'xlsx',
            'pdf' => 'pdf',
            default => 'csv',
        };
        $filename = $model . '_' . now()->format('Y-m-d_His') . '.' . $extension;

        return $export->download($filename);
    }

    /**
     * Resolve a model alias to its fully qualified class name.
     * Only models listed in the config whitelist are allowed.
     */
    private function resolveModelClass(string $model): ?string
    {
        $whitelist = config('export-engine.api.models', []);

        // Direct match (alias => class)
        if (isset($whitelist[$model])) {
            return $whitelist[$model];
        }

        // Check if the value is in the whitelist (class name used directly)
        $className = 'App\\Models\\' . ucfirst($model);
        if (in_array($className, $whitelist, true)) {
            return $className;
        }

        return null;
    }
}
