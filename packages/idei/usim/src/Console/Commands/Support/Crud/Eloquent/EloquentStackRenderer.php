<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Eloquent;

use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\CrudWidgetRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * Builds PHPStan Level 9-clean placeholder replacements for `model.php.stub`,
 * `migration.php.stub`, and `seeder.php.stub` when scaffolding `--with-stack=eloquent`.
 *
 * Also enriches `CrudFieldDescriptor` lists with database column and relation metadata
 * so `EloquentRepositoryRenderer` works identically for freshly scaffolded models.
 */
final class EloquentStackRenderer
{
    private readonly CrudWidgetRegistry $widgets;

    private readonly ModelColumnSchemaReader $columnReader;

    public function __construct(
        ?CrudWidgetRegistry $widgets = null,
        ?ModelColumnSchemaReader $columnReader = null,
    ) {
        $this->widgets = $widgets ?? CrudWidgetRegistry::withDefaults();
        $this->columnReader = $columnReader ?? new ModelColumnSchemaReader;
    }

    /**
     * Enrich parsed `--fields` descriptors with DB column & Eloquent relation metadata
     * and build a synthetic `EloquentInspectionResult` for `EloquentRepositoryRenderer`.
     *
     * @param  class-string<Model>  $modelFqcn
     * @param  list<CrudFieldDescriptor>  $fields
     * @return array{
     *     fields: list<CrudFieldDescriptor>,
     *     inspection: EloquentInspectionResult,
     *     belongsToMeta: list<array{
     *         field: CrudFieldDescriptor,
     *         methodName: string,
     *         column: string,
     *         relatedModelFqcn: string,
     *         relatedModelShort: string,
     *         relatedTable: string,
     *         varName: string,
     *     }>,
     *     belongsToManyMeta: list<array{
     *         field: CrudFieldDescriptor,
     *         methodName: string,
     *         relatedModelFqcn: string,
     *         relatedModelShort: string,
     *         relatedTable: string,
     *         pivotTable: string,
     *         localFk: string,
     *         relatedFk: string,
     *         varName: string,
     *     }>
     * }
     */
    public function prepareEloquentMetadata(
        string $modelFqcn,
        string $entityShort,
        string $table,
        array $fields,
        string $defaultModelsNamespace = 'App\\Models',
    ): array {
        $enrichedFields = [];
        $belongsToMeta = [];
        $belongsToManyMeta = [];
        $belongsToRelations = [];
        $belongsToManyRelations = [];

        foreach ($fields as $field) {
            if ($field->widget === 'belongs_to') {
                $related = $this->resolveRelatedModelFromService($field->relatedServiceFqcn, $field->snakeName, $defaultModelsNamespace);
                $methodName = $this->inferBelongsToMethodName($field->snakeName);
                $extra = array_merge($field->extra, [
                    'column' => $field->snakeName,
                    'relation_method' => $methodName,
                ]);
                $enriched = $this->cloneWithExtra($field, $extra);
                $enrichedFields[] = $enriched;

                $belongsToMeta[] = [
                    'field' => $enriched,
                    'methodName' => $methodName,
                    'column' => $field->snakeName,
                    'relatedModelFqcn' => $related['fqcn'],
                    'relatedModelShort' => $related['short'],
                    'relatedTable' => $related['table'],
                    'varName' => Str::camel(Str::pluralStudly($related['short'])).'Ids',
                ];

                $lookupInfo = $this->buildLookupRelationInfoIfNeeded('belongs_to', $methodName, $field->snakeName, $related, $field->relatedServiceFqcn);
                if ($lookupInfo !== null) {
                    $belongsToRelations[] = $lookupInfo;
                }

                continue;
            }

            if ($field->widget === 'belongs_to_many') {
                $related = $this->resolveRelatedModelFromService($field->relatedServiceFqcn, $field->snakeName, $defaultModelsNamespace);
                $methodName = $this->inferBelongsToManyMethodName($field->snakeName);
                $pivotTable = $this->inferPivotTableName($entityShort, $related['short']);
                $localFk = Str::snake($entityShort).'_id';
                $relatedFk = Str::snake($related['short']).'_id';
                if ($localFk === $relatedFk) {
                    $relatedFk = 'related_'.$relatedFk;
                }

                $extra = array_merge($field->extra, [
                    'relation_method' => $methodName,
                    'related_key' => 'id',
                ]);
                $enriched = $this->cloneWithExtra($field, $extra);
                $enrichedFields[] = $enriched;

                $belongsToManyMeta[] = [
                    'field' => $enriched,
                    'methodName' => $methodName,
                    'relatedModelFqcn' => $related['fqcn'],
                    'relatedModelShort' => $related['short'],
                    'relatedTable' => $related['table'],
                    'pivotTable' => $pivotTable,
                    'localFk' => $localFk,
                    'relatedFk' => $relatedFk,
                    'varName' => Str::camel(Str::pluralStudly($related['short'])).'Ids',
                ];

                $lookupInfo = $this->buildLookupRelationInfoIfNeeded('belongs_to_many', $methodName, $field->snakeName, $related, $field->relatedServiceFqcn);
                if ($lookupInfo !== null) {
                    $belongsToManyRelations[] = $lookupInfo;
                }

                continue;
            }

            if ($field->isImage() || ! $field->isDisplayOnly()) {
                $extra = array_merge($field->extra, ['column' => $field->snakeName]);
                $enrichedFields[] = $this->cloneWithExtra($field, $extra);
            } else {
                $enrichedFields[] = $field;
            }
        }

        $inspection = new EloquentInspectionResult(
            modelFqcn: $modelFqcn,
            table: $table,
            primaryKey: 'id',
            fields: $enrichedFields,
            belongsToRelations: $belongsToRelations,
            belongsToManyRelations: $belongsToManyRelations,
        );

        return [
            'fields' => $enrichedFields,
            'inspection' => $inspection,
            'belongsToMeta' => $belongsToMeta,
            'belongsToManyMeta' => $belongsToManyMeta,
        ];
    }

