<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine\Contracts;

interface FormatterInterface
{
    /**
     * Format a value for export.
     */
    public function format(mixed $value, array $options = []): string;
}
