<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Widgets;

use Idei\Usim\Attributes\Crud\CrudField;
use Idei\Usim\Components\Textarea;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;

/**
 * Multi-line plain text widget strategy (`text`, `textarea`).
 */
final class TextareaWidget extends AbstractCrudWidget
{
    public function name(): string
    {
        return 'textarea';
    }

    public function fieldTokens(): array
    {
        return ['text', 'textarea'];
    }

    public function componentSpec(): array
    {
        return ['txt_', Textarea::class];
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
        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snakeName,
            phpType: 'string',
            nullable: $nullable,
            hasDefault: $nullable,
            defaultValue: null,
            widget: 'textarea',
            componentName: 'txt_'.$snakeName,
            componentClass: Textarea::class,
            validationRules: $this->inferValidationRules('string', $nullable),
            span: 2,
        );
    }

    public function inferValidationRules(string $phpType, bool $nullable): string
    {
        $presence = $nullable ? 'nullable' : 'required';

        return "{$presence}|string|max:2000";
    }

    public function buildDtoAttributeMeta(CrudFieldDescriptor $field): array
    {
        return [
            'imports' => [CrudField::class],
            'attributes' => ["#[CrudField(type: 'textarea')]"],
            'docblock' => null,
        ];
    }

    public function buildYamlBlock(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        $isReadOnly = $forceReadOnly || $field->readonly;
        $required = (! $field->nullable && ! $isReadOnly) ? 'true' : 'false';
        $readonly = $isReadOnly ? ', readonly: true' : '';

        return "- {$field->componentName}: { span: {$field->span}, required: {$required}, width: full{$readonly} }";
    }
}