    /**
     * Build placeholder replacements for `model.php.stub`.
     *
     * @param  list<CrudFieldDescriptor>  $fields
     * @param  list<array{field: CrudFieldDescriptor, methodName: string, column: string, relatedModelFqcn: string, relatedModelShort: string, relatedTable: string, varName: string}>  $belongsToMeta
     * @param  list<array{field: CrudFieldDescriptor, methodName: string, relatedModelFqcn: string, relatedModelShort: string, relatedTable: string, pivotTable: string, localFk: string, relatedFk: string, varName: string}>  $belongsToManyMeta
     * @return array<string, string>
     */
    public function buildModelReplacements(
        string $namespace,
        string $modelClass,
        string $table,
        array $fields,
        array $belongsToMeta,
        array $belongsToManyMeta,
    ): array {
        $imports = [];
        $fillableLines = [];
        $castLines = [];

        foreach ($fields as $field) {
            if ($field->widget === 'belongs_to_many') {
                continue;
            }

            if (! $field->isImage() && $field->isDisplayOnly()) {
                continue;
            }

            $fillableLines[] = "'{$field->snakeName}',";

            if ($field->isEnum() && $field->enumFqcn !== null) {
                $imports[] = $field->enumFqcn;
                $enumShort = class_basename($field->enumFqcn);
                $castLines[] = "'{$field->snakeName}' => {$enumShort}::class,";
            } elseif ($field->phpType === 'bool') {
                $castLines[] = "'{$field->snakeName}' => 'boolean',";
            } elseif ($field->phpType === 'int') {
                $castLines[] = "'{$field->snakeName}' => 'integer',";
            } elseif ($field->phpType === 'float') {
                $castLines[] = "'{$field->snakeName}' => 'float',";
            } elseif ($field->widget === 'date') {
                $castLines[] = "'{$field->snakeName}' => 'date',";
            } elseif ($field->widget === 'datetime') {
                $castLines[] = "'{$field->snakeName}' => 'datetime',";
            }
        }

        $relationBlocks = [];
        foreach ($belongsToMeta as $rel) {
            $imports[] = BelongsTo::class;
            if (! $this->isSameNamespace($namespace, $rel['relatedModelFqcn'])) {
                $imports[] = $rel['relatedModelFqcn'];
            }
            $relShort = $rel['relatedModelShort'];
            $method = $rel['methodName'];
            $col = $rel['column'];

            $relationBlocks[] = <<<PHP
/**
 * @return BelongsTo<{$relShort}, \$this>
 */
public function {$method}(): BelongsTo
{
    return \$this->belongsTo({$relShort}::class, '{$col}');
}
PHP;
        }

        foreach ($belongsToManyMeta as $rel) {
            $imports[] = BelongsToMany::class;
            if (! $this->isSameNamespace($namespace, $rel['relatedModelFqcn'])) {
                $imports[] = $rel['relatedModelFqcn'];
            }
            $relShort = $rel['relatedModelShort'];
            $method = $rel['methodName'];
            $pivot = $rel['pivotTable'];
            $localFk = $rel['localFk'];
            $relatedFk = $rel['relatedFk'];

            $relationBlocks[] = <<<PHP
/**
 * @return BelongsToMany<{$relShort}, \$this>
 */
public function {$method}(): BelongsToMany
{
    return \$this->belongsToMany({$relShort}::class, '{$pivot}', '{$localFk}', '{$relatedFk}');
}
PHP;
        }

        $castsMethod = '';
        if ($castLines !== []) {
            $castsBody = implode("\n        ", $castLines);
            $castsMethod = <<<PHP

/**
 * @return array<string, string>
 */
protected function casts(): array
{
    return [
        {$castsBody}
    ];
}
PHP;
        }

        $relationsBody = $relationBlocks !== []
            ? "\n".implode("\n\n", $relationBlocks)
            : '';

        $imports = array_values(array_unique($imports));
        sort($imports);
        $importsBlock = $imports !== []
            ? implode("\n", array_map(static fn (string $fqcn): string => "use {$fqcn};", $imports))
            : '';

        return [
            'namespace' => $namespace,
            'class' => $modelClass,
            'table' => $table,
            'imports' => $importsBlock,
            'fillable_body' => implode("\n", $fillableLines),
            'casts_method' => $castsMethod,
            'relations_body' => $relationsBody,
        ];
    }

