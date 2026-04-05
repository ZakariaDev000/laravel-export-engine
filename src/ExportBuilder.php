<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use ZakariaDev\ExportEngine\Contracts\ExporterInterface;
use ZakariaDev\ExportEngine\Contracts\FormatterInterface;
use ZakariaDev\ExportEngine\Exporters\CsvExporter;
use ZakariaDev\ExportEngine\Exporters\ExcelExporter;
use ZakariaDev\ExportEngine\Exporters\PdfExporter;
use ZakariaDev\ExportEngine\Jobs\ProcessExportJob;
use ZakariaDev\ExportEngine\Support\ColumnDefinition;

class ExportBuilder
{
    private Builder $query;
    private array $columns = [];
    private array $formatters = [];
    private array $relations = [];
    private array $options = [];
    private ?string $notifyEmail = null;
    private ?string $pdfTemplate = null;

    /** @var array<string, class-string<ExporterInterface>> */
    private static array $exporterMap = [
        'csv' => CsvExporter::class,
        'excel' => ExcelExporter::class,
        'xlsx' => ExcelExporter::class,
        'pdf' => PdfExporter::class,
    ];

    /** @var array<string, class-string<FormatterInterface>> */
    private static array $formatterMap = [];

    /**
     * Start an export from a model class.
     */
    public function from(string $modelClass): self
    {
        $clone = clone $this;
        $clone->query = $modelClass::query();

        // Auto-load exportable columns if the model defines them
        if (method_exists($modelClass, 'getExportableColumns')) {
            $clone->columns = ColumnDefinition::parse((new $modelClass)->getExportableColumns());
        }

        // Auto-load formatters if the model defines them
        if (method_exists($modelClass, 'getExportFormatters')) {
            foreach ((new $modelClass)->getExportFormatters() as $column => $config) {
                [$formatterName, $options] = $config;
                $clone->formatters[$column] = [$clone->resolveFormatter($formatterName), $options];
            }
        }

        return $clone;
    }

    /**
     * Start an export from an existing query builder.
     */
    public function query(Builder $query): self
    {
        $clone = clone $this;
        $clone->query = $query;

        return $clone;
    }

    /**
     * Define the columns to export.
     */
    public function columns(array $columns): self
    {
        $this->columns = ColumnDefinition::parse($columns);

        return $this;
    }

    /**
     * Eager-load relations.
     */
    public function with(string|array $relations): self
    {
        $this->relations = is_array($relations) ? $relations : [$relations];
        $this->query->with($this->relations);

        return $this;
    }

    /**
     * Add a where clause.
     */
    public function where(string $column, mixed $operatorOrValue = null, mixed $value = null): self
    {
        if ($value === null) {
            $this->query->where($column, $operatorOrValue);
        } else {
            $this->query->where($column, $operatorOrValue, $value);
        }

        return $this;
    }

    /**
     * Filter by date range.
     */
    public function dateRange(string $column, string $from, string $to): self
    {
        $this->query->whereBetween($column, [$from, $to]);

        return $this;
    }

    /**
     * Search (LIKE) on a column.
     */
    public function search(string $column, string $term): self
    {
        $this->query->where($column, 'LIKE', "%{$term}%");

        return $this;
    }

    /**
     * Sort results.
     */
    public function sortBy(string $column, string $direction = 'asc'): self
    {
        $this->query->orderBy($column, $direction);

        return $this;
    }

    /**
     * Limit results.
     */
    public function limit(int $limit): self
    {
        $this->query->limit($limit);

        return $this;
    }

    /**
     * Find a specific record by ID.
     */
    public function find(int|string $id): self
    {
        $this->query->where($this->query->getModel()->getKeyName(), $id);

        return $this;
    }

    /**
     * Apply a formatter to a column.
     */
    public function format(string $column, string $formatterName, array $options = []): self
    {
        $this->formatters[$column] = [$this->resolveFormatter($formatterName), $options];

        return $this;
    }

    /**
     * Set a custom PDF template.
     */
    public function template(string $template): self
    {
        $this->pdfTemplate = $template;

        return $this;
    }

    /**
     * Set export options.
     */
    public function options(array $options): self
    {
        $this->options = array_merge($this->options, $options);

        return $this;
    }

    // ── Output Methods ───────────────────────────────────

    /**
     * Export to CSV and return the file path.
     */
    public function toCSV(): string
    {
        return $this->exportWith('csv');
    }

    /**
     * Export to Excel and return the file path.
     */
    public function toExcel(): string
    {
        return $this->exportWith('excel');
    }

    /**
     * Export to PDF and return the file path.
     */
    public function toPDF(): string
    {
        if ($this->pdfTemplate) {
            $this->options['template'] = $this->pdfTemplate;
        }

        return $this->exportWith('pdf');
    }

