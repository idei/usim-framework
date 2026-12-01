<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Widgets;

use Idei\Usim\Attributes\Crud\CrudField;
use Idei\Usim\Components\Image;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;

/**
 * Single-image preview (`Image`) + upload (`Uploader`) composite widget strategy (`image`, `img`, `photo`, `avatar`).
 */
final class ImageWidget extends AbstractCrudWidget
{
    public function name(): string
    {
        return 'image';
    }

    public function fieldTokens(): array
    {
        return ['image', 'img', 'photo', 'avatar'];
    }

    public function componentSpec(): array
    {
        return ['img_', Image::class];
    }

    public function defaultSpan(): int
    {
        return 2;
    }

    public function isMutableInput(): bool
    {
        // Images are confirmed via Uploader in `onSaveDetail` rather than submitted as a UIRequest scalar.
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
        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snakeName,
            phpType: 'string',
            nullable: true,
            hasDefault: true,
            defaultValue: null,
            widget: 'image',
            componentName: 'img_'.$snakeName,
            componentClass: Image::class,
            validationRules: 'nullable|string|max:500',
            span: 2,
            mutable: false,
        );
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
        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snakeName,
            phpType: 'string',
            nullable: true,
            hasDefault: true,
            defaultValue: $defaultValue,
            widget: 'image',
            componentName: 'img_'.$snakeName,
            componentClass: Image::class,
            validationRules: ($meta !== null && $meta->rules !== null) ? $meta->rules : 'nullable|string|max:500',
            span: ($meta !== null && $meta->span !== null) ? $meta->span : 2,
            readonly: $meta !== null ? $meta->readonly : false,
            storage: $meta !== null ? $meta->storage : 'uploads/images',
            aspect: $meta !== null ? $meta->aspect : '1:1',
            mutable: false,
        );
    }

    public function inferValidationRules(string $phpType, bool $nullable): string
    {
        return 'nullable|string|max:500';
    }

    public function buildDtoAttributeMeta(CrudFieldDescriptor $field): array
    {
        return [
            'imports' => [CrudField::class],
            'attributes' => ["#[CrudField(type: 'image')]"],
            'docblock' => null,
        ];
    }

    public function buildYamlBlock(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        $isReadOnly = $forceReadOnly || $field->readonly;
        [$imgWidth, $imgHeight] = $this->resolveImageDimensionsForAspect($field->aspect, 192);

        if ($isReadOnly) {
            return "- {$field->componentName}: { span: {$field->span}, storage: {$field->storage}, width: {$imgWidth}px, height: {$imgHeight}px, rounded: 8, border: true, object_fit: cover, alt: .fields.{$field->snakeName}.label }";
        }

        $uplName = $field->uploaderComponentName();

        return <<<YAML
- cnt_media_{$field->snakeName}:
    span: {$field->span}
    appearance: subtle
    padding: m
    grid:
      cols: [{$imgWidth}px, auto]
      gap: xl
      align: end
      justify: start
      children:
        - {$field->componentName}: { storage: {$field->storage}, width: {$imgWidth}px, height: {$imgHeight}px, rounded: 8, border: true, object_fit: cover, alt: .fields.{$field->snakeName}.label }
        - {$uplName}: { label: .fields.{$field->snakeName}.upload_label, aspect: "{$field->aspect}", allowed_types: ['image/*'], max_files: 1, multiple: false, max_size: 5, size: 2 }
YAML;
    }

    public function buildHydrateStatement(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        $lines = [
            "\$this->{$field->componentName}->placeholderId('{$field->snakeName}-'.(\$dto->id ?? 'preview'))->src((string) (\$dto->{$field->property} ?? ''));",
        ];
        if (! $forceReadOnly && ! $field->readonly) {
            $lines[] = "\$this->{$field->uploaderComponentName()}->clear();";
        }

        return implode("\n", $lines);
    }

    public function buildResetStatement(CrudFieldDescriptor $field): string
    {
        $lines = [
            "\$this->{$field->componentName}->placeholderId('{$field->snakeName}-new')->src('');",
        ];
        if (! $field->readonly) {
            $lines[] = "\$this->{$field->uploaderComponentName()}->clear();";
        }

        return implode("\n", $lines);
    }

    public function buildClearErrorStatement(CrudFieldDescriptor $field): string
    {
        return '';
    }

    public function buildLangEntry(CrudFieldDescriptor $field): array
    {
        $label = $field->humanLabel();

        return [
            'group' => 'fields',
            'es' => "'{$field->snakeName}' => ['label' => '{$label}', 'upload_label' => 'Subir o reemplazar {$label}'],",
            'en' => "'{$field->snakeName}' => ['label' => '{$label}', 'upload_label' => 'Upload or replace {$label}'],",
        ];
    }

    public function buildSampleSeedValueExpr(CrudFieldDescriptor $field, int $index): string
    {
        return 'null';
    }

    /**
     * Compute pixel dimensions matching Uploader `size: 2` (`192px` base) for a given aspect ratio string.
     *
     * @return array{0: int, 1: int}
     */
    private function resolveImageDimensionsForAspect(string $aspect, int $baseSize = 192): array
    {
        $parts = explode(':', trim($aspect));
        if (count($parts) === 2 && is_numeric($parts[0]) && is_numeric($parts[1])) {
            $wRatio = (float) $parts[0];
            $hRatio = (float) $parts[1];
            if ($wRatio > 0 && $hRatio > 0) {
                if ($wRatio >= $hRatio) {
                    return [$baseSize, max(1, (int) round($baseSize * ($hRatio / $wRatio)))];
                }

                return [max(1, (int) round($baseSize * ($wRatio / $hRatio))), $baseSize];
            }
        }

        return [$baseSize, $baseSize];
    }
}