    /**
     * Build placeholder replacements for `migration.php.stub`.
     *
     * @param  list<CrudFieldDescriptor>  $fields
     * @param  list<array{field: CrudFieldDescriptor, methodName: string, column: string, relatedModelFqcn: string, relatedModelShort: string, relatedTable: string, varName: string}>  $belongsToMeta
     * @param  list<array{field: CrudFieldDescriptor, methodName: string, relatedModelFqcn: string, relatedModelShort: string, relatedTable: string, pivotTable: string, localFk: string, relatedFk: string, varName: string}>  $belongsToManyMeta
     * @return array<string, string>
     */
    public function buildMigrationReplacements(
        string $table,
        array $fields,
        array $belongsToMeta,
        array $belongsToManyMeta,
    ): array {
        $belongsToByCol = [];
        foreach ($belongsToMeta as $rel) {
            $belongsToByCol[$rel['column']] = $rel;
        }

        $columnLines = [];
        foreach ($fields as $field) {
            if ($field->widget === 'belongs_to_many') {
                continue;
            }

            if (! $field->isImage() && $field->isDisplayOnly()) {
                continue;
            }

            if (isset($belongsToByCol[$field->snakeName])) {
                $rel = $belongsToByCol[$field->snakeName];
                $col = $rel['column'];
                $relatedTable = $rel['relatedTable'];
                if ($field->nullable) {
                    $columnLines[] = "\$table->foreignId('{$col}')->nullable()->constrained('{$relatedTable}')->nullOnDelete();";
                } else {
                    $columnLines[] = "\$table->foreignId('{$col}')->constrained('{$relatedTable}')->cascadeOnDelete();";
                }

                continue;
            }

            $columnLines[] = $this->schemaColumnExpression($field).';';
        }

        $pivotUpBlocks = [];
        $pivotDownLines = [];
        foreach ($belongsToManyMeta as $rel) {
            $pivot = $rel['pivotTable'];
            $localFk = $rel['localFk'];
            $relatedFk = $rel['relatedFk'];
            $relatedTable = $rel['relatedTable'];

            $pivotUpBlocks[] = <<<PHP

if (! Schema::hasTable('{$pivot}')) {
    Schema::create('{$pivot}', function (Blueprint \$table): void {
        \$table->foreignId('{$localFk}')->constrained('{$table}')->cascadeOnDelete();
        \$table->foreignId('{$relatedFk}')->constrained('{$relatedTable}')->cascadeOnDelete();
        \$table->primary(['{$localFk}', '{$relatedFk}']);
    });
}
PHP;
            $pivotDownLines[] = "Schema::dropIfExists('{$pivot}');";
        }

        return [
            'table' => $table,
            'columns_body' => implode("\n", $columnLines),
            'pivot_up_body' => $pivotUpBlocks !== [] ? implode("\n", $pivotUpBlocks) : '',
            'pivot_down_body' => $pivotDownLines !== [] ? implode("\n", array_reverse($pivotDownLines)) : '',
        ];
    }

