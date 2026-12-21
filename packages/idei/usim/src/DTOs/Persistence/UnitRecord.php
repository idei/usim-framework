<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

/**
 * Immutable ORM-agnostic representation of an organizational unit (team).
 */
final readonly class UnitRecord
{
    public function __construct(
        public string $slug,
        public ?string $type = null,
        public ?string $parentSlug = null,
        public int|string|null $id = null,
        public int|string|null $parentId = null,
        public ?string $name = null,
        public ?string $description = null,
        public ?string $icon = null,
        public int|string|null $createdBy = null,
        public bool $isPredefined = true,
    ) {}

    public function identifier(): int|string
    {
        return $this->id ?? $this->slug;
    }

    public function isSystem(): bool
    {
        return $this->type === 'system' || in_array($this->slug, ['main', 'lobby'], true);
    }

    public function isOperational(): bool
    {
        return ! $this->isSystem();
    }

    public function isUserCreated(): bool
    {
        return ! $this->isPredefined && ! $this->isSystem() && $this->createdBy !== null;
    }

    public function translationKey(): string
    {
        return "unit.{$this->slug}.display_name";
    }

    public function resolvedDisplayName(): string
    {
        if ($this->name !== null && trim($this->name) !== '') {
            return trim($this->name);
        }

        $key = $this->translationKey();
        $translated = t($key);

        if ($translated !== '' && $translated !== $key) {
            return $translated;
        }

        return ucfirst($this->slug);
    }

    public function resolvedDescription(): string
    {
        if ($this->description !== null && trim($this->description) !== '') {
            return trim($this->description);
        }

        $key = "unit.{$this->slug}.description";
        $translated = t($key);

        return $translated !== $key ? $translated : '';
    }

    public function resolvedIcon(string $fallback = 'layout-grid'): string
    {
        return $this->icon !== null && trim($this->icon) !== '' ? trim($this->icon) : $fallback;
    }

    /**
     * @return array{
     *     id: int|string|null,
     *     slug: string,
     *     name: ?string,
     *     description: ?string,
     *     icon: ?string,
     *     type: ?string,
     *     parent_slug: ?string,
     *     parent_id: int|string|null,
     *     created_by: int|string|null,
     *     is_predefined: bool
     * }
     */
    public function toDatasetItem(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'icon' => $this->icon,
            'type' => $this->type,
            'parent_slug' => $this->parentSlug,
            'parent_id' => $this->parentId,
            'created_by' => $this->createdBy,
            'is_predefined' => $this->isPredefined,
        ];
    }
}
