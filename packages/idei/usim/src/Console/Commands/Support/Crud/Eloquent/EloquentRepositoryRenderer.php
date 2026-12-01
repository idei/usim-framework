<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Eloquent;

use BackedEnum;
use DateTimeInterface;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Builds PHPStan Level 9-clean placeholder replacements for `repository_eloquent.php.stub`
 * and `lookup_service.php.stub`.
 */
final class EloquentRepositoryRenderer
{
    /**
     * Build placeholder replacements for `repository_eloquent.php.stub`.
     *
     * @param  list<CrudFieldDescriptor>  $fields
     * @return array<string, string>
     */
    public function buildRepositoryReplacements(
        string $namespace,
        string $repoClass,
        string $interfaceFqcn,
        string $dtoFqcn,
        EloquentInspectionResult $inspection,
        array $fields,
    ): array {
        $modelFqcn = $inspection->modelFqcn;
        $modelShort = class_basename($modelFqcn);
        $dtoShort = class_basename($dtoFqcn);
        $interfaceShort = class_basename($interfaceFqcn);

        $imports = [
            $dtoFqcn,
            $interfaceFqcn,
            $modelFqcn,
        ];

        $eagerLoadMethods = [];
        $syncLines = [];
        $toDtoPreamble = [];
        $toDtoArgs = [
            "id: is_int(\$rawKey = \$model->getKey()) || is_string(\$rawKey) ? \$rawKey : null,",
        ];
        $toAttributeLines = [];

        $usesDateTime = false;
        $usesBackedEnum = false;
        $usesCollection = false;

        foreach ($fields as $field) {
            if ($field->widget === 'belongs_to_many') {
                $relMethod = isset($field->extra['relation_method']) && is_string($field->extra['relation_method'])
                    ? $field->extra['relation_method']
                    : null;

                if ($relMethod !== null && $relMethod !== '') {
                    $eagerLoadMethods[] = $relMethod;
                    $syncLines[] = "\$model->{$relMethod}()->sync(\$dto->{$field->property});";
                    $syncLines[] = "\$model->load('{$relMethod}');";
                    $usesCollection = true;

                    $varName = $field->snakeName;
                    $toDtoPreamble[] = <<<PHP
\${$varName} = [];
\$raw_{$varName} = \$model->relationLoaded('{$relMethod}')
    ? \$model->getRelation('{$relMethod}')
    : \$model->{$relMethod}()->get();
if (\$raw_{$varName} instanceof Collection) {
    foreach (\$raw_{$varName} as \$relatedItem) {
        if (\$relatedItem instanceof Model) {
            \$relKey = \$relatedItem->getKey();
            if (is_int(\$relKey) || is_string(\$relKey)) {
                \${$varName}[] = \$relKey;
            }
        }
    }
}
PHP;
                    $toDtoArgs[] = "{$field->property}: \${$varName},";
                } else {
                    $toDtoArgs[] = "{$field->property}: [],";
                }

                continue;
            }

            $column = isset($field->extra['column']) && is_string($field->extra['column'])
                ? $field->extra['column']
                : null;

            if ($column !== null && ($field->isImage() || ! $field->isDisplayOnly())) {
                $toAttributeLines[] = "'{$column}' => \$dto->{$field->property},";
            }

            $colKey = $column ?? $field->snakeName;
            [$argExpr, $needsDate, $needsEnum] = $this->buildToDtoFieldArgument($field, $colKey);
            $usesDateTime = $usesDateTime || $needsDate;
            $usesBackedEnum = $usesBackedEnum || $needsEnum;
            $toDtoArgs[] = $argExpr;
        }

        if ($usesDateTime) {
            $imports[] = DateTimeInterface::class;
        }
        if ($usesBackedEnum) {
            $imports[] = BackedEnum::class;
        }
        if ($usesCollection) {
            $imports[] = Collection::class;
            $imports[] = Model::class;
        }

        $imports = array_values(array_unique($imports));
        sort($imports);
        $importsBlock = implode("\n", array_map(static fn (string $fqcn): string => "use {$fqcn};", $imports));

        $eagerLoadMethods = array_values(array_unique($eagerLoadMethods));
        $withClause = $eagerLoadMethods !== []
            ? '->with(['.implode(', ', array_map(static fn (string $m): string => "'{$m}'", $eagerLoadMethods)).'])'
            : '';

        $queryAllBody = <<<PHP
foreach ({$modelShort}::query(){$withClause}->get() as \$model) {
    if (\$model instanceof {$modelShort}) {
        \$items[] = \$this->toDto(\$model);
    }
}
PHP;

        $queryFindBody = <<<PHP
\$model = {$modelShort}::query(){$withClause}->find(\$id);

return \$model instanceof {$modelShort} ? \$this->toDto(\$model) : null;
PHP;

        $syncBody = $syncLines !== [] ? implode("\n", $syncLines) : '';

        $preambleBlock = $toDtoPreamble !== [] ? implode("\n\n", $toDtoPreamble)."\n\n" : '';
        $argsBlock = implode("\n    ", $toDtoArgs);
        $toDtoBody = <<<PHP
{$preambleBlock}return new {$dtoShort}(
    {$argsBlock}
);
PHP;

        return [
            'namespace' => $namespace,
            'class' => $repoClass,
            'imports' => $importsBlock,
            'interface_class' => $interfaceShort,
            'dto_class' => $dtoShort,
            'model_class' => $modelShort,
            'query_all_body' => $queryAllBody,
            'query_find_body' => $queryFindBody,
            'sync_relations_body' => $syncBody,
            'to_dto_body' => $toDtoBody,
            'to_attributes_body' => implode("\n", $toAttributeLines),
        ];
    }

