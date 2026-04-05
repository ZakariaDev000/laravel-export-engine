<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine\Traits;

use ZakariaDev\ExportEngine\ExportBuilder;

/**
 * Add to any Eloquent model to enable export capabilities.
 *
 * Define $exportable and $exportFormatters on the model:
 *
 *     protected array $exportable = ['id', 'name', 'email', 'created_at'];
 *     protected array $exportFormatters = [
 *         'created_at' => ['date', ['format' => 'd/m/Y']],
 *     ];
 */
trait Exportable
{
    /**
     * Start an export builder for this model.
     */
    public static function export(): ExportBuilder
    {
        return app(ExportBuilder::class)->from(static::class);
    }

    /**
     * Get the exportable columns defined on the model.
     */
    public function getExportableColumns(): array
    {
        return $this->exportable ?? [];
    }

    /**
     * Get the export formatters defined on the model.
     */
    public function getExportFormatters(): array
    {
        return $this->exportFormatters ?? [];
    }
}
