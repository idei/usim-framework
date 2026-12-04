<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts\Repositories;

use Idei\Usim\DTOs\Persistence\RoleRecord;

/**
 * ORM-agnostic repository port for managing roles, their USIM settings, and their permission grants.
 */
interface RoleRepositoryInterface
{
    /**
     * List roles ordered by priority ascending, then alphabetically by name.
     *
     * @return list<RoleRecord>
     */
    public function all(?string $guardName = null): array;

    public function find(int|string $idOrName, ?string $guardName = null): ?RoleRecord;

    public function findByName(string $name, string $guardName = 'web'): ?RoleRecord;

    /**
     * Create or update a role's metadata (name, guardName, homeScreen, priority).
     * Existing permission assignments are preserved unless the role is newly created with initial permissions.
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
