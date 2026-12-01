<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Widgets;

use Idei\Usim\Components\Input;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;

/**
 * Numeric input widget strategy supporting integer (`int`/`integer`) and floating-point (`float`/`decimal`/`number`) fields.
 */
final class NumberWidget extends AbstractCrudWidget
{
    public function name(): string
    {
        return 'number';
    }

    public function fieldTokens(): array
    {
        return ['int', 'integer', 'float', 'double', 'decimal', 'number', 'numeric'];
    }

    public function componentSpec(): array
    {
        return ['input_', Input::class];
    }

    public function buildDescriptorFromSpec(
        string $property,
        string $snakeName,
        string $rawToken,
        bool $nullable,
        ?string $parameterArg = null,
        string $defaultServicesNamespace = 'App\\Services',
    ): CrudFieldDescriptor {
        $phpType = in_array(strtolower($rawToken), ['int', 'integer'], true) ? 'int' : 'float';

        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snakeName,
            phpType: $phpType,
            nullable: $nullable,
            hasDefault: $nullable,
            defaultValue: null,
            widget: 'number',
            componentName: 'input_'.$snakeName,
            componentClass: Input::class,
            validationRules: $this->inferValidationRules($phpType, $nullable),
            span: 1,
        );
    }

    public function inferValidationRules(string $phpType, bool $nullable): string
    {
        $presence = $nullable ? 'nullable' : 'required';

        return $phpType === 'int' ? "{$presence}|integer" : "{$presence}|numeric";
    }

    public function buildYamlBlock(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        $isReadOnly = $forceReadOnly || $field->readonly;
        $required = (! $field->nullable && ! $isReadOnly) ? 'true' : 'false';
        $readonly = $isReadOnly ? ', readonly: true' : '';

        return "- {$field->componentName}: { span: {$field->span}, type: number, required: {$required}, width: full{$readonly} }";
    }

    public function buildSampleSeedValueExpr(CrudFieldDescriptor $field, int $index): string
    {
        if ($field->phpType === 'int') {
            return (string) ($index * 10);
        }

        return number_format($index * 19.5, 2, '.', '');
    }
}
