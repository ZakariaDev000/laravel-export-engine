<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine\Exporters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Writer\XLSX\Writer;
use OpenSpout\Writer\XLSX\Options;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZakariaDev\ExportEngine\Contracts\ExporterInterface;
use ZakariaDev\ExportEngine\Support\ColumnDefinition;

class ExcelExporter implements ExporterInterface
{
    public function export(Builder $query, array $columns, array $formatters, array $options = []): string
    {
        $config = $this->resolveConfig($options);
        $disk = Storage::disk($config['storage_disk']);
        $path = $config['storage_path'] . '/' . ($options['filename'] ?? 'export_' . now()->format('Y-m-d_His') . '.xlsx');

        $tempFile = tempnam(sys_get_temp_dir(), 'export_') . '.xlsx';

        $this->writeFile($tempFile, $query, $columns, $formatters, $config);

        $disk->put($path, file_get_contents($tempFile));
        unlink($tempFile);

        return $path;
    }

    public function download(Builder $query, array $columns, array $formatters, string $filename, array $options = []): BinaryFileResponse
    {
        $config = $this->resolveConfig($options);
        $tempFile = tempnam(sys_get_temp_dir(), 'export_') . '.xlsx';

        $this->writeFile($tempFile, $query, $columns, $formatters, $config);

        return response()->download($tempFile, $filename, [
            'Content-Type' => $this->mimeType(),
        ])->deleteFileAfterSend(true);
    }

    public function stream(Builder $query, array $columns, array $formatters, string $filename, array $options = []): StreamedResponse
    {
        $config = $this->resolveConfig($options);

        return new StreamedResponse(function () use ($query, $columns, $formatters, $config) {
            $tempFile = tempnam(sys_get_temp_dir(), 'export_') . '.xlsx';
            $this->writeFile($tempFile, $query, $columns, $formatters, $config);
            readfile($tempFile);
            unlink($tempFile);
        }, 200, [
            'Content-Type' => $this->mimeType(),
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    public function extension(): string
    {
        return 'xlsx';
    }

    public function mimeType(): string
    {
        return 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }

    private function writeFile(string $filePath, Builder $query, array $columns, array $formatters, array $config): void
    {
        $options = new Options();
        $writer = new Writer($options);
        $writer->openToFile($filePath);

        if ($config['sheet_name']) {
            $writer->getCurrentSheet()->setName($config['sheet_name']);
        }

        // Write headers
        $headerCells = array_map(
            fn (ColumnDefinition $col) => Cell::fromValue($col->label),
            $columns,
        );
        $writer->addRow(new Row($headerCells));

        // Write data in chunks
        $query->chunk($config['chunk_size'], function ($records) use ($writer, $columns, $formatters) {
            foreach ($records as $record) {
                $cells = [];
                foreach ($columns as $col) {
                    $value = $col->resolve($record);
                    $formatted = $this->applyFormatter($col->key, $value, $formatters);
                    $cells[] = Cell::fromValue($formatted);
                }
                $writer->addRow(new Row($cells));
            }
        });

        $writer->close();
    }

    private function applyFormatter(string $key, mixed $value, array $formatters): string|int|float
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

        if (is_numeric($value)) {
            return $value;
        }

        return (string) $value;
    }

    private function resolveConfig(array $options): array
    {
        return [
            'sheet_name' => $options['sheet_name'] ?? config('export-engine.excel.sheet_name', 'Export'),
            'chunk_size' => $options['chunk_size'] ?? config('export-engine.chunk_size', 1000),
            'storage_disk' => $options['storage_disk'] ?? config('export-engine.storage.disk', 'local'),
            'storage_path' => $options['storage_path'] ?? config('export-engine.storage.path', 'exports'),
        ];
    }
}
