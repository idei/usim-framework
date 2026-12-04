<?php

declare(strict_types=1);

// @usim: feature="admin", type="service"

namespace App\Services\Role;

use App\Models\Device;
use Idei\Usim\Contracts\Repositories\PermissionRepositoryInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\DTOs\Persistence\PermissionRecord;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Support\UsimConfig;
use Spatie\Permission\Models\Permission;

class RoleService
{
    protected RoleListingService $roleListingService;

    protected RoleRepositoryInterface $roleRepository;

    protected PermissionRepositoryInterface $permissionRepository;

    public function __construct(
        ?RoleListingService $roleListingService = null,
        ?RoleRepositoryInterface $roleRepository = null,
        ?PermissionRepositoryInterface $permissionRepository = null,
    ) {
        $this->roleListingService = $roleListingService ?? app(RoleListingService::class);
        $this->roleRepository = $roleRepository ?? app(RoleRepositoryInterface::class);
        $this->permissionRepository = $permissionRepository ?? app(PermissionRepositoryInterface::class);
    }

    /**
     * @param  array<string>  $excludedGuards
     * @return list<UsimRole>
     */
    public function getAllowedRoles(
        bool $excludeSystemRoles = true,
        array $excludedGuards = [],
    ): array {
        $systemRoles = ['root', 'guest', config('usim.default_registering_role')];
        $roles = $this->roleListingService->sortBy('priority');

        if ($excludedGuards !== []) {
            $roles = array_values(array_filter(
                $roles,
                static fn (UsimRole $role): bool => ! in_array($role->guard_name, $excludedGuards, true)
            ));
        }

        if ($excludeSystemRoles) {
            $roles = array_values(array_filter(
                $roles,
                static fn (UsimRole $role): bool => ! in_array($role->name, $systemRoles, true)
            ));
        }

        return array_values($roles);
    }

    /**
     * @return list<UsimRole>
     */
    public function getRolesForActor(string $actorClass, bool $excludeSystemRoles = true): array
    {
        $targetGuard = match ($actorClass) {
            Device::class => 'device',
            default => 'web',
        };

        $filtered = array_filter(
            $this->roleListingService->sortBy('priority'),
            static fn (UsimRole $role): bool => $role->guard_name === $targetGuard
        );

        if ($excludeSystemRoles) {
            /** @var UsimConfig $usimConfig */
            $usimConfig = app(UsimConfig::class);
            $systemRoles = ['root', 'guest', $usimConfig->defaultRegisteringRole];

            $filtered = array_filter(
                $filtered,
                static fn (UsimRole $role): bool => ! in_array($role->name, $systemRoles, true)
            );
        }

        return array_values($filtered);
    }

    /**
     * @return list<int|string>
     */
    public function getPermissionIds(UsimRole|RoleRecord|int|string $role): array
    {
        if ($role instanceof UsimRole && $role->relationLoaded('permissions')) {
            /** @var list<int|string> $loadedIds */
            $loadedIds = $role->permissions
                ->pluck('id')
                ->map(static fn (mixed $id): int|string => is_numeric($id) ? (int) $id : (is_string($id) ? $id : ''))
                ->values()
                ->toArray();

            return $loadedIds;
        }

        $record = $this->resolveRoleRecord($role);

        return $record !== null ? $record->permissionIds : [];
    }

    public function togglePermission(
        UsimRole|RoleRecord|int|string $role,
        Permission|PermissionRecord|int|string $permission,
    ): bool {
        $roleRecord = $this->resolveRoleRecord($role);
        $permRecord = $this->resolvePermissionRecord($permission, $roleRecord?->guardName);

        if ($roleRecord === null || $permRecord === null) {
            return false;
        }

        $hasPermission = in_array($permRecord->name, $roleRecord->permissionNames, true);
        $nextPermissions = $hasPermission
            ? array_values(array_filter($roleRecord->permissionNames, static fn (string $n): bool => $n !== $permRecord->name))
            : array_values(array_unique([...$roleRecord->permissionNames, $permRecord->name]));

        $this->roleRepository->syncPermissions($roleRecord->identifier(), $nextPermissions, $roleRecord->guardName);
        $this->refreshRoleModelRelation($role);

        return ! $hasPermission;
    }

