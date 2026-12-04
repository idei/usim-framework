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

    public function translationKey(): string
    {
        return "unit.{$this->slug}.display_name";
    }

    public function resolvedDisplayName(): string
    {
        $key = $this->translationKey();
        $translated = t($key);

        if ($translated !== '' && $translated !== $key) {
            return $translated;
        }

        return ucfirst($this->slug);
    }

    public function resolvedDescription(): string
    {
        $key = "unit.{$this->slug}.description";
        $translated = t($key);

        return $translated !== $key ? $translated : '';
    }

    /**
     * @return array{
     *     id: int|string|null,
     *     slug: string,
     *     type: ?string,
     *     parent_slug: ?string,
     *     parent_id: int|string|null
     * }
     */
    public function toDatasetItem(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'type' => $this->type,
            'parent_slug' => $this->parentSlug,
            'parent_id' => $this->parentId,
        ];
    }
}
