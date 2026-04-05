<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine\Formatters;

use Carbon\Carbon;
use ZakariaDev\ExportEngine\Contracts\FormatterInterface;

class DateFormatter implements FormatterInterface
{
    public function format(mixed $value, array $options = []): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $format = $options['format'] ?? 'Y-m-d';
        $timezone = $options['timezone'] ?? null;

        try {
            $date = $value instanceof \DateTimeInterface
                ? Carbon::instance($value)
                : Carbon::parse($value);

            if ($timezone) {
                $date->setTimezone($timezone);
            }

            return $date->format($format);
        } catch (\Exception) {
            return (string) $value;
        }
    }
}
