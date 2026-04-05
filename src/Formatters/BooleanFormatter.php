<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine\Formatters;

use ZakariaDev\ExportEngine\Contracts\FormatterInterface;

class BooleanFormatter implements FormatterInterface
{
    public function format(mixed $value, array $options = []): string
    {
        $trueLabel = $options['true'] ?? 'Yes';
        $falseLabel = $options['false'] ?? 'No';

        return $value ? $trueLabel : $falseLabel;
    }
}
