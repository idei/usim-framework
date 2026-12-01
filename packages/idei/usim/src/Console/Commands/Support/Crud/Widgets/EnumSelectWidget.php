<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Widgets;

use BackedEnum;
use Idei\Usim\Attributes\Crud\CrudField;
use Idei\Usim\Components\Select;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Static `Select` widget strategy backed by a PHP `BackedEnum` (`enum(EnumClass)` or reflected BackedEnum property).
 */
final class EnumSelectWidget extends AbstractCrudWidget
{
    public function name(): string
    {
        return 'enum';
    }

    public function parameterizedTokens(): array
    {
        return ['enum'];
    }

    public function componentSpec(): array
    {
        return ['sel_', Select::class];
    }

    public function buildDescriptorFromSpec(
        string $property,
        string $snakeName,
        string $rawToken,
        bool $nullable,
        ?string $parameterArg = null,
        string $defaultServicesNamespace = 'App\\Services',
    ): CrudFieldDescriptor {
        $rawEnum = $parameterArg !== null ? trim($parameterArg) : '';
        if ($rawEnum === '') {
            throw new InvalidArgumentException(
                "Missing BackedEnum class inside enum(...) for field [{$property}]."
            );
        }

        $enumFqcn = $this->resolveEnumFqcn($rawEnum);

        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snakeName,
            phpType: 'string',
            nullable: $nullable,
            hasDefault: $nullable,
            defaultValue: null,
            widget: 'enum',
            componentName: 'sel_'.$snakeName,
            componentClass: Select::class,
            validationRules: $this->inferValidationRules('string', $nullable),
            span: 1,
            enumFqcn: $enumFqcn,
        );
    }

    public function inferValidationRules(string $phpType, bool $nullable): string
    {
        return $nullable ? 'nullable|string' : 'required|string';
    }

    public function buildRequestRuleExpression(CrudFieldDescriptor $field): array
    {
        if ($field->enumFqcn === null) {
            return parent::buildRequestRuleExpression($field);
        }

        $presence = $field->nullable ? 'nullable' : 'required';
        $enumShort = class_basename($field->enumFqcn);

        return [
            'rule' => "['{$presence}', Rule::enum({$enumShort}::class)]",
            'imports' => [Rule::class, $field->enumFqcn],
        ];
    }

    public function buildDtoAttributeMeta(CrudFieldDescriptor $field): array
    {
        if ($field->enumFqcn === null) {
            return parent::buildDtoAttributeMeta($field);
        }

        $enumShort = class_basename($field->enumFqcn);

        return [
            'imports' => [CrudField::class, $field->enumFqcn],
            'attributes' => ["#[CrudField(type: 'enum', enum: {$enumShort}::class)]"],
            'docblock' => null,
        ];
    }

    public function buildYamlBlock(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        $isReadOnly = $forceReadOnly || $field->readonly;
        $searchable = $field->searchable ? 'true' : 'false';
        $required = (! $field->nullable && ! $isReadOnly) ? 'true' : 'false';
        $disabled = $isReadOnly ? ', disabled: true' : '';

        return "- {$field->componentName}: { span: {$field->span}, searchable: {$searchable}, required: {$required}, width: full{$disabled} }";
    }

    public function buildHydrateStatement(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        if ($field->isBackedEnumProperty) {
            if ($field->nullable) {
                return "\$this->{$field->componentName}->value(\$dto->{$field->property} !== null ? (string) \$dto->{$field->property}->value : '');";
            }

            return "\$this->{$field->componentName}->value((string) \$dto->{$field->property}->value);";
        }

        if ($field->nullable) {
            return "\$this->{$field->componentName}->value(\$dto->{$field->property} !== null ? (string) \$dto->{$field->property} : '');";
        }

        return "\$this->{$field->componentName}->value((string) \$dto->{$field->property});";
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
            'es' => "'{$field->snakeName}' => ['label' => '{$label}', 'placeholder' => 'Seleccionar {$label}...'],",
            'en' => "'{$field->snakeName}' => ['label' => '{$label}', 'placeholder' => 'Select {$label}...'],",
        ];
    }

    public function buildSampleSeedValueExpr(CrudFieldDescriptor $field, int $index): string
    {
        if ($field->enumFqcn !== null && enum_exists($field->enumFqcn) && is_subclass_of($field->enumFqcn, BackedEnum::class)) {
            $cases = $field->enumFqcn::cases();
            if ($cases !== []) {
                $case = $cases[($index - 1) % count($cases)];

                return var_export((string) $case->value, true);
            }
        }

        return $field->nullable ? 'null' : "''";
    }

    private function resolveEnumFqcn(string $rawEnum): string
    {
        $trimmed = ltrim(trim($rawEnum), '\\');
        if ($trimmed === '' || preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(?:[\/\\\\][a-zA-Z_][a-zA-Z0-9_]*)*$/', $trimmed) !== 1) {
            throw new InvalidArgumentException(
                "Invalid enum reference [{$rawEnum}]. Use a valid BackedEnum class or path such as 'OrderStatus' or 'Idei\\Usim\\Enums\\Style'."
            );
        }

        $normalized = str_replace('/', '\\', $trimmed);
        if (enum_exists($normalized)) {
            return $normalized;
        }

        $prefixed = 'App\\Enums\\'.$normalized;
        if (enum_exists($prefixed)) {
            return $prefixed;
        }

        return str_starts_with($normalized, 'App\\') || str_starts_with($normalized, 'Idei\\') || str_starts_with($normalized, 'Tests\\')
            ? $normalized
            : $prefixed;
    }
}
