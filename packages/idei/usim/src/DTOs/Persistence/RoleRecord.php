<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

/**
 * Immutable ORM-agnostic representation of a role, its USIM settings, optional unit scope, and assigned permissions.
 */
final readonly class RoleRecord
{
    /**
     * @param  list<string>  $permissionNames
     * @param  list<int|string>  $permissionIds
     */
    public function __construct(
        public string $name,
        public string $guardName = 'web',
        public string $homeScreen = 'home',
        public int $priority = 100,
        public array $permissionNames = [],
        public array $permissionIds = [],
        public int|string|null $id = null,
        public int|string|null $unitId = null,
        public ?string $unitSlug = null,
    ) {}

    public function isGlobal(): bool
    {
        return $this->unitId === null && ($this->unitSlug === null || trim($this->unitSlug) === '');
    }

    public function unitScopeKey(): ?string
    {
        if ($this->unitSlug !== null && trim($this->unitSlug) !== '') {
            return trim($this->unitSlug);
        }

        if ($this->unitId !== null && trim((string) $this->unitId) !== '') {
            return trim((string) $this->unitId);
        }

        return null;
    }

    public function compositeKey(): string
    {
        $scope = $this->unitScopeKey();
        if ($scope !== null) {
            return "{$this->guardName}@{$scope}:{$this->name}";
        }

        return "{$this->guardName}:{$this->name}";
    }

    public function identifier(): int|string
    {
        return $this->id ?? $this->compositeKey();
    }

    public function isSystemRole(?string $defaultRegisteringRole = null): bool
    {
        $systemRoles = ['root', 'guest'];
        if ($defaultRegisteringRole !== null && trim($defaultRegisteringRole) !== '') {
            $systemRoles[] = trim($defaultRegisteringRole);
        }

        return in_array($this->name, $systemRoles, true);
    }

    public function resolvedDisplayName(): string
    {
        $key = "role.{$this->name}.name";
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? $translated : $this->name;
    }

    public function resolvedDescription(): string
    {
        $key = "role.{$this->name}.description";
        $translated = t($key);

        return $translated !== $key ? $translated : '';
    }

    public function formattedHomeScreen(): string
    {
        $raw = trim($this->homeScreen);
        if ($raw === '') {
            return '-';
        }

        return str_replace(['App\\UI\\Screens\\', 'Idei\\Usim\\Screens\\'], '', $raw);
    }

    /**
     * @return array{
     *     id: int|string|null,
     *     name: string,
     *     guard_name: string,
     *     home_screen: string,
     *     priority: int,
     *     unit_id: int|string|null,
     *     unit_slug: ?string,
     *     permissions: list<string>
     * }
     */
    public function toDatasetItem(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'guard_name' => $this->guardName,
            'home_screen' => $this->homeScreen,
            'priority' => $this->priority,
            'unit_id' => $this->unitId,
            'unit_slug' => $this->unitSlug,
            'permissions' => $this->permissionNames,
        ];
    }
}
