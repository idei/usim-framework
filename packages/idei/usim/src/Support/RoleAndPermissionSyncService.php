<?php

declare(strict_types=1);

namespace Idei\Usim\Support;

use Idei\Usim\Contracts\Repositories\PermissionRepositoryInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\RoleSyncResult;
use Idei\Usim\DTOs\Persistence\RoleRecord;

/**
 * Synchronizes configured roles and permissions into the active access-control repositories.
 */
class RoleAndPermissionSyncService
{
    private readonly PermissionRepositoryInterface $permissions;

    private readonly RoleRepositoryInterface $roles;

    public function __construct(
        ?PermissionRepositoryInterface $permissions = null,
        ?RoleRepositoryInterface $roles = null,
    ) {
        $this->permissions = $permissions ?? app(PermissionRepositoryInterface::class);
        $this->roles = $roles ?? app(RoleRepositoryInterface::class);
    }

    /**
     * Synchronize roles and permissions from config('usim') into the configured repositories.
     */
    public function sync(string $defaultGuard = 'web'): RoleSyncResult
    {
        $usimConfig = config('usim', []);
        $resolvedConfig = is_array($usimConfig) ? $usimConfig : [];

        $definedPermissions = $this->extractDefinedPermissionNames($resolvedConfig['permissions'] ?? null);
        $rolesConfig = is_array($resolvedConfig['roles'] ?? null) ? $resolvedConfig['roles'] : [];

        $permissionsCreated = 0;
        $rolesCreated = 0;
        $rolesUpdated = 0;

        foreach ($rolesConfig as $rawRoleName => $roleMeta) {
            $roleName = trim((string) $rawRoleName);
            if ($roleName === '' || ! is_array($roleMeta)) {
                continue;
            }

            $outcome = $this->syncSingleRole($roleName, $roleMeta, $definedPermissions, $defaultGuard);
            $permissionsCreated += $outcome['permissions_created'];
            $rolesCreated += $outcome['created'] ? 1 : 0;
            $rolesUpdated += $outcome['created'] ? 0 : 1;
        }

        return new RoleSyncResult(
            permissionsCreated: $permissionsCreated,
            rolesCreated: $rolesCreated,
            rolesUpdated: $rolesUpdated,
        );
    }

    /**
     * @param  array<array-key, mixed>  $roleMeta
     * @param  list<string>  $definedPermissions
     * @return array{permissions_created: int, created: bool}
     */
    private function syncSingleRole(
        string $roleName,
        array $roleMeta,
        array $definedPermissions,
        string $defaultGuard,
    ): array {
        $guardName = $this->normalizeStringValue($roleMeta['guard_name'] ?? null, $defaultGuard);
        $homeScreen = $this->normalizeStringValue($roleMeta['home_screen'] ?? 'welcome', 'welcome');
        $priority = $this->normalizePriority($roleMeta['priority'] ?? 100);

        $targetPermissions = $this->collectRolePermissionNames($roleName, $roleMeta, $definedPermissions);
        $permissionsCreated = 0;

        foreach ($targetPermissions as $permName) {
            $ensured = $this->permissions->ensure($permName, $guardName);
            if ($ensured['created']) {
                $permissionsCreated++;
            }
        }

        $existing = $this->roles->findByName($roleName, $guardName);
        $this->roles->upsert(new RoleRecord(
            name: $roleName,
            guardName: $guardName,
            homeScreen: $homeScreen,
            priority: $priority,
        ));

        if ($targetPermissions !== []) {
            $this->roles->syncPermissions($roleName, $targetPermissions, $guardName);
        }

        return [
            'permissions_created' => $permissionsCreated,
            'created' => $existing === null,
        ];
    }

    /**
     * @return list<string>
     */
    private function extractDefinedPermissionNames(mixed $permissionsConfig): array
    {
        if (! is_array($permissionsConfig)) {
            return [];
        }

        $names = [];
        foreach (array_keys($permissionsConfig) as $rawName) {
            $trimmed = trim((string) $rawName);
            if ($trimmed !== '') {
                $names[] = $trimmed;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @param  array<array-key, mixed>  $roleMeta
     * @param  list<string>  $definedPermissions
     * @return list<string>
     */
    private function collectRolePermissionNames(string $roleName, array $roleMeta, array $definedPermissions): array
    {
        $candidates = $roleName === 'root' ? $definedPermissions : [];

        if (is_array($roleMeta['permissions'] ?? null)) {
            foreach ($roleMeta['permissions'] as $permName) {
                if (is_string($permName) && trim($permName) !== '') {
                    $candidates[] = trim($permName);
                }
            }
        }

        return array_values(array_unique($candidates));
    }

    private function normalizePriority(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_numeric($value) ? (int) $value : 100;
    }

    private function normalizeStringValue(mixed $value, string $fallback): string
    {
        $normalized = is_scalar($value) || $value instanceof \Stringable ? (string) $value : $fallback;
        $trimmed = trim($normalized);

        return $trimmed !== '' ? $trimmed : $fallback;
    }
}
