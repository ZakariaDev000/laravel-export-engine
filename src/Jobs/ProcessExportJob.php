<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use ZakariaDev\ExportEngine\Contracts\ExporterInterface;
use ZakariaDev\ExportEngine\Exporters\CsvExporter;
use ZakariaDev\ExportEngine\Exporters\ExcelExporter;
use ZakariaDev\ExportEngine\Exporters\PdfExporter;
use ZakariaDev\ExportEngine\Support\ColumnDefinition;

class ProcessExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;

    public function __construct(
        private readonly array $queryCallback,
        private readonly array $columns,
        private readonly array $formatters,
        private readonly string $format,
        private readonly array $options = [],
        private readonly ?string $notifyEmail = null,
    ) {
        $this->onQueue(config('export-engine.queue.queue', 'exports'));
        $this->onConnection(config('export-engine.queue.connection', 'default'));
    }

    public function handle(): void
    {
        $query = $this->rebuildQuery();
        $columns = $this->rebuildColumns();
        $formatters = $this->rebuildFormatters();
        $exporter = $this->resolveExporter();

        $path = $exporter->export($query, $columns, $formatters, $this->options);

        if ($this->notifyEmail) {
            $this->sendNotification($path);
        }
    }

    private function rebuildQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $data = $this->queryCallback;
        $query = $data['model']::query();

        if (! empty($data['eagerLoads'])) {
            $query->with($data['eagerLoads']);
        }

        foreach ($data['wheres'] ?? [] as $where) {
            match ($where['type']) {
                'Basic' => $query->where($where['column'], $where['operator'], $where['value']),
                'Between' => $query->whereBetween($where['column'], $where['values']),
                default => null,
            };
        }

        foreach ($data['orders'] ?? [] as $order) {
            $query->orderBy($order['column'], $order['direction']);
        }

        if ($data['limit'] ?? null) {
            $query->limit($data['limit']);
        }

        return $query;
    }

    /**
     * @return ColumnDefinition[]
     */
    private function rebuildColumns(): array
    {
        return array_map(
            fn (array $col) => new ColumnDefinition(
                key: $col['key'],
                label: $col['label'],
                relation: $col['relation'] ?? null,
                aggregate: $col['aggregate'] ?? null,
            ),
            $this->columns,
        );
    }

    private function rebuildFormatters(): array
    {
        $result = [];
        foreach ($this->formatters as $column => [$formatterClass, $options]) {
            $result[$column] = [app($formatterClass), $options];
        }
        return $result;
    }

    private function resolveExporter(): ExporterInterface
    {
        return match ($this->format) {
            'csv' => app(CsvExporter::class),
            'excel', 'xlsx' => app(ExcelExporter::class),
            'pdf' => app(PdfExporter::class),
            default => throw new \InvalidArgumentException("Unknown export format: {$this->format}"),
        };
    }

    private function sendNotification(string $path): void
    {
        $disk = config('export-engine.storage.disk', 'local');
        $fullPath = \Illuminate\Support\Facades\Storage::disk($disk)->path($path);

        Mail::raw(
            "Your export is ready. File: {$path}",
            function ($message) use ($fullPath) {
                $message->to($this->notifyEmail)
                    ->subject('Export Ready')
                    ->attach($fullPath);
            }
        );
    }
}
