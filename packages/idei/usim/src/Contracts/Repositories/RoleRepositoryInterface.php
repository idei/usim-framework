<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts\Repositories;

use Idei\Usim\DTOs\Persistence\RoleRecord;

/**
 * ORM-agnostic repository port for managing global and unit-scoped roles, their USIM settings, and permission grants.
 */
interface RoleRepositoryInterface
{
    /**
     * List global roles (`unitId === null`) ordered by priority ascending, then alphabetically by name.
     *
     * @return list<RoleRecord>
     */
    public function all(?string $guardName = null): array;

    /**
     * List roles available within a specific unit (unit-scoped roles, plus global roles when `$includeGlobal` is true).
     *
     * @return list<RoleRecord>
     */
    public function allForUnit(int|string $unitIdOrSlug, ?string $guardName = 'web', bool $includeGlobal = true): array;

    public function find(int|string $idOrName, ?string $guardName = null): ?RoleRecord;

    /**
     * Find a global role (`unitId === null`) by name and guard.
     */
    public function findByName(string $name, string $guardName = 'web'): ?RoleRecord;

    /**
     * Find a role scoped to a specific unit, optionally falling back to a global role with the same name.
     */
    public function findByNameForUnit(
        string $name,
        int|string $unitIdOrSlug,
        string $guardName = 'web',
        bool $fallbackToGlobal = false,
    ): ?RoleRecord;

    /**
     * Create or update a role's metadata (global when `unitId`/`unitSlug` are null; unit-scoped otherwise).
     */
    public function upsert(RoleRecord $role): RoleRecord;

    /**
     * Replace the full set of permissions assigned to the target role (scoped to the role's guard).
     *
     * @param  list<int|string>  $permissionIdsOrNames
     */
    public function syncPermissions(int|string $roleIdOrName, array $permissionIdsOrNames, ?string $guardName = null): ?RoleRecord;

    public function delete(int|string $idOrName, ?string $guardName = null): bool;
}