    /**
     * Build placeholder replacements for `seeder.php.stub`.
     *
     * @param  class-string<Model>  $modelFqcn
     * @param  list<CrudFieldDescriptor>  $fields
     * @param  list<array{field: CrudFieldDescriptor, methodName: string, column: string, relatedModelFqcn: string, relatedModelShort: string, relatedTable: string, varName: string}>  $belongsToMeta
     * @param  list<array{field: CrudFieldDescriptor, methodName: string, relatedModelFqcn: string, relatedModelShort: string, relatedTable: string, pivotTable: string, localFk: string, relatedFk: string, varName: string}>  $belongsToManyMeta
     * @return array<string, string>
     */
    public function buildSeederReplacements(
        string $namespace,
        string $seederClass,
        string $modelFqcn,
        array $fields,
        array $belongsToMeta,
        array $belongsToManyMeta,
    ): array {
        $modelShort = class_basename($modelFqcn);
        $imports = [$modelFqcn];
        $preSeedLines = [];
        $declaredVars = [];

        $belongsToByCol = [];
        foreach ($belongsToMeta as $rel) {
            $belongsToByCol[$rel['column']] = $rel;
            $imports[] = $rel['relatedModelFqcn'];
            $var = $rel['varName'];
            if (! isset($declaredVars[$var])) {
                $declaredVars[$var] = true;
                $preSeedLines[] = "\${$var} = {$rel['relatedModelShort']}::query()->pluck('id')->all();";
                if (! $rel['field']->nullable) {
                    $preSeedLines[] = <<<PHP
if (\${$var} === []) {
    \$this->command?->warn('Skipping {$seederClass}: no {$rel['relatedModelShort']} records found. Seed {$rel['relatedModelShort']} first.');

    return;
}
PHP;
                }
            }
        }

        foreach ($belongsToManyMeta as $rel) {
            $imports[] = $rel['relatedModelFqcn'];
            $var = $rel['varName'];
            if (! isset($declaredVars[$var])) {
                $declaredVars[$var] = true;
                $preSeedLines[] = "\${$var} = {$rel['relatedModelShort']}::query()->pluck('id')->all();";
            }
        }

        $records = [];
        for ($index = 1; $index <= 3; $index++) {
            $entries = [];
            foreach ($fields as $field) {
                if ($field->widget === 'belongs_to_many') {
                    continue;
                }
                if (! $field->isImage() && $field->isDisplayOnly()) {
                    continue;
                }

                if (isset($belongsToByCol[$field->snakeName])) {
                    $rel = $belongsToByCol[$field->snakeName];
                    $var = $rel['varName'];
                    $offset = $index - 1;
                    $expr = "\${$var} !== [] ? \${$var}[{$offset} % count(\${$var})] : null";
                    $entries[] = "'{$field->snakeName}' => {$expr},";

                    continue;
                }

                $expr = $this->buildSeederSampleValueExpr($field, $index);
                $entries[] = "'{$field->snakeName}' => {$expr},";
            }

            $entryBody = implode("\n        ", $entries);
            $records[] = "[\n        {$entryBody}\n    ],";
        }

        $naturalKey = $this->pickNaturalKeyColumn($fields);
        $syncLines = [];
        foreach ($belongsToManyMeta as $rel) {
            $var = $rel['varName'];
            $method = $rel['methodName'];
            $syncLines[] = <<<PHP
if (\${$var} !== []) {
    \$model->{$method}()->syncWithoutDetaching([\${$var}[0]]);
}
PHP;
        }

        $needsModelVar = $syncLines !== [];
        $assign = $needsModelVar ? '$model = ' : '';
        if ($naturalKey !== null) {
            $upsertCore = <<<PHP
{$assign}{$modelShort}::query()->updateOrCreate(
    ['{$naturalKey}' => \$record['{$naturalKey}']],
    \$record,
);
PHP;
        } else {
            $upsertCore = "{$assign}{$modelShort}::query()->firstOrCreate(\$record);";
        }

        $upsertBody = $syncLines !== []
            ? $upsertCore."\n".implode("\n", $syncLines)
            : $upsertCore;

        $imports = array_values(array_unique($imports));
        sort($imports);
        $importsBlock = implode("\n", array_map(static fn (string $fqcn): string => "use {$fqcn};", $imports));

        $preSeedBody = $preSeedLines !== [] ? implode("\n", $preSeedLines)."\n" : '';

        return [
            'namespace' => $namespace,
            'class' => $seederClass,
            'imports' => $importsBlock,
            'pre_seed_body' => $preSeedBody,
            'records_body' => implode("\n", $records),
            'upsert_body' => $upsertBody,
        ];
    }