    /**
     * Build placeholder replacements for `lookup_service.php.stub`.
     *
     * @return array<string, string>
     */
    public function buildLookupServiceReplacements(
        string $namespace,
        string $serviceClass,
        EloquentRelationInfo $relation,
    ): array {
        return [
            'namespace' => $namespace,
            'class' => $serviceClass,
            'model_import' => "use {$relation->relatedModelFqcn};",
            'model_class' => class_basename($relation->relatedModelFqcn),
            'label_column' => $relation->relatedLabelColumn,
        ];
    }

    /**
     * @return array{0: string, 1: bool, 2: bool} [argExpr, usesDateTime, usesBackedEnum]
     */
    private function buildToDtoFieldArgument(CrudFieldDescriptor $field, string $column): array
    {
        $prop = $field->property;
        $raw = "\$raw_{$field->snakeName} = \$model->getAttribute('{$column}')";

        if ($field->widget === 'belongs_to') {
            return [
                "{$prop}: is_int({$raw}) || is_string(\$raw_{$field->snakeName}) ? \$raw_{$field->snakeName} : null,",
                false,
                false,
            ];
        }

        if ($field->widget === 'enum') {
            $fallback = $field->nullable ? 'null' : "''";

            return [
                "{$prop}: ({$raw}) instanceof BackedEnum ? (string) \$raw_{$field->snakeName}->value : (is_scalar(\$raw_{$field->snakeName}) && (string) \$raw_{$field->snakeName} !== '' ? (string) \$raw_{$field->snakeName} : {$fallback}),",
                false,
                true,
            ];
        }

        if ($field->widget === 'date' || $field->widget === 'datetime') {
            $format = $field->widget === 'date' ? 'Y-m-d' : 'Y-m-d\\TH:i';
            $fallback = $field->nullable ? 'null' : "''";

            return [
                "{$prop}: ({$raw}) instanceof DateTimeInterface ? \$raw_{$field->snakeName}->format('{$format}') : (is_scalar(\$raw_{$field->snakeName}) && (string) \$raw_{$field->snakeName} !== '' ? (string) \$raw_{$field->snakeName} : {$fallback}),",
                true,
                false,
            ];
        }

        if ($field->phpType === 'bool') {
            return [
                "{$prop}: (bool) (\$model->getAttribute('{$column}') ?? false),",
                false,
                false,
            ];
        }

        if ($field->phpType === 'int') {
            $fallback = $field->nullable ? 'null' : '0';

            return [
                "{$prop}: is_numeric({$raw}) ? (int) \$raw_{$field->snakeName} : {$fallback},",
                false,
                false,
            ];
        }

        if ($field->phpType === 'float') {
            $fallback = $field->nullable ? 'null' : '0.0';

            return [
                "{$prop}: is_numeric({$raw}) ? (float) \$raw_{$field->snakeName} : {$fallback},",
                false,
                false,
            ];
        }

        if ($field->nullable) {
            return [
                "{$prop}: is_scalar({$raw}) && (string) \$raw_{$field->snakeName} !== '' ? (string) \$raw_{$field->snakeName} : null,",
                false,
                false,
            ];
        }

        return [
            "{$prop}: is_scalar({$raw}) ? (string) \$raw_{$field->snakeName} : '',",
            false,
            false,
        ];
    }
}
