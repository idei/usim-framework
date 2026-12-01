<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Widgets;

use Idei\Usim\Attributes\Crud\CrudField;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;

/**
 * Display-only `NewLabel` widget strategy (`label`, `badge`, `pill`, `chip`, `tag`).
 *
 * Excluded from `UIRequest` validation and preserved on update so read-only/computed
 * status or summary badges render cleanly inside Master-Detail screens.
 */
final class LabelWidget extends AbstractCrudWidget
{
    public function name(): string
    {
        return 'label';
    }

    public function fieldTokens(): array
    {
        return ['label', 'badge', 'pill', 'chip', 'tag'];
    }

    public function componentSpec(): array
    {
        return ['lbl_', NewLabel::class];
    }

    public function isMutableInput(): bool
    {
        return false;
    }

    public function buildDescriptorFromSpec(
        string $property,
        string $snakeName,
        string $rawToken,
        bool $nullable,
        ?string $parameterArg = null,
        string $defaultServicesNamespace = 'App\\Services',
    ): CrudFieldDescriptor {
        $normalized = strtolower($rawToken);
        $variant = in_array($normalized, ['badge', 'pill', 'chip', 'tag'], true) ? $normalized : 'text';
        $style = $variant !== 'text' ? 'info' : 'default';

        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snakeName,
            phpType: 'string',
            nullable: true,
            hasDefault: true,
            defaultValue: null,
            widget: 'label',
            componentName: 'lbl_'.$snakeName,
            componentClass: NewLabel::class,
            validationRules: 'nullable|string|max:255',
            span: 1,
            readonly: true,
            mutable: false,
            variant: $variant,
            style: $style,
        );
    }

    public function inferValidationRules(string $phpType, bool $nullable): string
    {
        return 'nullable|string|max:255';
    }

    public function buildDtoAttributeMeta(CrudFieldDescriptor $field): array
    {
        $args = ["type: 'label'", 'readonly: true'];
        if ($field->variant !== null && $field->variant !== 'text') {
            $args[] = "variant: '{$field->variant}'";
        }
        if ($field->style !== null && $field->style !== 'default') {
            $args[] = "style: '{$field->style}'";
        }

        return [
            'imports' => [CrudField::class],
            'attributes' => ['#[CrudField('.implode(', ', $args).')]'],
            'docblock' => null,
        ];
    }

    public function buildYamlBlock(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        $parts = ["span: {$field->span}"];
        if ($field->variant !== null && $field->variant !== 'text') {
            $parts[] = "variant: {$field->variant}";
        }
        if ($field->style !== null && $field->style !== 'default') {
            $parts[] = "style: {$field->style}";
        }
        $parts[] = 'align: center';

        return "- {$field->componentName}: { ".implode(', ', $parts).' }';
    }

    public function buildHydrateStatement(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        if ($field->nullable) {
            return "\$this->{$field->componentName}->text(\$dto->{$field->property} !== null && \$dto->{$field->property} !== '' ? (string) \$dto->{$field->property} : \$this->t('.labels.{$field->snakeName}'));";
        }

        return "\$this->{$field->componentName}->text(\$dto->{$field->property} !== '' ? (string) \$dto->{$field->property} : \$this->t('.labels.{$field->snakeName}'));";
    }

    public function buildResetStatement(CrudFieldDescriptor $field): string
    {
        return "\$this->{$field->componentName}->text(\$this->t('.labels.{$field->snakeName}'));";
    }

    public function buildClearErrorStatement(CrudFieldDescriptor $field): string
    {
        return '';
    }

    public function buildLangEntry(CrudFieldDescriptor $field): array
    {
        $label = $field->humanLabel();

        return [
            'group' => 'labels',
            'es' => "'{$field->snakeName}' => '{$label}',",
            'en' => "'{$field->snakeName}' => '{$label}',",
        ];
    }
}
