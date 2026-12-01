<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Widgets;

use Idei\Usim\Attributes\Crud\BelongsToMany;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use InvalidArgumentException;

/**
 * M:N relational `ItemList` (multi-select) widget strategy (`many(Service)`, `belongsToMany(Service)`, `belongs_to_many(Service)`).
 */
final class BelongsToManyWidget extends AbstractCrudWidget
{
    public function name(): string
    {
        return 'belongs_to_many';
    }

    public function parameterizedTokens(): array
    {
        return ['many', 'belongstomany', 'belongs_to_many'];
    }

    public function componentSpec(): array
    {
        return ['lst_', ItemList::class];
    }

    public function defaultSpan(): int
    {
        return 2;
    }

    public function buildDescriptorFromSpec(
        string $property,
        string $snakeName,
        string $rawToken,
        bool $nullable,
        ?string $parameterArg = null,
        string $defaultServicesNamespace = 'App\\Services',
    ): CrudFieldDescriptor {
        $rawTarget = $parameterArg !== null ? trim($parameterArg) : '';
        if ($rawTarget === '') {
            throw new InvalidArgumentException(
                "Missing target Service inside {$rawToken}(...) for field [{$property}]."
            );
        }

        if ($nullable) {
            throw new InvalidArgumentException(
                "Relation [{$rawToken}({$rawTarget})?] for field [{$property}] cannot be nullable; many(...) relations always default to an empty array []."
            );
        }

        $targetService = BelongsToWidget::resolveServiceFqcn($rawTarget, $defaultServicesNamespace);

        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snakeName,
            phpType: 'array',
            nullable: false,
            hasDefault: true,
            defaultValue: [],
            widget: 'belongs_to_many',
            componentName: 'lst_'.$snakeName,
            componentClass: ItemList::class,
            validationRules: 'sometimes|array',
            span: 2,
            relatedServiceFqcn: $targetService,
            searchable: true,
            maxHeight: 240,
        );
    }

    public function inferValidationRules(string $phpType, bool $nullable): string
    {
        return 'sometimes|array';
    }

    public function buildDtoAttributeMeta(CrudFieldDescriptor $field): array
    {
        if ($field->relatedServiceFqcn === null) {
            return parent::buildDtoAttributeMeta($field);
        }

        $relShort = class_basename($field->relatedServiceFqcn);

        return [
            'imports' => [BelongsToMany::class, $field->relatedServiceFqcn],
            'attributes' => ["#[BelongsToMany({$relShort}::class)]"],
            'docblock' => " * @param  list<int|string>  \${$field->property}",
        ];
    }

    public function buildYamlBlock(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        $isReadOnly = $forceReadOnly || $field->readonly;
        $serviceFqcn = ltrim((string) $field->relatedServiceFqcn, '\\');
        $searchable = $field->searchable ? 'true' : 'false';
        $readonlyLine = $isReadOnly ? "\n    readonly: true" : '';

        return <<<YAML
- {$field->componentName}:
    span: {$field->span}
    service: {$serviceFqcn}
    selection_mode: multiple
    searchable: {$searchable}
    keep_selected_visible: true
    max_height: {$field->maxHeight}{$readonlyLine}
YAML;
    }

    public function buildHydrateStatement(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        return "\$this->{$field->componentName}->select(\$dto->{$field->property});";
    }

    public function buildResetStatement(CrudFieldDescriptor $field): string
    {
        return "\$this->{$field->componentName}->select([]);";
    }

    public function buildLangEntry(CrudFieldDescriptor $field): array
    {
        $label = $field->humanLabel();

        $es = <<<PHP
'{$field->snakeName}' => [
    'title' => '{$label}',
    'search_placeholder' => 'Filtrar {$label}...',
    'empty_message' => 'Sin opciones disponibles',
],
PHP;

        $en = <<<PHP
'{$field->snakeName}' => [
    'title' => '{$label}',
    'search_placeholder' => 'Filter {$label}...',
    'empty_message' => 'No options available',
],
PHP;

        return [
            'group' => 'lists',
            'es' => $es,
            'en' => $en,
        ];
    }

    public function buildSampleSeedValueExpr(CrudFieldDescriptor $field, int $index): string
    {
        return '[]';
    }
}
