<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine\Facades;

use Illuminate\Support\Facades\Facade;
use ZakariaDev\ExportEngine\ExportBuilder;

/**
 * @method static ExportBuilder from(string $modelClass)
 * @method static ExportBuilder query(\Illuminate\Database\Eloquent\Builder $query)
 *
 * @see ExportBuilder
 */
class Export extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ExportBuilder::class;
    }
}
