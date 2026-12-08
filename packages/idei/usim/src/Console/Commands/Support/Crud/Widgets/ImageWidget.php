<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Widgets;

use Idei\Usim\Attributes\Crud\CrudField;
use Idei\Usim\Components\Image;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use InvalidArgumentException;

/**
 * Single-component `Uploader` widget strategy for mutable screens (and `Image` on read-only screens),
 * supporting unconstrained `image` as well as fixed aspect ratios (`image_1_1`, `image_16_9`, `image(W:H)`).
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

    public function parameterizedTokens(): array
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
        $aspect = $parameterArg !== null
            ? $this->parseAspectArgument($property, $parameterArg)
            : null;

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
            aspect: $aspect,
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
            validationRules: $meta->rules ?? 'nullable|string|max:500',
            span: $meta->span ?? 2,
            readonly: $meta->readonly ?? false,
            storage: $meta->storage ?? 'uploads/images',
            aspect: $this->resolveReflectedAspect($property, $meta?->aspect),
            mutable: false,
            inList: $meta?->inList,
        );
    }

    public function inferValidationRules(string $phpType, bool $nullable): string
    {
        return 'nullable|string|max:500';
    }

    public function buildDtoAttributeMeta(CrudFieldDescriptor $field): array
    {
        $args = ["type: 'image'"];
        if ($field->aspect !== null) {
            $args[] = "aspect: '{$field->aspect}'";
        }
        if ($field->storage !== 'uploads/images') {
            $args[] = "storage: '{$field->storage}'";
        }

        return [
            'imports' => [CrudField::class],
            'attributes' => ['#[CrudField('.implode(', ', $args).')]'],
            'docblock' => null,
        ];
    }

    public function buildYamlBlock(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        if ($forceReadOnly || $field->readonly) {
            return $this->buildReadOnlyYamlBlock($field);
        }

        $uplName = $field->uploaderComponentName();
        $entries = [
            "span: {$field->span}",
            "label: .fields.{$field->snakeName}.label",
            "storage: {$field->storage}",
            'remove_action: clear_media',
        ];

        if ($field->aspect !== null) {
            $sizeLevel = $this->resolveUploaderSizeLevel($field->aspect);
            $entries[] = "aspect: \"{$field->aspect}\"";
            $entries[] = "allowed_types: ['image/*']";
            $entries[] = 'max_files: 1';
            $entries[] = 'multiple: false';
            $entries[] = 'max_size: 5';
            $entries[] = "size: {$sizeLevel}";
        } else {
            $entries[] = "allowed_types: ['image/*']";
            $entries[] = 'max_files: 1';
            $entries[] = 'multiple: false';
            $entries[] = 'max_size: 5';
        }

        return "- {$uplName}: { ".implode(', ', $entries).' }';
    }

    public function buildHydrateStatement(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        if ($forceReadOnly || $field->readonly) {
            return "\$this->{$field->componentName}->placeholderId('{$field->snakeName}-'.(\$dto->id ?? 'preview'))->src((string) (\$dto->{$field->property} ?? ''));";
        }

        return "\$this->{$field->uploaderComponentName()}->clear()->existingFile(\$dto->{$field->property});";
    }

    public function buildResetStatement(CrudFieldDescriptor $field): string
    {
        if ($field->readonly) {
            return "\$this->{$field->componentName}->placeholderId('{$field->snakeName}-new')->src('');";
        }

        return "\$this->{$field->uploaderComponentName()}->clear();";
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
            'es' => "'{$field->snakeName}' => ['label' => '{$label}'],",
            'en' => "'{$field->snakeName}' => ['label' => '{$label}'],",
        ];
    }

    public function buildSampleSeedValueExpr(CrudFieldDescriptor $field, int $index): string
    {
        return 'null';
    }

    private function resolveReflectedAspect(string $property, ?string $rawAspect): ?string
    {
        if ($rawAspect === null || trim($rawAspect) === '') {
            return null;
        }

        return $this->parseAspectArgument($property, $rawAspect);
    }

    private function parseAspectArgument(string $property, string $rawAspect): string
    {
        $trimmed = trim($rawAspect);
        if ($trimmed === '') {
            throw new InvalidArgumentException(
                "Empty aspect ratio argument for image field [{$property}]. Expected format like image(1:1), image(16:9), or image_16_9."
            );
        }

        if (preg_match('/^([1-9][0-9]?|100)\s*[:\/_]\s*([1-9][0-9]?|100)$/', $trimmed, $matches) !== 1) {
            throw new InvalidArgumentException(
                "Invalid aspect ratio [{$rawAspect}] for image field [{$property}]. Expected positive integer ratio W:H between 1 and 100 (e.g. '1:1', '16:9', '4:3')."
            );
        }

        return ((int) $matches[1]).':'.((int) $matches[2]);
    }

    private function buildReadOnlyYamlBlock(CrudFieldDescriptor $field): string
    {
        if ($field->aspect === null) {
            return "- {$field->componentName}: { span: {$field->span}, storage: {$field->storage}, width: 240px, height: 168px, rounded: 8, border: true, object_fit: contain, alt: .fields.{$field->snakeName}.label }";
        }

        [$imgWidth, $imgHeight] = $this->resolveImageDimensionsForAspect($field->aspect, 192);

        return "- {$field->componentName}: { span: {$field->span}, storage: {$field->storage}, width: {$imgWidth}px, height: {$imgHeight}px, rounded: 8, border: true, object_fit: cover, alt: .fields.{$field->snakeName}.label }";
    }

    private function resolveUploaderSizeLevel(string $aspect): int
    {
        [$wRatio, $hRatio] = $this->extractRatioPair($aspect);

        return $wRatio > $hRatio ? 3 : 2;
    }

    /**
     * Compute pixel dimensions for read-only `Image` preview matching a given aspect ratio string.
     *
     * @return array{0: int, 1: int}
     */
    private function resolveImageDimensionsForAspect(string $aspect, int $baseSize = 192): array
    {
        [$wRatio, $hRatio] = $this->extractRatioPair($aspect);
        if ($wRatio > $hRatio) {
            $wideBase = 256;

            return [$wideBase, max(1, (int) round($wideBase * ($hRatio / $wRatio)))];
        }

        if ($wRatio === $hRatio) {
            return [$baseSize, $baseSize];
        }

        return [max(1, (int) round($baseSize * ($wRatio / $hRatio))), $baseSize];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function extractRatioPair(string $aspect): array
    {
        $parts = explode(':', trim($aspect));
        if (count($parts) === 2 && is_numeric($parts[0]) && is_numeric($parts[1])) {
            $w = max(1, (int) $parts[0]);
            $h = max(1, (int) $parts[1]);

            return [$w, $h];
        }

        return [1, 1];
    }
}
