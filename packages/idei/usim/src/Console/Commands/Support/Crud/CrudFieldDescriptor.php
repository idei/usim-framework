<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud;

/**
 * Normalized metadata for a single DTO property in a scaffolded Master-Detail CRUD screen.
 */
final readonly class CrudFieldDescriptor
{
    /**
     * @param  'string'|'int'|'float'|'bool'|'array'  $phpType
     * @param  string  $widget  Registered widget name (e.g. 'text', 'richtext', 'label', 'enum', 'image', 'belongs_to', 'belongs_to_many', or custom)
     * @param  class-string  $componentClass
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        public string $property,
        public string $snakeName,
        public string $phpType,
        public bool $nullable,
        public bool $hasDefault,
        public mixed $defaultValue,
        public string $widget,
        public string $componentName,
        public string $componentClass,
        public string $validationRules,
        public int $span = 2,
        public bool $readonly = false,
        public ?string $relatedServiceFqcn = null,
        public bool $searchable = true,
        public int $maxHeight = 240,
        public string $storage = 'uploads/images',
        public ?string $aspect = null,
        public bool $mutable = true,
        public ?string $enumFqcn = null,
        public bool $isBackedEnumProperty = false,
        public ?string $toolbar = null,
        public ?string $variant = null,
        public ?string $style = null,
        public ?bool $inList = null,
        public array $extra = [],
        public ?int $maxLength = null,
        public ?int $minLength = null,
        public ?string $pattern = null,
        public bool $unique = false,
        public bool $index = false,
    ) {}

    public function withModifiers(
        ?int $maxLength = null,
        ?int $minLength = null,
        ?string $pattern = null,
        bool $unique = false,
        bool $index = false,
        ?string $validationRules = null,
    ): self {
        return new self(
            property: $this->property,
            snakeName: $this->snakeName,
            phpType: $this->phpType,
            nullable: $this->nullable,
            hasDefault: $this->hasDefault,
            defaultValue: $this->defaultValue,
            widget: $this->widget,
            componentName: $this->componentName,
            componentClass: $this->componentClass,
            validationRules: $validationRules ?? $this->validationRules,
            span: $this->span,
            readonly: $this->readonly,
            relatedServiceFqcn: $this->relatedServiceFqcn,
            searchable: $this->searchable,
            maxHeight: $this->maxHeight,
            storage: $this->storage,
            aspect: $this->aspect,
            mutable: $this->mutable,
            enumFqcn: $this->enumFqcn,
            isBackedEnumProperty: $this->isBackedEnumProperty,
            toolbar: $this->toolbar,
            variant: $this->variant,
            style: $this->style,
            inList: $this->inList,
            extra: $this->extra,
            maxLength: $maxLength ?? $this->maxLength,
            minLength: $minLength ?? $this->minLength,
            pattern: $pattern ?? $this->pattern,
            unique: $unique || $this->unique,
            index: $index || $this->index,
        );
    }

    public function humanLabel(): string
    {
        $clean = (string) preg_replace('/_(id|ids)$/', '', $this->snakeName);

        return ucwords(str_replace('_', ' ', $clean));
    }

    public function isRelation(): bool
    {
        return $this->widget === 'belongs_to' || $this->widget === 'belongs_to_many';
    }

    public function isImage(): bool
    {
        return $this->widget === 'image';
    }

    public function isEnum(): bool
    {
        return $this->widget === 'enum' && $this->enumFqcn !== null;
    }

    public function isDisplayOnly(): bool
    {
        return ! $this->mutable || $this->readonly;
    }

    public function uploaderComponentName(): string
    {
        return 'upl_'.$this->snakeName;
    }
}
