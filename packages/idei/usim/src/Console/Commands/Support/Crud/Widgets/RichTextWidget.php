<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Widgets;

use Idei\Usim\Attributes\Crud\CrudField;
use Idei\Usim\Components\RichText;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;

/**
 * WYSIWYG HTML editor widget strategy (`richtext`, `rich_text`, `rte`, `html`).
 */
final class RichTextWidget extends AbstractCrudWidget
{
    public function name(): string
    {
        return 'richtext';
    }

    public function fieldTokens(): array
    {
        return ['richtext', 'rich_text', 'rte', 'html'];
    }

    public function componentSpec(): array
    {
        return ['rte_', RichText::class];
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
            widget: 'richtext',
            componentName: 'rte_'.$snakeName,
            componentClass: RichText::class,
            validationRules: $this->inferValidationRules('string', $nullable),
            span: 2,
            toolbar: 'standard',
        );
    }

    public function inferValidationRules(string $phpType, bool $nullable): string
    {
        $presence = $nullable ? 'nullable' : 'required';

        return "{$presence}|string|max:50000";
    }

    public function buildDtoAttributeMeta(CrudFieldDescriptor $field): array
    {
        $toolbarArg = ($field->toolbar !== null && $field->toolbar !== 'standard')
            ? ", toolbar: '{$field->toolbar}'"
            : '';

        return [
            'imports' => [CrudField::class],
            'attributes' => ["#[CrudField(type: 'richtext'{$toolbarArg})]"],
            'docblock' => null,
        ];
    }

    public function buildYamlBlock(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        $isReadOnly = $forceReadOnly || $field->readonly;
        $required = (! $field->nullable && ! $isReadOnly) ? 'true' : 'false';
        $toolbar = $field->toolbar ?? 'standard';
        $readonly = $isReadOnly ? ', readonly: true' : '';

        return "- {$field->componentName}: { span: {$field->span}, toolbar: {$toolbar}, required: {$required}, width: full{$readonly} }";
    }

    public function buildSampleSeedValueExpr(CrudFieldDescriptor $field, int $index): string
    {
        $label = $field->humanLabel();

        return "'<p>{$label} {$index}</p>'";
    }
}
