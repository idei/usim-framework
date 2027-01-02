<?php

declare(strict_types=1);

namespace Idei\Usim\Design\Map;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Builds the relational Data Model (ERD) metadata (`tables` + `relations`) for the
 * USIM Architecture Map (`/design` -> Data Model perspective).
 *
 * Combines live database schema introspection (`Schema::getColumns`, `getIndexes`, `getForeignKeys`)
 * with Eloquent Model AST metadata (`$fillable`, `casts()`, `belongsTo`/`hasMany`/`hasOne`/`belongsToMany`)
 * so unmigrated models and pivot tables are also represented cleanly.
 *
 * @phpstan-type ModelAstInfo array{
 *     table: string,
 *     connection: string,
 *     model: string,
 *     file: string,
 *     relative_file: string,
 *     line: int,
 *     origin: string,
 *     relative_path: string,
 *     folder: string,
 *     fillable: list<string>,
 *     casts: array<string, string>,
 *     relations: list<array{kind: string, method: string, target_fqcn: ?string, arg1: ?string, line: int}>
 * }
 * @phpstan-type ErdColumn array{
 *     name: string,
 *     type: string,
 *     nullable: bool,
 *     pk: bool,
 *     fk: bool,
 *     fk_table: ?string,
 *     unique: bool,
 *     index: bool,
 *     default: ?string,
 *     cast: ?string
 * }
 * @phpstan-type ErdTable array{
 *     id: string,
 *     table: string,
 *     model_fqcn: ?string,
 *     model_name: ?string,
 *     folder: string,
 *     origin: string,
 *     connection: string,
 *     file: string,
 *     relative_file: string,
 *     line: int,
 *     migrated: bool,
 *     is_pivot: bool,
 *     is_system: bool,
 *     columns: list<ErdColumn>
 * }
 * @phpstan-type ErdRelation array{
 *     id: string,
 *     from: string,
 *     to: string,
 *     kind: string,
 *     cardinality_from: string,
 *     cardinality_to: string,
 *     label: string,
 *     column: ?string,
 *     pivot_table: ?string,
 *     on_delete: ?string,
 *     source: string
 * }
 */
final class DesignDataModelExtractor
{
    /** @var list<string> */
    private const SYSTEM_TABLES = [
        'migrations',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'sessions',
        'password_reset_tokens',
        'personal_access_tokens',
    ];

