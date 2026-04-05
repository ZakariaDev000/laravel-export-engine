<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine\Contracts;

use Illuminate\Database\Eloquent\Builder;

interface ExporterInterface
{
    /**
     * Export data to a file and return the file path.
     */
    public function export(Builder $query, array $columns, array $formatters, array $options = []): string;

    /**
     * Export data and return as a downloadable response.
     */
    public function download(Builder $query, array $columns, array $formatters, string $filename, array $options = []): mixed;

    /**
     * Export data as a streamed response (memory-efficient).
     */
    public function stream(Builder $query, array $columns, array $formatters, string $filename, array $options = []): mixed;

    /**
     * Get the file extension for this exporter.
     */
    public function extension(): string;

    /**
     * Get the MIME type for this exporter.
     */
    public function mimeType(): string;
}