    public function addPermission(
        UsimRole|RoleRecord|int|string $role,
        Permission|PermissionRecord|int|string $permission,
    ): bool {
        $roleRecord = $this->resolveRoleRecord($role);
        $permRecord = $this->resolvePermissionRecord($permission, $roleRecord?->guardName);

        if ($roleRecord === null || $permRecord === null) {
            return false;
        }

        $nextPermissions = array_values(array_unique([...$roleRecord->permissionNames, $permRecord->name]));
        $this->roleRepository->syncPermissions($roleRecord->identifier(), $nextPermissions, $roleRecord->guardName);
        $this->refreshRoleModelRelation($role);

        return true;
    }

    public function removePermission(
        UsimRole|RoleRecord|int|string $role,
        Permission|PermissionRecord|int|string $permission,
    ): bool {
        $roleRecord = $this->resolveRoleRecord($role);
        $permRecord = $this->resolvePermissionRecord($permission, $roleRecord?->guardName);

        if ($roleRecord === null || $permRecord === null) {
            return false;
        }

        $nextPermissions = array_values(array_filter(
            $roleRecord->permissionNames,
            static fn (string $n): bool => $n !== $permRecord->name
        ));

        $this->roleRepository->syncPermissions($roleRecord->identifier(), $nextPermissions, $roleRecord->guardName);
        $this->refreshRoleModelRelation($role);

        return true;
    }

    /**
     * @param  list<int|string>  $permissionIds
     * @return list<int|string>
     */
    public function syncPermissions(UsimRole|RoleRecord|int|string $role, array $permissionIds): array
    {
        $roleRecord = $this->resolveRoleRecord($role);
        if ($roleRecord === null) {
            return [];
        }

        $updated = $this->roleRepository->syncPermissions($roleRecord->identifier(), $permissionIds, $roleRecord->guardName);
        $this->refreshRoleModelRelation($role);

        return $updated !== null ? $updated->permissionIds : [];
    }

    public function findRole(UsimRole|int|string $role): ?UsimRole
    {
        if ($role instanceof UsimRole) {
            return $role;
        }

        /** @var UsimRole|null $found */
        $found = UsimRole::find($role) ?? UsimRole::query()->where('name', (string) $role)->first();

        return $found;
    }

    public function findPermission(Permission|int|string $permission): ?Permission
    {
        if ($permission instanceof Permission) {
            return $permission;
        }

        /** @var Permission|null $found */
        $found = Permission::find($permission) ?? Permission::query()->where('name', (string) $permission)->first();

        return $found;
    }

    private function resolveRoleRecord(UsimRole|RoleRecord|int|string $role): ?RoleRecord
    {
        if ($role instanceof RoleRecord) {
            return $this->roleRepository->find($role->identifier(), $role->guardName);
        }

        if ($role instanceof UsimRole) {
            $key = $role->getKey();
            $roleId = is_numeric($key) ? (int) $key : (string) $role->name;

            return $this->roleRepository->find($roleId, (string) $role->guard_name);
        }

        return $this->roleRepository->find($role);
    }

    private function resolvePermissionRecord(
        Permission|PermissionRecord|int|string $permission,
        ?string $guardName = null,
    ): ?PermissionRecord {
        if ($permission instanceof PermissionRecord) {
            return $this->permissionRepository->find($permission->identifier(), $permission->guardName);
        }

        if ($permission instanceof Permission) {
            $key = $permission->getKey();
            $permId = is_numeric($key) ? (int) $key : (string) $permission->name;

            return $this->permissionRepository->find($permId, (string) $permission->guard_name);
        }

        return $this->permissionRepository->find($permission, $guardName);
    }

    private function refreshRoleModelRelation(UsimRole|RoleRecord|int|string $role): void
    {
        if ($role instanceof UsimRole) {
            $role->unsetRelation('permissions');
        }
    }
}
