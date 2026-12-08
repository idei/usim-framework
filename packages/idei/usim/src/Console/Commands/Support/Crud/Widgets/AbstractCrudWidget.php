<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Widgets;

use Idei\Usim\Attributes\Crud\CrudField;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;

/**
 * Shared base implementation for USIM CRUD/DTO widget strategies.
 */
abstract class AbstractCrudWidget implements CrudWidgetInterface
{
    public function fieldTokens(): array
    {
        return [];
    }

    public function parameterizedTokens(): array
    {
        return [];
    }

    public function defaultSpan(): int
    {
        return 1;
    }

    public function isMutableInput(): bool
    {
        return true;
    }

    public function buildDescriptorFromReflection(
        string $property,
        string $snakeName,
        string $phpType,
        bool $nullable,
        bool $hasDefault,
        mixed $defaultValue,
        ?CrudField $meta,
    ): CrudFieldDescriptor {
        [$prefix, $componentClass] = $this->componentSpec();
        $rules = ($meta !== null && $meta->rules !== null)
            ? $meta->rules
            : $this->inferValidationRules($phpType, $nullable);

        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snakeName,
            phpType: $phpType,
            nullable: $nullable,
            hasDefault: $hasDefault,
            defaultValue: $defaultValue,
            widget: $this->name(),
            componentName: $prefix.$snakeName,
            componentClass: $componentClass,
            validationRules: $rules,
            span: ($meta !== null && $meta->span !== null) ? $meta->span : $this->defaultSpan(),
            readonly: $meta !== null ? $meta->readonly : ! $this->isMutableInput(),
            storage: $meta !== null ? $meta->storage : 'uploads/images',
            aspect: $meta?->aspect,
            mutable: $this->isMutableInput(),
            enumFqcn: $meta?->enum,
            toolbar: $meta?->toolbar,
            variant: $meta?->variant,
            style: $meta?->style,
            inList: $meta?->inList,
        );
    }

    public function buildRequestRuleExpression(CrudFieldDescriptor $field): array
    {
        return [
            'rule' => "'{$field->validationRules}'",
            'imports' => [],
        ];
    }

    public function buildDtoAttributeMeta(CrudFieldDescriptor $field): array
    {
        return [
            'imports' => [],
            'attributes' => [],
            'docblock' => null,
        ];
    }

    public function buildHydrateStatement(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        if ($field->nullable) {
            return "\$this->{$field->componentName}->value(\$dto->{$field->property} !== null ? (string) \$dto->{$field->property} : '');";
        }

        return "\$this->{$field->componentName}->value((string) \$dto->{$field->property});";
    }

    public function buildResetStatement(CrudFieldDescriptor $field): string
    {
        if (is_scalar($field->defaultValue) && (string) $field->defaultValue !== '') {
            $escaped = addslashes((string) $field->defaultValue);

            return "\$this->{$field->componentName}->value('{$escaped}');";
        }

        return "\$this->{$field->componentName}->value('');";
    }

    public function buildClearErrorStatement(CrudFieldDescriptor $field): string
    {
        return "\$this->{$field->componentName}->error(null);";
    }

    public function buildLangEntry(CrudFieldDescriptor $field): array
    {
        $label = $field->humanLabel();

        return [
            'group' => 'fields',
            'es' => "'{$field->snakeName}' => ['label' => '{$label}', 'placeholder' => 'Ingresa {$label}...'],",
            'en' => "'{$field->snakeName}' => ['label' => '{$label}', 'placeholder' => 'Enter {$label}...'],",
        ];
    }

    public function buildSampleSeedValueExpr(CrudFieldDescriptor $field, int $index): string
    {
        $label = $field->humanLabel();

        return "'{$label} {$index}'";
    }
}