    /**
     * Translate a `CrudFieldDescriptor` into a Laravel `Blueprint` column expression.
     */
    public function schemaColumnExpression(CrudFieldDescriptor $field): string
    {
        $col = $field->snakeName;
        $stringDef = $field->maxLength !== null
            ? "\$table->string('{$col}', {$field->maxLength})"
            : "\$table->string('{$col}')";

        $base = match (true) {
            $field->widget === 'richtext' => "\$table->longText('{$col}')",
            $field->widget === 'textarea' => "\$table->text('{$col}')",
            $field->widget === 'date' => "\$table->date('{$col}')",
            $field->widget === 'datetime' => "\$table->dateTime('{$col}')",
            $field->widget === 'time' => "\$table->time('{$col}')",
            $field->phpType === 'bool' => "\$table->boolean('{$col}')->default(".($field->defaultValue === false ? 'false' : 'true').')',
            $field->phpType === 'int' => "\$table->integer('{$col}')",
            $field->phpType === 'float' => "\$table->decimal('{$col}', 12, 2)",
            $field->phpType === 'array' => "\$table->json('{$col}')",
            default => $stringDef,
        };

        if ($field->nullable) {
            $base .= '->nullable()';
        } elseif (! $field->unique && $field->phpType === 'int') {
            $base .= '->default(0)';
        } elseif (! $field->unique && $field->phpType === 'float') {
            $base .= '->default(0)';
        }

        if ($field->unique) {
            $base .= '->unique()';
        } elseif ($field->index) {
            $base .= '->index()';
        }

        return $base;
    }

