<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Eloquent;

use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\Select;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\FieldSpecificationParser;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\CrudWidgetRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use ReflectionClass;

/**
 * Inspects an Eloquent Model (DB schema + `$casts` + `BelongsTo`/`BelongsToMany` relations)
 * and produces normalized USIM `CrudFieldDescriptor` definitions for `usim:crud --model`
 * and `usim:dto --model`.
 */
final class EloquentModelInspector
{
    private readonly CrudWidgetRegistry $widgets;

    private readonly FieldSpecificationParser $fieldParser;

    private readonly ModelColumnSchemaReader $columnReader;

    private readonly ModelCastResolver $castResolver;

    private readonly ModelRelationInspector $relationInspector;

    public function __construct(
        ?CrudWidgetRegistry $widgets = null,
        ?FieldSpecificationParser $fieldParser = null,
        ?ModelColumnSchemaReader $columnReader = null,
        ?ModelCastResolver $castResolver = null,
        ?ModelRelationInspector $relationInspector = null,
    ) {
        $this->widgets = $widgets ?? $fieldParser?->registry() ?? CrudWidgetRegistry::withDefaults();
        $this->fieldParser = $fieldParser ?? new FieldSpecificationParser($this->widgets);
        $this->columnReader = $columnReader ?? new ModelColumnSchemaReader;
        $this->castResolver = $castResolver ?? new ModelCastResolver;
        $this->relationInspector = $relationInspector ?? new ModelRelationInspector($this->columnReader);
    }

    /**
     * Resolve a short model reference (`Product`, `Catalog/Product`) or FQCN to a concrete `Model` class-string.
     *
     * @return class-string<Model>
     */
    public function resolveModelFqcn(string $rawModel, string $defaultModelsNamespace = 'App\\Models'): string
    {
        $trimmed = ltrim(trim($rawModel), '\\');
        if ($trimmed === '') {
            throw new InvalidArgumentException('Model class name cannot be empty.');
        }

        $normalized = str_replace('/', '\\', $trimmed);
        $candidates = [$normalized];
        if (! str_starts_with($normalized, 'App\\') && ! str_starts_with($normalized, 'Idei\\') && ! str_starts_with($normalized, 'Tests\\')) {
            $candidates[] = rtrim($defaultModelsNamespace, '\\').'\\'.$normalized;
        }

        foreach ($candidates as $candidate) {
            if (class_exists($candidate)) {
                if (! is_subclass_of($candidate, Model::class)) {
                    throw new InvalidArgumentException(
                        "Class [{$candidate}] is not an Eloquent Model (must extend ".Model::class.').'
                    );
                }

                $ref = new ReflectionClass($candidate);
                if (! $ref->isInstantiable()) {
                    throw new InvalidArgumentException("Model class [{$candidate}] is abstract and cannot be inspected.");
                }

                /** @var class-string<Model> $candidate */
                return $candidate;
            }
        }

        throw new InvalidArgumentException(
            "Eloquent Model [{$rawModel}] does not exist. Checked: ".implode(', ', $candidates).'.'
        );
    }

    /**
     * Inspect an Eloquent Model and apply optional `--fields` partial overrides and `--except` exclusions.
     */
    public function inspect(
        string $rawModel,
        string $servicesSubNamespace = '',
        ?string $overrideFieldsSpec = null,
        ?string $exceptSpec = null,
        string $defaultModelsNamespace = 'App\\Models',
        string $defaultServicesNamespace = 'App\\Services',
    ): EloquentInspectionResult {
        $modelFqcn = $this->resolveModelFqcn($rawModel, $defaultModelsNamespace);

        $model = new $modelFqcn;
        assert($model instanceof Model);

        $columns = $this->columnReader->read($model);
        $relations = $this->relationInspector->inspect($model, $servicesSubNamespace, $defaultServicesNamespace);

        /** @var array<string, EloquentRelationInfo> $belongsToByFk */
        $belongsToByFk = [];
        foreach ($relations['belongs_to'] as $rel) {
            $belongsToByFk[$rel->foreignKey] = $rel;
        }

        $fields = [];
        $usedForeignKeys = [];

        foreach ($columns as $column) {
            if (isset($belongsToByFk[$column->name])) {
                $rel = $belongsToByFk[$column->name];
                $usedForeignKeys[$column->name] = true;
                $fields[] = $this->buildBelongsToDescriptor($column, $rel);

                continue;
            }

            $fields[] = $this->buildColumnDescriptor($model, $column);
        }

        // Include declared BelongsTo relations whose FK column was missing from fallback metadata
        foreach ($relations['belongs_to'] as $rel) {
            if (! isset($usedForeignKeys[$rel->foreignKey])) {
                $syntheticColumn = new EloquentColumnInfo(name: $rel->foreignKey, typeName: 'bigint', nullable: true);
                $fields[] = $this->buildBelongsToDescriptor($syntheticColumn, $rel);
            }
        }

        // Append declared BelongsToMany relations
        foreach ($relations['belongs_to_many'] as $rel) {
            $fields[] = $this->buildBelongsToManyDescriptor($rel);
        }

        if ($exceptSpec !== null && trim($exceptSpec) !== '') {
            $fields = $this->applyExclusions($fields, $exceptSpec);
        }

        if ($overrideFieldsSpec !== null && trim($overrideFieldsSpec) !== '') {
            $overrideFields = $this->fieldParser->parse($overrideFieldsSpec, $defaultServicesNamespace, defaultWhenNull: null);
            $fields = $this->mergeOverrides($fields, $overrideFields);
        }

        if ($fields === []) {
            throw new InvalidArgumentException(
                "No fields could be inferred from Model [{$modelFqcn}]. Define table columns, \$fillable, or pass --fields."
            );
        }

        return new EloquentInspectionResult(
            modelFqcn: $modelFqcn,
            table: $model->getTable(),
            primaryKey: $model->getKeyName(),
            fields: $fields,
            belongsToRelations: $this->filterActiveRelations($relations['belongs_to'], $fields),
            belongsToManyRelations: $this->filterActiveRelations($relations['belongs_to_many'], $fields),
        );
    }

