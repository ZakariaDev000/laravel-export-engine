<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine\Exporters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZakariaDev\ExportEngine\Contracts\ExporterInterface;
use ZakariaDev\ExportEngine\Support\ColumnDefinition;

class CsvExporter implements ExporterInterface
{
    public function export(Builder $query, array $columns, array $formatters, array $options = []): string
    {
        $config = $this->resolveConfig($options);
        $disk = Storage::disk($config['storage_disk']);
        $path = $config['storage_path'] . '/' . ($options['filename'] ?? 'export_' . now()->format('Y-m-d_His') . '.csv');

        $tempFile = tempnam(sys_get_temp_dir(), 'export_');
        $handle = fopen($tempFile, 'w');

        if ($config['bom']) {
            fwrite($handle, "\xEF\xBB\xBF");
        }

        $this->writeRows($handle, $query, $columns, $formatters, $config);
        fclose($handle);

        $disk->put($path, file_get_contents($tempFile));
        unlink($tempFile);

        return $path;
    }

    public function download(Builder $query, array $columns, array $formatters, string $filename, array $options = []): StreamedResponse
    {
        return $this->stream($query, $columns, $formatters, $filename, $options);
    }

    public function stream(Builder $query, array $columns, array $formatters, string $filename, array $options = []): StreamedResponse
    {
        $config = $this->resolveConfig($options);

        return new StreamedResponse(function () use ($query, $columns, $formatters, $config) {
            $handle = fopen('php://output', 'w');

            if ($config['bom']) {
                fwrite($handle, "\xEF\xBB\xBF");
            }

            $this->writeRows($handle, $query, $columns, $formatters, $config);
            fclose($handle);
        }, 200, [
            'Content-Type' => $this->mimeType(),
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    public function extension(): string
    {
        return 'csv';
    }

    public function mimeType(): string
    {
        return 'text/csv; charset=UTF-8';
    }

    private function writeRows($handle, Builder $query, array $columns, array $formatters, array $config): void
    {
        $delimiter = $config['delimiter'];
        $enclosure = $config['enclosure'];
        $chunkSize = $config['chunk_size'];

        // Write headers
        $headers = array_map(fn (ColumnDefinition $col) => $col->label, $columns);
        fputcsv($handle, $headers, $delimiter, $enclosure);

        // Write data in chunks
        $query->chunk($chunkSize, function ($records) use ($handle, $columns, $formatters, $delimiter, $enclosure) {
            foreach ($records as $record) {
                $row = [];
                foreach ($columns as $col) {
                    $value = $col->resolve($record);
                    $row[] = $this->applyFormatter($col->key, $value, $formatters);
                }
                fputcsv($handle, $row, $delimiter, $enclosure);
            }
        });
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
            'delimiter' => $options['delimiter'] ?? config('export-engine.csv.delimiter', ','),
            'enclosure' => $options['enclosure'] ?? config('export-engine.csv.enclosure', '"'),
            'bom' => $options['bom'] ?? config('export-engine.csv.bom', true),
            'chunk_size' => $options['chunk_size'] ?? config('export-engine.chunk_size', 1000),
            'storage_disk' => $options['storage_disk'] ?? config('export-engine.storage.disk', 'local'),
            'storage_path' => $options['storage_path'] ?? config('export-engine.storage.path', 'exports'),
        ];
    }
}