    /**
     * Build a LookupService relation descriptor when a referenced Model exists on disk
     * but does not yet have a matching `Listable` Service class.
     *
     * @param  'belongs_to'|'belongs_to_many'  $kind
     * @param  array{fqcn: string, short: string, table: string}  $related
     */
    private function buildLookupRelationInfoIfNeeded(
        string $kind,
        string $methodName,
        string $foreignKey,
        array $related,
        ?string $relatedServiceFqcn,
    ): ?EloquentRelationInfo {
        if ($relatedServiceFqcn === null || trim($relatedServiceFqcn) === '' || class_exists($relatedServiceFqcn)) {
            return null;
        }

        $relatedModelFqcn = $related['fqcn'];
        if (! class_exists($relatedModelFqcn) || ! is_subclass_of($relatedModelFqcn, Model::class)) {
            return null;
        }

        $instance = new $relatedModelFqcn;

        return new EloquentRelationInfo(
            kind: $kind,
            methodName: $methodName,
            foreignKey: $foreignKey,
            relatedModelFqcn: $relatedModelFqcn,
            relatedTable: $instance->getTable(),
            relatedKeyName: $instance->getKeyName(),
            resolvedServiceFqcn: $relatedServiceFqcn,
            needsLookupService: true,
            relatedLabelColumn: $this->columnReader->inferLabelColumn($instance),
        );
    }

    /**
     * @return array{fqcn: string, short: string, table: string}
     */
    private function resolveRelatedModelFromService(
        ?string $relatedServiceFqcn,
        string $snakeName,
        string $defaultModelsNamespace,
    ): array {
        $baseNamespace = rtrim($defaultModelsNamespace, '\\');

        if ($relatedServiceFqcn !== null && trim($relatedServiceFqcn) !== '') {
            $clean = ltrim(trim($relatedServiceFqcn), '\\');
            $relative = str_starts_with($clean, 'App\\Services\\')
                ? substr($clean, strlen('App\\Services\\'))
                : class_basename($clean);

            $parts = explode('\\', $relative);
            $rawLeaf = (string) array_pop($parts);
            foreach (['LookupService', 'MasterDetailService', 'Service'] as $suffix) {
                if (str_ends_with($rawLeaf, $suffix) && strlen($rawLeaf) > strlen($suffix)) {
                    $rawLeaf = substr($rawLeaf, 0, -strlen($suffix));
                    break;
                }
            }

            $short = Str::singular(Str::studly($rawLeaf));
            if ($short === '') {
                $short = 'Item';
            }

            $domainSubNs = $parts !== [] ? implode('\\', $parts).'\\' : '';
            $scopedFqcn = "{$baseNamespace}\\{$domainSubNs}{$short}";
            $flatFqcn = "{$baseNamespace}\\{$short}";

            $fqcn = class_exists($scopedFqcn)
                ? $scopedFqcn
                : (class_exists($flatFqcn) ? $flatFqcn : $scopedFqcn);

            return [
                'fqcn' => $fqcn,
                'short' => $short,
                'table' => Str::snake(Str::pluralStudly($short)),
            ];
        }

        $cleanBase = (string) preg_replace('/_(id|ids)$/', '', $snakeName);
        $short = Str::singular(Str::studly($cleanBase !== '' ? $cleanBase : 'item'));

        return [
            'fqcn' => "{$baseNamespace}\\{$short}",
            'short' => $short,
            'table' => Str::snake(Str::pluralStudly($short)),
        ];
    }

    private function inferBelongsToMethodName(string $snakeName): string
    {
        $clean = (string) preg_replace('/_id$/', '', $snakeName);

        return Str::camel($clean !== '' ? $clean : $snakeName);
    }

