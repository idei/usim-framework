<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Widgets;

use Idei\Usim\Components\Checkbox;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use InvalidArgumentException;

/**
 * Boolean checkbox widget strategy (`bool`, `boolean`, `checkbox`).
 */
final class CheckboxWidget extends AbstractCrudWidget
{
    public function name(): string
    {
        return 'checkbox';
    }

    public function fieldTokens(): array
    {
        return ['bool', 'boolean', 'checkbox'];
    }

    public function componentSpec(): array
    {
        return ['chk_', Checkbox::class];
    }

    public function buildDescriptorFromSpec(
        string $property,
        string $snakeName,
        string $rawToken,
        bool $nullable,
        ?string $parameterArg = null,
        string $defaultServicesNamespace = 'App\\Services',
    ): CrudFieldDescriptor {
        if ($nullable) {
            throw new InvalidArgumentException(
                "Boolean field [{$property}] cannot be nullable ({$rawToken}?); use '{$rawToken}'."
            );
        }

        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snakeName,
            phpType: 'bool',
            nullable: false,
            hasDefault: true,
            defaultValue: true,
            widget: 'checkbox',
            componentName: 'chk_'.$snakeName,
            componentClass: Checkbox::class,
            validationRules: 'boolean',
            span: 1,
        );
    }

    public function inferValidationRules(string $phpType, bool $nullable): string
    {
        return 'boolean';
    }

    public function buildYamlBlock(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        $isReadOnly = $forceReadOnly || $field->readonly;
        $disabled = $isReadOnly ? ', disabled: true' : '';

        return "- {$field->componentName}: { span: {$field->span}, align: center{$disabled} }";
    }

    public function buildHydrateStatement(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        return "\$this->{$field->componentName}->checked((bool) \$dto->{$field->property});";
    }

    public function buildResetStatement(CrudFieldDescriptor $field): string
    {
        $defaultBool = is_bool($field->defaultValue) ? ($field->defaultValue ? 'true' : 'false') : 'false';

        return "\$this->{$field->componentName}->checked({$defaultBool});";
    }

    public function buildClearErrorStatement(CrudFieldDescriptor $field): string
    {
        return "\$this->{$field->componentName}->errorMessage(null);";
    }

    public function buildLangEntry(CrudFieldDescriptor $field): array
    {
        $label = $field->humanLabel();

        return [
            'group' => 'fields',
            'es' => "'{$field->snakeName}' => ['label' => '{$label}'],",
            'en' => "'{$field->snakeName}' => ['label' => '{$label}'],",
        ];
    }

    public function buildSampleSeedValueExpr(CrudFieldDescriptor $field, int $index): string
    {
        return $index % 2 === 1 ? 'true' : 'false';
    }
}
