<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Widgets;

use Idei\Usim\Attributes\Crud\CrudField;
use Idei\Usim\Components\Input;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;

/**
 * Reusable strategy for HTML `<input>` field flavors
 * (`text`, `email`, `password`, `url`, `tel`, `date`, `datetime`, `time`, `color`).
 */
final class InputWidget extends AbstractCrudWidget
{
    /**
     * @param  list<string>  $tokens
     */
    public function __construct(
        private readonly string $widgetName,
        private readonly array $tokens,
        private readonly string $htmlInputType,
        private readonly string $validationSuffix = 'string|max:255',
        private readonly bool $emitCrudFieldAttribute = false,
        private readonly ?string $sampleKind = null,
    ) {}

    public function name(): string
    {
        return $this->widgetName;
    }

    public function fieldTokens(): array
    {
        return $this->tokens;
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
        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snakeName,
            phpType: 'string',
            nullable: $nullable,
            hasDefault: $nullable,
            defaultValue: null,
            widget: $this->widgetName,
            componentName: 'input_'.$snakeName,
            componentClass: Input::class,
            validationRules: $this->inferValidationRules('string', $nullable),
            span: 1,
        );
    }

    public function inferValidationRules(string $phpType, bool $nullable): string
    {
        $presence = $nullable ? 'nullable' : 'required';

        return "{$presence}|{$this->validationSuffix}";
    }

    public function buildDtoAttributeMeta(CrudFieldDescriptor $field): array
    {
        if (! $this->emitCrudFieldAttribute) {
            return parent::buildDtoAttributeMeta($field);
        }

        return [
            'imports' => [CrudField::class],
            'attributes' => ["#[CrudField(type: '{$this->widgetName}')]"],
            'docblock' => null,
        ];
    }

    public function buildRequestRuleExpression(CrudFieldDescriptor $field): array
    {
        if ($field->pattern === null || trim($field->pattern) === '') {
            return parent::buildRequestRuleExpression($field);
        }

        $parts = array_values(array_filter(
            explode('|', $field->validationRules),
            static fn (string $rule): bool => $rule !== '',
        ));
        $delimited = '/'.str_replace('/', '\/', $field->pattern).'/u';
        $parts[] = "regex:{$delimited}";

        $exported = array_map(
            static fn (string $rule): string => var_export($rule, true),
            $parts,
        );

        return [
            'rule' => '['.implode(', ', $exported).']',
            'imports' => [],
        ];
    }

    public function buildYamlBlock(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        $isReadOnly = $forceReadOnly || $field->readonly;
        $required = (! $field->nullable && ! $isReadOnly) ? 'true' : 'false';
        $readonly = $isReadOnly ? ', readonly: true' : '';
        $minLength = $field->minLength !== null ? ", minlength: {$field->minLength}" : '';
        $maxLength = $field->maxLength !== null ? ", maxlength: {$field->maxLength}" : '';
        $pattern = '';
        if ($field->pattern !== null && trim($field->pattern) !== '') {
            $yamlEscaped = str_replace("'", "''", $field->pattern);
            $pattern = ", pattern: '{$yamlEscaped}'";
        }

        return "- {$field->componentName}: { span: {$field->span}, type: {$this->htmlInputType}, required: {$required}, width: full{$minLength}{$maxLength}{$pattern}{$readonly} }";
    }

    public function buildSampleSeedValueExpr(CrudFieldDescriptor $field, int $index): string
    {
        $day = str_pad((string) min(28, $index + 9), 2, '0', STR_PAD_LEFT);

        return match ($this->sampleKind) {
            'email' => "'sample{$index}@example.com'",
            'url' => "'https://example.com/item-{$index}'",
            'tel' => "'+1-555-010{$index}'",
            'date' => "'2026-01-{$day}'",
            'datetime' => "'2026-01-{$day}T10:30'",
            'time' => "'09:30'",
            'color' => match ($index % 3) {
                1 => "'#3b82f6'",
                2 => "'#10b981'",
                default => "'#f59e0b'",
            },
            default => parent::buildSampleSeedValueExpr($field, $index),
        };
    }
}