    /**
     * @param  array<string, ModelAstInfo>  $modelsByFqcn
     * @return array{tables: list<ErdTable>, relations: list<ErdRelation>}
     */
    public function extract(array $modelsByFqcn, bool $introspectLiveDb = true): array
    {
        /** @var array<string, array{fqcn: string, info: ModelAstInfo}> $modelByTable */
        $modelByTable = [];
        foreach ($modelsByFqcn as $fqcn => $info) {
            if ($this->isTestingFolder($info['folder'])) {
                continue;
            }
            // Prefer app models over vendor models if both map to the same table (e.g. users)
            if (! isset($modelByTable[$info['table']]) || $info['origin'] === 'app') {
                $modelByTable[$info['table']] = ['fqcn' => $fqcn, 'info' => $info];
            }
        }

        /** @var array<string, ErdTable> $tablesByName */
        $tablesByName = [];
        /** @var array<string, ErdRelation> $relationsById */
        $relationsById = [];
        /** @var array<string, true> $fkSignatureSet */
        $fkSignatureSet = [];

        // 1. Introspect live DB tables when running in real app context
        if ($introspectLiveDb) {
            $this->introspectLiveDatabase($modelByTable, $tablesByName, $relationsById, $fkSignatureSet);
        }

        // 2. Ensure every discovered Eloquent Model appears (even if not yet migrated)
        foreach ($modelByTable as $tableName => $entry) {
            $modelFqcn = $entry['fqcn'];
            $info = $entry['info'];

            if (! isset($tablesByName[$tableName])) {
                $tablesByName[$tableName] = [
                    'id' => "table:{$tableName}",
                    'table' => $tableName,
                    'model_fqcn' => $modelFqcn,
                    'model_name' => $info['model'],
                    'folder' => $info['folder'],
                    'origin' => $info['origin'],
                    'connection' => $info['connection'],
                    'file' => $info['file'],
                    'relative_file' => $info['relative_file'],
                    'line' => $info['line'],
                    'migrated' => false,
                    'is_pivot' => false,
                    'is_system' => in_array($tableName, self::SYSTEM_TABLES, true),
                    'columns' => $this->synthesizeColumnsFromModel($info),
                ];
            } else {
                // Attach cast metadata from Model onto live DB columns
                foreach ($tablesByName[$tableName]['columns'] as &$col) {
                    if (isset($info['casts'][$col['name']])) {
                        $col['cast'] = $info['casts'][$col['name']];
                    }
                }
                unset($col);
            }
        }

        // 3. Add Eloquent AST relationships (for unmigrated tables, SQLite without FKs, or M:N pivot detection)
        foreach ($modelByTable as $sourceTable => $entry) {
            $info = $entry['info'];
            foreach ($info['relations'] as $rel) {
                $targetFqcn = $rel['target_fqcn'];
                if ($targetFqcn === null || $targetFqcn === '') {
                    continue;
                }

                $targetTable = isset($modelsByFqcn[$targetFqcn])
                    ? $modelsByFqcn[$targetFqcn]['table']
                    : Str::snake(Str::pluralStudly(class_basename($targetFqcn)));

                if ($rel['kind'] === 'belongs_to') {
                    $fkCol = $rel['arg1'] !== null && $rel['arg1'] !== ''
                        ? $rel['arg1']
                        : Str::snake($rel['method']).'_id';

                    $sig = strtolower("{$sourceTable}|{$fkCol}|{$targetTable}");
                    if (isset($fkSignatureSet[$sig])) {
                        continue;
                    }
                    $fkSignatureSet[$sig] = true;

                    // Mark FK column on source table if present
                    if (isset($tablesByName[$sourceTable])) {
                        $foundCol = false;
                        foreach ($tablesByName[$sourceTable]['columns'] as &$col) {
                            if ($col['name'] === $fkCol) {
                                $col['fk'] = true;
                                $col['fk_table'] = $targetTable;
                                $foundCol = true;
                                break;
                            }
                        }
                        unset($col);
                        if (! $foundCol && ! $tablesByName[$sourceTable]['migrated']) {
                            $tablesByName[$sourceTable]['columns'][] = [
                                'name' => $fkCol,
                                'type' => 'bigint',
                                'nullable' => true,
                                'pk' => false,
                                'fk' => true,
                                'fk_table' => $targetTable,
                                'unique' => false,
                                'index' => true,
                                'default' => null,
                                'cast' => null,
                            ];
                        }
                    }

                    $relId = "erd:{$sourceTable}-->{$targetTable}:{$fkCol}";
                    $relationsById[$relId] = [
                        'id' => $relId,
                        'from' => "table:{$sourceTable}",
                        'to' => "table:{$targetTable}",
                        'kind' => 'many_to_one',
                        'cardinality_from' => 'N',
                        'cardinality_to' => '1',
                        'label' => "{$fkCol} → id",
                        'column' => $fkCol,
                        'pivot_table' => null,
                        'on_delete' => null,
                        'source' => 'eloquent',
                    ];
                } elseif ($rel['kind'] === 'belongs_to_many') {
                    $pivotTable = $rel['arg1'] !== null && $rel['arg1'] !== ''
                        ? $rel['arg1']
                        : $this->inferPivotTableName($info['model'], class_basename($targetFqcn));

                    if (isset($tablesByName[$pivotTable])) {
                        $tablesByName[$pivotTable]['is_pivot'] = true;
                    } else {
                        $localFk = Str::snake($info['model']).'_id';
                        $relatedFk = Str::snake(class_basename($targetFqcn)).'_id';
                        $tablesByName[$pivotTable] = [
                            'id' => "table:{$pivotTable}",
                            'table' => $pivotTable,
                            'model_fqcn' => null,
                            'model_name' => null,
                            'folder' => $info['folder'],
                            'origin' => $info['origin'],
                            'connection' => $info['connection'],
                            'file' => $info['file'],
                            'relative_file' => $info['relative_file'],
                            'line' => $rel['line'],
                            'migrated' => false,
                            'is_pivot' => true,
                            'is_system' => false,
                            'columns' => [
                                [
                                    'name' => $localFk,
                                    'type' => 'bigint',
                                    'nullable' => false,
                                    'pk' => true,
                                    'fk' => true,
                                    'fk_table' => $sourceTable,
                                    'unique' => false,
                                    'index' => true,
                                    'default' => null,
                                    'cast' => null,
                                ],
                                [
                                    'name' => $relatedFk,
                                    'type' => 'bigint',
                                    'nullable' => false,
                                    'pk' => true,
                                    'fk' => true,
                                    'fk_table' => $targetTable,
                                    'unique' => false,
                                    'index' => true,
                                    'default' => null,
                                    'cast' => null,
                                ],
                            ],
                        ];
                    }

                    // Ensure pivot links to both endpoints if no live FK already covers them
                    $pairKey = [$sourceTable, $targetTable];
                    sort($pairKey);
                    $mnId = "erd:mn:{$pairKey[0]}<-->{$pairKey[1]}:{$pivotTable}";
                    $hasLivePivotFks = isset($fkSignatureSet[strtolower("{$pivotTable}|".Str::snake($info['model'])."_id|{$sourceTable}")])
                        || $this->tableHasForeignKeyTo($relationsById, $pivotTable, $sourceTable);

                    if (! $hasLivePivotFks && ! isset($relationsById[$mnId])) {
                        $relationsById[$mnId] = [
                            'id' => $mnId,
                            'from' => "table:{$sourceTable}",
                            'to' => "table:{$targetTable}",
                            'kind' => 'many_to_many',
                            'cardinality_from' => 'N',
                            'cardinality_to' => 'M',
                            'label' => "{$rel['method']} ({$pivotTable})",
                            'column' => null,
                            'pivot_table' => $pivotTable,
                            'on_delete' => null,
                            'source' => 'eloquent',
                        ];
                    }
                } elseif ($rel['kind'] === 'has_one') {
                    $fkCol = $rel['arg1'] !== null && $rel['arg1'] !== ''
                        ? $rel['arg1']
                        : Str::snake($info['model']).'_id';
                    $sig = strtolower("{$targetTable}|{$fkCol}|{$sourceTable}");
                    if (! isset($fkSignatureSet[$sig]) && isset($tablesByName[$targetTable])) {
                        $fkSignatureSet[$sig] = true;
                        $relId = "erd:{$sourceTable}-->{$targetTable}:has_one:{$rel['method']}";
                        $relationsById[$relId] = [
                            'id' => $relId,
                            'from' => "table:{$sourceTable}",
                            'to' => "table:{$targetTable}",
                            'kind' => 'one_to_one',
                            'cardinality_from' => '1',
                            'cardinality_to' => '0..1',
                            'label' => "{$rel['method']} ({$fkCol})",
                            'column' => $fkCol,
                            'pivot_table' => null,
                            'on_delete' => null,
                            'source' => 'eloquent',
                        ];
                    }
                }
            }
        }

        // 4. Mark any live table with >=2 FKs and no model and <=4 columns as a pivot table
        foreach ($tablesByName as &$tbl) {
            if ($tbl['model_fqcn'] === null && ! $tbl['is_system'] && ! $tbl['is_pivot']) {
                $fkCount = count(array_filter($tbl['columns'], static fn (array $c): bool => $c['fk']));
                if ($fkCount >= 2 && count($tbl['columns']) <= 5) {
                    $tbl['is_pivot'] = true;
                }
            }
        }
        unset($tbl);

        // Filter relations to endpoints that actually exist in tablesByName
        $validRelations = array_values(array_filter(
            $relationsById,
            static function (array $rel) use ($tablesByName): bool {
                $fromTbl = str_starts_with($rel['from'], 'table:') ? substr($rel['from'], 6) : $rel['from'];
                $toTbl = str_starts_with($rel['to'], 'table:') ? substr($rel['to'], 6) : $rel['to'];

                return isset($tablesByName[$fromTbl], $tablesByName[$toTbl]) && $fromTbl !== $toTbl;
            },
        ));

        $tables = array_values($tablesByName);
        usort($tables, static function (array $a, array $b): int {
            if ($a['is_system'] !== $b['is_system']) {
                return $a['is_system'] ? 1 : -1;
            }
            if ($a['folder'] !== $b['folder']) {
                return strnatcasecmp($a['folder'], $b['folder']);
            }

            return strnatcasecmp($a['table'], $b['table']);
        });

        return [
            'tables' => $tables,
            'relations' => $validRelations,
        ];
    }