    /**
     * Download the export as a response.
     */
    public function download(string $filename): mixed
    {
        $format = $this->guessFormat($filename);
        $exporter = $this->resolveExporter($format);

        return $exporter->download(
            $this->preparedQuery(),
            $this->resolvedColumns(),
            $this->formatters,
            $filename,
            $this->options,
        );
    }

    /**
     * Stream the export (memory-efficient).
     */
    public function stream(string $filename): mixed
    {
        $format = $this->guessFormat($filename);
        $exporter = $this->resolveExporter($format);

        return $exporter->stream(
            $this->preparedQuery(),
            $this->resolvedColumns(),
            $this->formatters,
            $filename,
            $this->options,
        );
    }

    /**
     * Queue the export for background processing.
     */
    public function queue(string $filename): self
    {
        $format = $this->guessFormat($filename);
        $this->options['filename'] = $filename;

        ProcessExportJob::dispatch(
            queryCallback: $this->serializeQuery(),
            columns: $this->serializeColumns(),
            formatters: $this->serializeFormatters(),
            format: $format,
            options: $this->options,
            notifyEmail: $this->notifyEmail,
        );

        return $this;
    }

    /**
     * Set notification email for queued exports.
     */
    public function notify(string $email): self
    {
        $this->notifyEmail = $email;

        return $this;
    }

    // ── Static Registration ──────────────────────────────

    /**
     * Register a custom exporter.
     */
    public static function registerExporter(string $format, string $exporterClass): void
    {
        self::$exporterMap[$format] = $exporterClass;
    }

    /**
     * Register a custom formatter.
     */
    public static function registerFormatter(string $name, string $formatterClass): void
    {
        self::$formatterMap[$name] = $formatterClass;
    }

    // ── Internal ─────────────────────────────────────────

    private function exportWith(string $format): string
    {
        $exporter = $this->resolveExporter($format);

        return $exporter->export(
            $this->preparedQuery(),
            $this->resolvedColumns(),
            $this->formatters,
            $this->options,
        );
    }

    private function resolveExporter(string $format): ExporterInterface
    {
        $class = self::$exporterMap[$format] ?? throw new \InvalidArgumentException("Unknown export format: {$format}");

        return app($class);
    }

    private function resolveFormatter(string $name): FormatterInterface
    {
        // Check custom formatters first
        if (isset(self::$formatterMap[$name])) {
            return app(self::$formatterMap[$name]);
        }

        // Built-in formatters
        $builtIn = [
            'date' => \ZakariaDev\ExportEngine\Formatters\DateFormatter::class,
            'currency' => \ZakariaDev\ExportEngine\Formatters\CurrencyFormatter::class,
            'boolean' => \ZakariaDev\ExportEngine\Formatters\BooleanFormatter::class,
        ];

        $class = $builtIn[$name] ?? throw new \InvalidArgumentException("Unknown formatter: {$name}");

        return app($class);
    }

    private function preparedQuery(): Builder
    {
        return clone $this->query;
    }

    /**
     * Resolve columns — if none defined, use all columns from the model's table.
     *
     * @return ColumnDefinition[]
     */
    private function resolvedColumns(): array
    {
        if (! empty($this->columns)) {
            return $this->columns;
        }

        // Fallback: get fillable or use '*'
        $model = $this->query->getModel();
        $fillable = $model->getFillable();

        if (! empty($fillable)) {
            return ColumnDefinition::parse($fillable);
        }

        // Last resort: query one record to get column names
        $record = $this->query->first();
        if ($record) {
            $keys = array_keys($record->getAttributes());
            return ColumnDefinition::parse($keys);
        }

        return [];
    }

    private function guessFormat(string $filename): string
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        return match ($extension) {
            'csv' => 'csv',
            'xlsx', 'xls' => 'excel',
            'pdf' => 'pdf',
            default => config('export-engine.default_format', 'csv'),
        };
    }

    /**
     * Serialize query for job dispatch.
     */
    private function serializeQuery(): array
    {
        $model = get_class($this->query->getModel());
        $wheres = $this->query->getQuery()->wheres;
        $orders = $this->query->getQuery()->orders ?? [];
        $limit = $this->query->getQuery()->limit;
        $eagerLoads = array_keys($this->query->getEagerLoads());

        return compact('model', 'wheres', 'orders', 'limit', 'eagerLoads');
    }

    private function serializeColumns(): array
    {
        $columns = $this->resolvedColumns();
        $result = [];
        foreach ($columns as $col) {
            $result[] = [
                'key' => $col->key,
                'label' => $col->label,
                'relation' => $col->relation,
                'aggregate' => $col->aggregate,
            ];
        }
        return $result;
    }

    private function serializeFormatters(): array
    {
        $result = [];
        foreach ($this->formatters as $column => [$formatter, $options]) {
            $result[$column] = [get_class($formatter), $options];
        }
        return $result;
    }
}