    private function inferBelongsToManyMethodName(string $snakeName): string
    {
        $clean = (string) preg_replace('/_ids$/', '', $snakeName);
        $base = $clean !== '' ? $clean : $snakeName;

        return Str::camel(Str::plural($base));
    }

    private function inferPivotTableName(string $entityShort, string $relatedShort): string
    {
        $parts = [
            Str::snake($entityShort),
            Str::snake($relatedShort),
        ];
        sort($parts);

        return implode('_', $parts);
    }

    private function buildSeederSampleValueExpr(CrudFieldDescriptor $field, int $index): string
    {
        $expr = $this->widgets->get($field->widget)->buildSampleSeedValueExpr($field, $index);

        if ($field->phpType === 'string' && str_starts_with($expr, "'") && str_ends_with($expr, "'")) {
            $raw = stripslashes(substr($expr, 1, -1));
            $changed = false;

            if ($field->minLength !== null && strlen($raw) < $field->minLength) {
                $raw = str_pad($raw, $field->minLength, '0');
                $changed = true;
            }

            if ($field->maxLength !== null && strlen($raw) > $field->maxLength) {
                $suffix = (string) $index;
                $prefixLen = max(0, $field->maxLength - strlen($suffix));
                $truncated = substr(str_replace(' ', '', $raw), 0, $prefixLen).$suffix;
                $raw = substr($truncated, 0, $field->maxLength);
                $changed = true;
            }

            if ($changed) {
                $expr = var_export($raw, true);
            }
        }

        return $expr;
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function pickNaturalKeyColumn(array $fields): ?string
    {
        foreach ($fields as $field) {
            if ($field->unique && ! $field->isDisplayOnly() && $field->widget !== 'belongs_to_many') {
                return $field->snakeName;
            }
        }

        foreach (['code', 'sku', 'slug', 'email', 'name', 'title'] as $preferred) {
            foreach ($fields as $field) {
                if ($field->snakeName === $preferred && ! $field->nullable && $field->phpType === 'string' && ! $field->isDisplayOnly()) {
                    return $field->snakeName;
                }
            }
        }

        foreach ($fields as $field) {
            if (
                ! $field->nullable
                && $field->phpType === 'string'
                && ! $field->isDisplayOnly()
                && ! $field->isImage()
                && ! $field->isRelation()
                && ! in_array($field->widget, ['textarea', 'richtext', 'password'], true)
            ) {
                return $field->snakeName;
            }
        }

        return null;
    }

    private function isSameNamespace(string $namespace, string $fqcn): bool
    {
        $pos = strrpos($fqcn, '\\');
        $targetNs = $pos !== false ? substr($fqcn, 0, $pos) : '';

        return $targetNs === $namespace;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function cloneWithExtra(CrudFieldDescriptor $field, array $extra): CrudFieldDescriptor
    {
        return new CrudFieldDescriptor(
            property: $field->property,
            snakeName: $field->snakeName,
            phpType: $field->phpType,
            nullable: $field->nullable,
            hasDefault: $field->hasDefault,
            defaultValue: $field->defaultValue,
            widget: $field->widget,
            componentName: $field->componentName,
            componentClass: $field->componentClass,
            validationRules: $field->validationRules,
            span: $field->span,
            readonly: $field->readonly,
            relatedServiceFqcn: $field->relatedServiceFqcn,
            searchable: $field->searchable,
            maxHeight: $field->maxHeight,
            storage: $field->storage,
            aspect: $field->aspect,
            mutable: $field->mutable,
            enumFqcn: $field->enumFqcn,
            isBackedEnumProperty: $field->isBackedEnumProperty,
            toolbar: $field->toolbar,
            variant: $field->variant,
            style: $field->style,
            inList: $field->inList,
            extra: $extra,
            maxLength: $field->maxLength,
            minLength: $field->minLength,
            pattern: $field->pattern,
            unique: $field->unique,
            index: $field->index,
        );
    }
}
