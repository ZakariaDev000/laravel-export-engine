<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine\Support;

class ColumnDefinition
{
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly ?string $relation = null,
        public readonly ?string $aggregate = null,
    ) {}

    /**
     * Parse a columns array into ColumnDefinition objects.
     *
     * Supports:
     * - ['name', 'email']  => key=name, label=Name
     * - ['name' => 'Nom']  => key=name, label=Nom
     * - ['orders.count' => 'Total'] => relation=orders, aggregate=count, label=Total
     * - ['orders.total_amount' => 'Montant'] => relation=orders, key=total_amount
     *
     * @return ColumnDefinition[]
     */
    public static function parse(array $columns): array
    {
        $definitions = [];

        foreach ($columns as $key => $value) {
            if (is_int($key)) {
                $definitions[] = self::fromString($value);
            } else {
                $definitions[] = self::fromKeyValue($key, $value);
            }
        }

        return $definitions;
    }

    private static function fromString(string $column): self
    {
        $label = str_replace('_', ' ', ucfirst($column));

        if (str_contains($column, '.')) {
            return self::parseDotNotation($column, $label);
        }

        return new self(key: $column, label: $label);
    }

    private static function fromKeyValue(string $key, string $label): self
    {
        if (str_contains($key, '.')) {
            return self::parseDotNotation($key, $label);
        }

        return new self(key: $key, label: $label);
    }

    private static function parseDotNotation(string $key, string $label): self
    {
        $parts = explode('.', $key);
        $aggregates = ['count', 'sum', 'avg', 'min', 'max'];

        if (count($parts) === 2 && in_array($parts[1], $aggregates)) {
            return new self(
                key: $key,
                label: $label,
                relation: $parts[0],
                aggregate: $parts[1],
            );
        }

        return new self(
            key: $key,
            label: $label,
            relation: $parts[0],
        );
    }

    /**
     * Resolve the value from a model instance.
     */
    public function resolve(mixed $model): mixed
    {
        if ($this->aggregate) {
            return $this->resolveAggregate($model);
        }

        if ($this->relation) {
            return $this->resolveRelation($model);
        }

        return data_get($model, $this->key);
    }

    private function resolveAggregate(mixed $model): mixed
    {
        $relation = $model->{$this->relation};

        if ($relation === null) {
            return 0;
        }

        return match ($this->aggregate) {
            'count' => is_countable($relation) ? count($relation) : 0,
            'sum' => collect($relation)->sum(),
            'avg' => collect($relation)->avg(),
            'min' => collect($relation)->min(),
            'max' => collect($relation)->max(),
            default => 0,
        };
    }

    private function resolveRelation(mixed $model): mixed
    {
        return data_get($model, $this->key);
    }
}
