<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Eloquent;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;

/**
 * Resolves Eloquent model casts (including `BackedEnum`, booleans, numbers, dates, and datetimes)
 * into canonical USIM widget & PHP type hints.
 */
final class ModelCastResolver
{
    /**
     * Inspect a column's Eloquent cast definition, if declared.
     *
     * @return array{widget: string, phpType: 'string'|'int'|'float'|'bool', enumFqcn: ?class-string<BackedEnum>}|null
     */
    public function resolve(Model $model, string $column): ?array
    {
        $casts = $model->getCasts();
        if (! isset($casts[$column]) || ! is_string($casts[$column])) {
            return null;
        }

        $rawCast = trim($casts[$column]);
        if ($rawCast === '') {
            return null;
        }

        if (enum_exists($rawCast) && is_subclass_of($rawCast, BackedEnum::class)) {
            return [
                'widget' => 'enum',
                'phpType' => 'string',
                'enumFqcn' => $rawCast,
            ];
        }

        $baseCast = strtolower(explode(':', $rawCast, 2)[0]);

        return match ($baseCast) {
            'bool', 'boolean' => [
                'widget' => 'checkbox',
                'phpType' => 'bool',
                'enumFqcn' => null,
            ],
            'int', 'integer', 'timestamp' => [
                'widget' => 'number',
                'phpType' => 'int',
                'enumFqcn' => null,
            ],
            'real', 'float', 'double', 'decimal' => [
                'widget' => 'number',
                'phpType' => 'float',
                'enumFqcn' => null,
            ],
            'date', 'immutable_date' => [
                'widget' => 'date',
                'phpType' => 'string',
                'enumFqcn' => null,
            ],
            'datetime', 'immutable_datetime', 'custom_datetime', 'immutable_custom_datetime' => [
                'widget' => 'datetime',
                'phpType' => 'string',
                'enumFqcn' => null,
            ],
            default => null,
        };
    }

    /**
     * Infer widget and PHP type from a raw database column type when no Eloquent cast is present.
     *
     * @return array{widget: string, phpType: 'string'|'int'|'float'|'bool'}
     */
    public function resolveFromDatabaseType(string $typeName): array
    {
        $normalized = strtolower(trim($typeName));

        return match (true) {
            in_array($normalized, ['bool', 'boolean', 'tinyint'], true) => ['widget' => 'checkbox', 'phpType' => 'bool'],
            in_array($normalized, ['int', 'integer', 'bigint', 'smallint', 'mediumint', 'int2', 'int4', 'int8'], true) => ['widget' => 'number', 'phpType' => 'int'],
            in_array($normalized, ['float', 'double', 'real', 'decimal', 'numeric', 'float4', 'float8'], true) => ['widget' => 'number', 'phpType' => 'float'],
            $normalized === 'date' => ['widget' => 'date', 'phpType' => 'string'],
            in_array($normalized, ['datetime', 'timestamp', 'timestamptz', 'datetimetz'], true) => ['widget' => 'datetime', 'phpType' => 'string'],
            in_array($normalized, ['time', 'timetz'], true) => ['widget' => 'time', 'phpType' => 'string'],
            in_array($normalized, ['text', 'mediumtext', 'longtext', 'clob', 'json', 'jsonb'], true) => ['widget' => 'textarea', 'phpType' => 'string'],
            default => ['widget' => 'text', 'phpType' => 'string'],
        };
    }
}
