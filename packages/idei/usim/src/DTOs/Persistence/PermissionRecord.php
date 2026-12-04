<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

/**
 * Immutable ORM-agnostic representation of an access-control permission.
 */
final readonly class PermissionRecord
{
    public function __construct(
        public string $name,
        public string $guardName = 'web',
        public int|string|null $id = null,
    ) {}

    public function compositeKey(): string
    {
        return "{$this->guardName}:{$this->name}";
    }

    public function identifier(): int|string
    {
        return $this->id ?? $this->compositeKey();
    }

    public function resolvedLabel(): string
    {
        $key = "permission.{$this->name}.name";
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? $translated : $this->name;
    }

    public function resolvedDescription(): string
    {
        $key = "permission.{$this->name}.description";
        $translated = t($key);

        return $translated !== $key ? $translated : '';
    }

    /**
     * @return array{
     *     id: int|string|null,
     *     name: string,
     *     guard_name: string
     * }
     */
    public function toDatasetItem(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'guard_name' => $this->guardName,
        ];
    }
}
