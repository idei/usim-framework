<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Widgets;

use Idei\Usim\Attributes\Crud\BelongsTo;
use Idei\Usim\Components\Select;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * 1:N relational `Select` widget strategy (`one(Service)`, `belongsTo(Service)`, `belongs_to(Service)`).
 */
final class BelongsToWidget extends AbstractCrudWidget
{
    public function name(): string
    {
        return 'belongs_to';
    }

    public function parameterizedTokens(): array
    {
        return ['one', 'belongsto', 'belongs_to'];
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
        $rawTarget = $parameterArg !== null ? trim($parameterArg) : '';
        if ($rawTarget === '') {
            throw new InvalidArgumentException(
                "Missing target Service inside {$rawToken}(...) for field [{$property}]."
            );
        }

        $targetService = self::resolveServiceFqcn($rawTarget, $defaultServicesNamespace);

        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snakeName,
            phpType: 'string',
            nullable: $nullable,
            hasDefault: true,
            defaultValue: null,
            widget: 'belongs_to',
            componentName: 'sel_'.$snakeName,
            componentClass: Select::class,
            validationRules: $this->inferValidationRules('string', $nullable),
            span: 1,
            relatedServiceFqcn: $targetService,
            searchable: true,
        );
    }

    public function inferValidationRules(string $phpType, bool $nullable): string
    {
        return $nullable ? 'nullable|string' : 'required|string';
    }

    public function buildDtoAttributeMeta(CrudFieldDescriptor $field): array
    {
        if ($field->relatedServiceFqcn === null) {
            return parent::buildDtoAttributeMeta($field);
        }

        $relShort = class_basename($field->relatedServiceFqcn);

        return [
            'imports' => [BelongsTo::class, $field->relatedServiceFqcn],
            'attributes' => ["#[BelongsTo({$relShort}::class)]"],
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
        return "\$this->{$field->componentName}->value(\$dto->{$field->property} !== null ? (string) \$dto->{$field->property} : '');";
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
        return 'null';
    }

    public static function resolveServiceFqcn(string $rawService, string $defaultNamespace = 'App\\Services'): string
    {
        $trimmed = ltrim(trim($rawService), '\\');
        if ($trimmed === '') {
            throw new InvalidArgumentException('Service class name cannot be empty.');
        }

        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(?:[\/\\\\][a-zA-Z_][a-zA-Z0-9_]*)*$/', $trimmed) !== 1) {
            throw new InvalidArgumentException(
                "Invalid service reference [{$rawService}]. Use a valid class name or path such as 'Catalog/CategoryService'."
            );
        }

        $normalized = str_replace('/', '\\', $trimmed);
        if (class_exists($normalized) && is_subclass_of($normalized, Model::class)) {
            return self::resolveServiceForModelClass($normalized, $defaultNamespace);
        }

        if (class_exists($normalized) || interface_exists($normalized)) {
            return $normalized;
        }

        $prefixed = rtrim($defaultNamespace, '\\').'\\'.$normalized;
        if (class_exists($prefixed) || interface_exists($prefixed)) {
            return $prefixed;
        }

        $modelCandidate = 'App\\Models\\'.$normalized;
        if (class_exists($modelCandidate) && is_subclass_of($modelCandidate, Model::class)) {
            return self::resolveServiceForModelClass($modelCandidate, $defaultNamespace);
        }

        return str_starts_with($normalized, 'App\\') || str_starts_with($normalized, 'Idei\\') || str_starts_with($normalized, 'Tests\\')
            ? $normalized
            : $prefixed;
    }

    /**
     * Resolve an existing `Listable` Service or planned `*LookupService` for an Eloquent Model class.
     *
     * @param  class-string<Model>  $modelFqcn
     */
    private static function resolveServiceForModelClass(string $modelFqcn, string $defaultNamespace): string
    {
        $baseNs = rtrim($defaultNamespace, '\\');
        $relative = str_starts_with($modelFqcn, 'App\\Models\\')
            ? substr($modelFqcn, strlen('App\\Models\\'))
            : class_basename($modelFqcn);

        $parts = explode('\\', $relative);
        $short = (string) array_pop($parts);
        $subNs = $parts !== [] ? implode('\\', $parts).'\\' : '';

        $candidates = array_values(array_unique([
            "{$baseNs}\\{$subNs}{$short}Service",
            "{$baseNs}\\{$short}Service",
            "{$baseNs}\\{$subNs}{$short}LookupService",
            "{$baseNs}\\{$short}LookupService",
        ]));

        foreach ($candidates as $candidate) {
            if (class_exists($candidate)) {
                return $candidate;
            }
        }

        return "{$baseNs}\\{$subNs}{$short}LookupService";
    }
}
