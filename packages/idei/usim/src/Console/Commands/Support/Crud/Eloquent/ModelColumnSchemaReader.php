<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Eloquent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Reads column metadata from an Eloquent model's database schema, falling back cleanly
 * to `$fillable` + `$casts` when the table is not migrated yet.
 */
final class ModelColumnSchemaReader
{
    /** @var list<string> */
    private const SYSTEM_COLUMNS = [
        'created_at',
        'updated_at',
        'deleted_at',
        'remember_token',
        'email_verified_at',
    ];

    /** @var list<string> */
    private const PREFERRED_LABEL_COLUMNS = [
        'name',
        'title',
        'label',
        'code',
        'sku',
        'email',
        'slug',
    ];

    /**
     * Read editable/display columns for the given model, omitting system & hidden columns.
     *
     * @return list<EloquentColumnInfo>
     */
    public function read(Model $model): array
    {
        $excluded = $this->excludedColumns($model);
        $schemaColumns = $this->readFromDatabaseSchema($model);

        if ($schemaColumns !== []) {
            return array_values(array_filter(
                $schemaColumns,
                static fn (EloquentColumnInfo $col): bool => ! in_array($col->name, $excluded, true),
            ));
        }

        return $this->readFromModelMetadataFallback($model, $excluded);
    }

    /**
     * Infer the most readable label column on a related model (used by auto-generated LookupServices).
     */
    public function inferLabelColumn(Model $model): string
    {
        $candidates = array_map(
            static fn (EloquentColumnInfo $col): string => $col->name,
            $this->read($model),
        );

        foreach (self::PREFERRED_LABEL_COLUMNS as $preferred) {
            if (in_array($preferred, $candidates, true)) {
                return $preferred;
            }
        }

        return $candidates[0] ?? $model->getKeyName();
    }

    /**
     * @return list<string>
     */
    private function excludedColumns(Model $model): array
    {
        $excluded = array_merge(
            [$model->getKeyName()],
            self::SYSTEM_COLUMNS,
            $model->getHidden(),
        );

        return array_values(array_unique(array_filter(
            $excluded,
            static fn (mixed $col): bool => is_string($col) && $col !== '',
        )));
    }

    /**
     * @return list<EloquentColumnInfo>
     */
    private function readFromDatabaseSchema(Model $model): array
    {
        try {
            $schema = Schema::connection($model->getConnectionName());
            $table = $model->getTable();
            if (! $schema->hasTable($table)) {
                return [];
            }

            $rawColumns = $schema->getColumns($table);
        } catch (Throwable) {
            return [];
        }

        $result = [];
        foreach ($rawColumns as $raw) {
            if (! is_array($raw) || ! isset($raw['name']) || ! is_string($raw['name']) || $raw['name'] === '') {
                continue;
            }

            $typeName = isset($raw['type_name']) && is_string($raw['type_name'])
                ? strtolower($raw['type_name'])
                : '';
            $fullType = isset($raw['type']) && is_string($raw['type'])
                ? strtolower($raw['type'])
                : $typeName;

            $result[] = new EloquentColumnInfo(
                name: $raw['name'],
                typeName: $typeName !== '' ? $typeName : $this->extractBaseType($fullType),
                nullable: (bool) ($raw['nullable'] ?? true),
                maxLength: $this->extractMaxLength($fullType),
                defaultValue: $raw['default'] ?? null,
                fromSchema: true,
            );
        }

        return $result;
    }

    /**
     * @param  list<string>  $excluded
     * @return list<EloquentColumnInfo>
     */
    private function readFromModelMetadataFallback(Model $model, array $excluded): array
    {
        $names = array_values(array_unique(array_merge(
            $model->getFillable(),
            array_keys($model->getCasts()),
        )));

        $result = [];
        foreach ($names as $name) {
            if (! is_string($name) || $name === '' || in_array($name, $excluded, true)) {
                continue;
            }

            $result[] = new EloquentColumnInfo(
                name: $name,
                typeName: 'varchar',
                nullable: false,
                maxLength: null,
                defaultValue: null,
                fromSchema: false,
            );
        }

        return $result;
    }

    private function extractBaseType(string $fullType): string
    {
        if (preg_match('/^([a-z0-9_]+)/', trim($fullType), $matches) === 1) {
            return $matches[1];
        }

        return 'varchar';
    }

    private function extractMaxLength(string $fullType): ?int
    {
        if (preg_match('/(?:varchar|char|character varying)\s*\(\s*(\d+)\s*\)/i', $fullType, $matches) === 1) {
            $len = (int) $matches[1];

            return $len > 0 ? $len : null;
        }

        return null;
    }
}