    /**
     * @param  array<string, array{fqcn: string, info: ModelAstInfo}>  $modelByTable
     * @param  array<string, ErdTable>  $tablesByName
     * @param  array<string, ErdRelation>  $relationsById
     * @param  array<string, true>  $fkSignatureSet
     */
    private function introspectLiveDatabase(
        array $modelByTable,
        array &$tablesByName,
        array &$relationsById,
        array &$fkSignatureSet,
    ): void {
        try {
            /** @var list<string> $liveTables */
            $liveTables = Schema::getTableListing(schemaQualified: false);
        } catch (\Throwable) {
            return;
        }

        foreach ($liveTables as $tableName) {
            if (! is_string($tableName) || $tableName === '' || str_starts_with($tableName, 'sqlite_')) {
                continue;
            }

            $isSystem = in_array($tableName, self::SYSTEM_TABLES, true);
            $matched = $modelByTable[$tableName] ?? null;

            $pkCols = [];
            $uniqueCols = [];
            $indexCols = [];
            $fkByCol = [];

            try {
                foreach (Schema::getIndexes($tableName) as $idx) {
                    $cols = $idx['columns'];
                    if (! empty($idx['primary'])) {
                        foreach ($cols as $c) {
                            $pkCols[$c] = true;
                        }
                    } elseif (! empty($idx['unique']) && count($cols) === 1) {
                        $uniqueCols[$cols[0]] = true;
                    } else {
                        foreach ($cols as $c) {
                            $indexCols[$c] = true;
                        }
                    }
                }
            } catch (\Throwable) {
                // ignore
            }

            try {
                foreach (Schema::getForeignKeys($tableName) as $fk) {
                    $cols = is_array($fk['columns'] ?? null) ? $fk['columns'] : [];
                    $foreignTable = is_string($fk['foreign_table'] ?? null) ? $fk['foreign_table'] : '';
                    $foreignCols = is_array($fk['foreign_columns'] ?? null) ? $fk['foreign_columns'] : ['id'];
                    $onDelete = is_string($fk['on_delete'] ?? null) ? $fk['on_delete'] : null;

                    if ($cols === [] || ! is_string($cols[0]) || $foreignTable === '') {
                        continue;
                    }
                    $localCol = $cols[0];
                    $targetCol = is_string($foreignCols[0] ?? null) ? $foreignCols[0] : 'id';
                    $fkByCol[$localCol] = $foreignTable;

                    $sig = strtolower("{$tableName}|{$localCol}|{$foreignTable}");
                    $fkSignatureSet[$sig] = true;

                    $isOneToOne = isset($uniqueCols[$localCol]);
                    $relId = "erd:{$tableName}-->{$foreignTable}:{$localCol}";
                    $relationsById[$relId] = [
                        'id' => $relId,
                        'from' => "table:{$tableName}",
                        'to' => "table:{$foreignTable}",
                        'kind' => $isOneToOne ? 'one_to_one' : 'many_to_one',
                        'cardinality_from' => $isOneToOne ? '1' : 'N',
                        'cardinality_to' => '1',
                        'label' => "{$localCol} → {$targetCol}",
                        'column' => $localCol,
                        'pivot_table' => null,
                        'on_delete' => $onDelete,
                        'source' => 'foreign_key',
                    ];
                }
            } catch (\Throwable) {
                // ignore
            }

            $columns = [];
            try {
                foreach (Schema::getColumns($tableName) as $rawCol) {
                    $colName = is_string($rawCol['name'] ?? null) ? $rawCol['name'] : '';
                    if ($colName === '') {
                        continue;
                    }
                    $rawType = is_string($rawCol['type'] ?? null) && $rawCol['type'] !== ''
                        ? $rawCol['type']
                        : (is_string($rawCol['type_name'] ?? null) ? $rawCol['type_name'] : 'string');

                    $defaultVal = $rawCol['default'] ?? null;
                    $columns[] = [
                        'name' => $colName,
                        'type' => $rawType,
                        'nullable' => (bool) ($rawCol['nullable'] ?? false),
                        'pk' => isset($pkCols[$colName]) || ($colName === 'id' && ! empty($rawCol['auto_increment'])),
                        'fk' => isset($fkByCol[$colName]),
                        'fk_table' => $fkByCol[$colName] ?? null,
                        'unique' => isset($uniqueCols[$colName]),
                        'index' => isset($indexCols[$colName]),
                        'default' => is_scalar($defaultVal) ? (string) $defaultVal : null,
                        'cast' => $matched !== null ? ($matched['info']['casts'][$colName] ?? null) : null,
                    ];
                }
            } catch (\Throwable) {
                // ignore
            }

            $origin = $matched !== null
                ? $matched['info']['origin']
                : ($isSystem ? 'system' : (str_starts_with($tableName, 'usim_') ? 'vendor' : 'app'));

            $tablesByName[$tableName] = [
                'id' => "table:{$tableName}",
                'table' => $tableName,
                'model_fqcn' => $matched !== null ? $matched['fqcn'] : null,
                'model_name' => $matched !== null ? $matched['info']['model'] : null,
                'folder' => $matched !== null ? $matched['info']['folder'] : ($origin === 'vendor' ? 'USIM' : ''),
                'origin' => $origin,
                'connection' => $matched !== null ? $matched['info']['connection'] : 'default',
                'file' => $matched !== null ? $matched['info']['file'] : '',
                'relative_file' => $matched !== null ? $matched['info']['relative_file'] : "db:{$tableName}",
                'line' => $matched !== null ? $matched['info']['line'] : 1,
                'migrated' => true,
                'is_pivot' => false,
                'is_system' => $isSystem,
                'columns' => $columns,
            ];
        }
    }

