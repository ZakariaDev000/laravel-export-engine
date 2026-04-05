<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine\Formatters;

use ZakariaDev\ExportEngine\Contracts\FormatterInterface;

class CurrencyFormatter implements FormatterInterface
{
    public function format(mixed $value, array $options = []): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $currency = $options['currency'] ?? 'USD';
        $decimals = $options['decimals'] ?? 2;
        $decimalSeparator = $options['decimal_separator'] ?? '.';
        $thousandsSeparator = $options['thousands_separator'] ?? ',';
        $position = $options['position'] ?? 'after';

        $formatted = number_format((float) $value, $decimals, $decimalSeparator, $thousandsSeparator);

        return $position === 'before'
            ? "{$currency} {$formatted}"
            : "{$formatted} {$currency}";
    }
}
