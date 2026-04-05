<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine\Exporters;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use ZakariaDev\ExportEngine\Contracts\ExporterInterface;
use ZakariaDev\ExportEngine\Support\ColumnDefinition;

class PdfExporter implements ExporterInterface
{
    public function export(Builder $query, array $columns, array $formatters, array $options = []): string
    {
        $config = $this->resolveConfig($options);
        $disk = Storage::disk($config['storage_disk']);
        $path = $config['storage_path'] . '/' . ($options['filename'] ?? 'export_' . now()->format('Y-m-d_His') . '.pdf');

        $pdf = $this->buildPdf($query, $columns, $formatters, $config);
        $disk->put($path, $pdf->output());

        return $path;
    }

    public function download(Builder $query, array $columns, array $formatters, string $filename, array $options = []): Response
    {
        $config = $this->resolveConfig($options);
        $pdf = $this->buildPdf($query, $columns, $formatters, $config);

        return $pdf->download($filename);
    }

    public function stream(Builder $query, array $columns, array $formatters, string $filename, array $options = []): Response
    {
        $config = $this->resolveConfig($options);
        $pdf = $this->buildPdf($query, $columns, $formatters, $config);

        return $pdf->stream($filename);
    }

    public function extension(): string
    {
        return 'pdf';
    }

    public function mimeType(): string
    {
        return 'application/pdf';
    }

    private function buildPdf(Builder $query, array $columns, array $formatters, array $config): \Barryvdh\DomPDF\PDF
    {
        $data = $this->prepareData($query, $columns, $formatters, $config);

        $pdf = Pdf::loadView($config['template'], [
            'columns' => $columns,
            'rows' => $data,
            'title' => $config['title'] ?? 'Export',
        ]);

        $pdf->setPaper($config['paper'], $config['orientation']);

        return $pdf;
    }

    private function prepareData(Builder $query, array $columns, array $formatters, array $config): array
    {
        $rows = [];
        $limit = $config['pdf_limit'] ?? 5000;

        $query->limit($limit)->chunk($config['chunk_size'], function ($records) use (&$rows, $columns, $formatters) {
            foreach ($records as $record) {
                $row = [];
                foreach ($columns as $col) {
                    $value = $col->resolve($record);
                    $row[$col->key] = $this->applyFormatter($col->key, $value, $formatters);
                }
                $rows[] = $row;
            }
        });

        return $rows;
    }

    private function applyFormatter(string $key, mixed $value, array $formatters): string
    {
        if (isset($formatters[$key])) {
            [$formatter, $options] = $formatters[$key];
            return $formatter->format($value, $options);
        }

        if ($value === null) {
            return '';
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return (string) $value;
    }

    private function resolveConfig(array $options): array
    {
        return [
            'paper' => $options['paper'] ?? config('export-engine.pdf.paper', 'a4'),
            'orientation' => $options['orientation'] ?? config('export-engine.pdf.orientation', 'landscape'),
            'template' => $options['template'] ?? config('export-engine.pdf.template', 'export-engine::pdf.default'),
            'title' => $options['title'] ?? null,
            'chunk_size' => $options['chunk_size'] ?? config('export-engine.chunk_size', 1000),
            'pdf_limit' => $options['pdf_limit'] ?? 5000,
            'storage_disk' => $options['storage_disk'] ?? config('export-engine.storage.disk', 'local'),
            'storage_path' => $options['storage_path'] ?? config('export-engine.storage.path', 'exports'),
        ];
    }
}