    /**
     * @param  ModelAstInfo  $info
     * @return list<ErdColumn>
     */
    private function synthesizeColumnsFromModel(array $info): array
    {
        $columns = [
            [
                'name' => 'id',
                'type' => 'bigint',
                'nullable' => false,
                'pk' => true,
                'fk' => false,
                'fk_table' => null,
                'unique' => false,
                'index' => false,
                'default' => null,
                'cast' => null,
            ],
        ];

        $colNames = array_values(array_unique(array_merge($info['fillable'], array_keys($info['casts']))));
        foreach ($colNames as $colName) {
            if ($colName === 'id' || $colName === 'created_at' || $colName === 'updated_at') {
                continue;
            }
            $cast = $info['casts'][$colName] ?? null;
            $inferredType = match ($cast) {
                'boolean', 'bool' => 'boolean',
                'integer', 'int' => 'integer',
                'float', 'double', 'decimal' => 'decimal',
                'date' => 'date',
                'datetime', 'immutable_datetime' => 'datetime',
                'array', 'json' => 'json',
                default => str_ends_with($colName, '_id') ? 'bigint' : 'varchar',
            };
            $columns[] = [
                'name' => $colName,
                'type' => $inferredType,
                'nullable' => false,
                'pk' => false,
                'fk' => str_ends_with($colName, '_id'),
                'fk_table' => null,
                'unique' => false,
                'index' => str_ends_with($colName, '_id'),
                'default' => null,
                'cast' => $cast,
            ];
        }

        return $columns;
    }

    /**
     * @param  array<string, ErdRelation>  $relationsById
     */
    private function tableHasForeignKeyTo(array $relationsById, string $fromTable, string $toTable): bool
    {
        foreach ($relationsById as $rel) {
            if ($rel['from'] === "table:{$fromTable}" && $rel['to'] === "table:{$toTable}") {
                return true;
            }
        }

        return false;
    }

    private function inferPivotTableName(string $firstModel, string $secondModel): string
    {
        $parts = [
            Str::snake($firstModel),
            Str::snake($secondModel),
        ];
        sort($parts);

        return implode('_', $parts);
    }

    private function isTestingFolder(string $folder): bool
    {
        $lower = strtolower(trim($folder, '/'));

        return $lower === 'testing' || str_starts_with($lower, 'testing/');
    }
}
