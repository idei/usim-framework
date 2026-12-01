<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Eloquent;

/**
 * Normalized metadata for a single Eloquent model column (from DB schema or `$fillable`/`$casts` fallback).
 */
final readonly class EloquentColumnInfo
{
    public function __construct(
        public string $name,
        public string $typeName = 'varchar',
        public bool $nullable = true,
        public ?int $maxLength = null,
        public mixed $defaultValue = null,
        public bool $fromSchema = false,
    ) {}
}