    private function buildColumnDescriptor(Model $model, EloquentColumnInfo $column): CrudFieldDescriptor
    {
        $property = Str::camel($column->name);
        $snake = Str::snake($column->name);

        $castInfo = $this->castResolver->resolve($model, $column->name);
        if ($castInfo !== null) {
            $widgetName = $castInfo['widget'];
            $phpType = $castInfo['phpType'];
            $enumFqcn = $castInfo['enumFqcn'];
        } else {
            $dbInfo = $this->castResolver->resolveFromDatabaseType($column->typeName);
            $widgetName = $dbInfo['widget'];
            $phpType = $dbInfo['phpType'];
            $enumFqcn = null;

            if ($widgetName === 'text') {
                $widgetName = $this->inferSemanticWidgetFromColumnName($snake);
            }
        }

        $widget = $this->widgets->get($widgetName);
        [$prefix, $componentClass] = $widget->componentSpec();

        $effectiveNullable = $widgetName === 'image' ? true : ($phpType === 'bool' ? false : $column->nullable);
        $rules = $widget->inferValidationRules($phpType, $effectiveNullable);
        if ($widgetName === 'text' && $column->maxLength !== null && $column->maxLength > 0) {
            $rules = str_replace('max:255', "max:{$column->maxLength}", $rules);
        }

        $defaultValue = $phpType === 'bool'
            ? ($column->defaultValue !== null ? filter_var($column->defaultValue, FILTER_VALIDATE_BOOLEAN) : true)
            : null;

        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snake,
            phpType: $phpType,
            nullable: $effectiveNullable,
            hasDefault: $effectiveNullable || $phpType === 'bool',
            defaultValue: $defaultValue,
            widget: $widgetName,
            componentName: $prefix.$snake,
            componentClass: $componentClass,
            validationRules: $rules,
            span: $widget->defaultSpan(),
            readonly: ! $widget->isMutableInput() && $widgetName !== 'image',
            mutable: $widget->isMutableInput(),
            enumFqcn: $enumFqcn,
            extra: ['column' => $column->name],
        );
    }

    private function buildBelongsToDescriptor(EloquentColumnInfo $column, EloquentRelationInfo $relation): CrudFieldDescriptor
    {
        $property = Str::camel($column->name);
        $snake = Str::snake($column->name);
        $presence = $column->nullable ? 'nullable' : 'required';

        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snake,
            phpType: 'string',
            nullable: $column->nullable,
            hasDefault: true,
            defaultValue: null,
            widget: 'belongs_to',
            componentName: 'sel_'.$snake,
            componentClass: Select::class,
            validationRules: "{$presence}|exists:{$relation->relatedTable},{$relation->relatedKeyName}",
            span: 1,
            relatedServiceFqcn: $relation->resolvedServiceFqcn,
            searchable: true,
            extra: [
                'column' => $column->name,
                'relation_method' => $relation->methodName,
            ],
        );
    }

    private function buildBelongsToManyDescriptor(EloquentRelationInfo $relation): CrudFieldDescriptor
    {
        $snake = Str::snake($relation->foreignKey);
        $property = Str::camel($snake);

        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snake,
            phpType: 'array',
            nullable: false,
            hasDefault: true,
            defaultValue: [],
            widget: 'belongs_to_many',
            componentName: 'lst_'.$snake,
            componentClass: ItemList::class,
            validationRules: 'sometimes|array',
            span: 2,
            relatedServiceFqcn: $relation->resolvedServiceFqcn,
            searchable: true,
            maxHeight: 240,
            extra: [
                'relation_method' => $relation->methodName,
                'related_key' => $relation->relatedKeyName,
            ],
        );
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     * @return list<CrudFieldDescriptor>
     */
    private function applyExclusions(array $fields, string $exceptSpec): array
    {
        $excludedTokens = array_values(array_filter(array_map(
            static fn (string $token): string => strtolower(trim($token)),
            explode(',', $exceptSpec),
        )));

        if ($excludedTokens === []) {
            return $fields;
        }

        return array_values(array_filter(
            $fields,
            static function (CrudFieldDescriptor $field) use ($excludedTokens): bool {
                $column = isset($field->extra['column']) && is_string($field->extra['column'])
                    ? strtolower($field->extra['column'])
                    : '';

                return ! in_array(strtolower($field->property), $excludedTokens, true)
                    && ! in_array(strtolower($field->snakeName), $excludedTokens, true)
                    && ($column === '' || ! in_array($column, $excludedTokens, true));
            },
        ));
    }

    /**
     * Merge partial `--fields` overrides on top of model-inferred descriptors, preserving DB column mapping.
     *
     * @param  list<CrudFieldDescriptor>  $baseFields
     * @param  list<CrudFieldDescriptor>  $overrides
     * @return list<CrudFieldDescriptor>
     */
    private function mergeOverrides(array $baseFields, array $overrides): array
    {
        $result = $baseFields;

        foreach ($overrides as $override) {
            $matchedIndex = null;
            foreach ($result as $idx => $existing) {
                if (
                    strtolower($existing->property) === strtolower($override->property)
                    || strtolower($existing->snakeName) === strtolower($override->snakeName)
                ) {
                    $matchedIndex = $idx;
                    break;
                }
            }

            if ($matchedIndex !== null) {
                $existing = $result[$matchedIndex];
                $mergedExtra = array_merge($existing->extra, $override->extra);
                $result[$matchedIndex] = new CrudFieldDescriptor(
                    property: $override->property,
                    snakeName: $override->snakeName,
                    phpType: $override->phpType,
                    nullable: $override->nullable,
                    hasDefault: $override->hasDefault,
                    defaultValue: $override->defaultValue,
                    widget: $override->widget,
                    componentName: $override->componentName,
                    componentClass: $override->componentClass,
                    validationRules: $override->validationRules,
                    span: $override->span,
                    readonly: $override->readonly,
                    relatedServiceFqcn: $override->relatedServiceFqcn ?? $existing->relatedServiceFqcn,
                    searchable: $override->searchable,
                    maxHeight: $override->maxHeight,
                    storage: $override->storage,
                    aspect: $override->aspect,
                    mutable: $override->mutable,
                    enumFqcn: $override->enumFqcn ?? $existing->enumFqcn,
                    isBackedEnumProperty: $override->isBackedEnumProperty,
                    toolbar: $override->toolbar,
                    variant: $override->variant,
                    style: $override->style,
                    extra: $mergedExtra,
                );
            } else {
                $result[] = $override;
            }
        }

        return array_values($result);
    }

    /**
     * @param  list<EloquentRelationInfo>  $relations
     * @param  list<CrudFieldDescriptor>  $activeFields
     * @return list<EloquentRelationInfo>
     */
    private function filterActiveRelations(array $relations, array $activeFields): array
    {
        $activeServices = [];
        foreach ($activeFields as $field) {
            if ($field->relatedServiceFqcn !== null) {
                $activeServices[$field->relatedServiceFqcn] = true;
            }
        }

        return array_values(array_filter(
            $relations,
            static fn (EloquentRelationInfo $rel): bool => isset($activeServices[$rel->resolvedServiceFqcn]),
        ));
    }

    private function inferSemanticWidgetFromColumnName(string $snakeName): string
    {
        foreach (['image', 'photo', 'avatar', 'thumbnail', 'cover', 'picture', 'logo'] as $imgToken) {
            if ($snakeName === $imgToken || str_ends_with($snakeName, '_'.$imgToken)) {
                return 'image';
            }
        }

        if ($snakeName === 'email' || str_ends_with($snakeName, '_email')) {
            return 'email';
        }

        if ($snakeName === 'password' || str_ends_with($snakeName, '_password')) {
            return 'password';
        }

        if (in_array($snakeName, ['website', 'url', 'homepage'], true) || str_ends_with($snakeName, '_url')) {
            return 'url';
        }

        if (in_array($snakeName, ['phone', 'tel', 'mobile', 'telephone'], true) || str_ends_with($snakeName, '_phone')) {
            return 'tel';
        }

        if (in_array($snakeName, ['color', 'hex_color'], true) || str_ends_with($snakeName, '_color')) {
            return 'color';
        }

        if (in_array($snakeName, ['description', 'notes', 'summary', 'body', 'bio', 'comment', 'comments', 'details'], true)) {
            return 'textarea';
        }

        return 'text';
    }
}
