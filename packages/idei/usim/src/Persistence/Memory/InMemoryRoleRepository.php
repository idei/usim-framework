<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Memory;

use Idei\Usim\Contracts\Repositories\PermissionRepositoryInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\Persistence\Support\AccessControlCollectionEvaluator;

/**
 * Ephemeral in-memory RoleRepositoryInterface implementation backed by PermissionRepositoryInterface.
 */
class InMemoryRoleRepository implements RoleRepositoryInterface
{
    /** @var array<string, RoleRecord> */
    private array $roles = [];

    private readonly PermissionRepositoryInterface $permissions;

    /**
     * @param  list<RoleRecord>  $seed
     */
    public function __construct(
        ?PermissionRepositoryInterface $permissions = null,
        array $seed = [],
    ) {
        $this->permissions = $permissions ?? new InMemoryPermissionRepository;

        foreach ($seed as $role) {
            $this->upsert($role);
        }
    }

    public function all(?string $guardName = null): array
    {
        $hydrated = array_map($this->hydratePermissions(...), $this->roles);

        return AccessControlCollectionEvaluator::sortRoles($hydrated, $guardName);
    }

    public function find(int|string $idOrName, ?string $guardName = null): ?RoleRecord
    {
        $raw = $this->findRaw($idOrName, $guardName);

        return $raw !== null ? $this->hydratePermissions($raw) : null;
    }

    public function findByName(string $name, string $guardName = 'web'): ?RoleRecord
    {
        $normalizedName = trim($name);
        $normalizedGuard = trim($guardName) !== '' ? trim($guardName) : 'web';

        if ($normalizedName === '') {
            return null;
        }

        $raw = $this->roles["{$normalizedGuard}:{$normalizedName}"] ?? null;

        return $raw !== null ? $this->hydratePermissions($raw) : null;
    }

    public function upsert(RoleRecord $role): RoleRecord
    {
        $name = trim($role->name);
        if ($name === '') {
            throw new \InvalidArgumentException('Role name cannot be empty.');
        }

        $guard = trim($role->guardName) !== '' ? trim($role->guardName) : 'web';
        $homeScreen = trim($role->homeScreen) !== '' ? trim($role->homeScreen) : 'home';
        $composite = "{$guard}:{$name}";
        $existing = $this->roles[$composite] ?? null;

        $initialCandidates = array_merge($role->permissionNames, $role->permissionIds);
        $permissionNames = $existing !== null
            ? $existing->permissionNames
            : $this->resolveValidPermissionNames($initialCandidates, $guard);

        $stored = new RoleRecord(
            name: $name,
            guardName: $guard,
            homeScreen: $homeScreen,
            priority: $role->priority,
            permissionNames: $permissionNames,
            permissionIds: array_map(static fn (string $perm): string => "{$guard}:{$perm}", $permissionNames),
            id: $composite,
        );

        $this->roles[$composite] = $stored;

        return $this->hydratePermissions($stored);
    }

    public function syncPermissions(int|string $roleIdOrName, array $permissionIdsOrNames, ?string $guardName = null): ?RoleRecord
    {
        $existing = $this->findRaw($roleIdOrName, $guardName);
        if ($existing === null) {
            return null;
        }

        $validNames = $this->resolveValidPermissionNames($permissionIdsOrNames, $existing->guardName);
        $composite = $existing->compositeKey();

        $updated = new RoleRecord(
            name: $existing->name,
            guardName: $existing->guardName,
            homeScreen: $existing->homeScreen,
            priority: $existing->priority,
            permissionNames: $validNames,
            permissionIds: array_map(static fn (string $perm): string => "{$existing->guardName}:{$perm}", $validNames),
            id: $composite,
        );

        $this->roles[$composite] = $updated;

        return $this->hydratePermissions($updated);
    }

    public function delete(int|string $idOrName, ?string $guardName = null): bool
    {
        $existing = $this->findRaw($idOrName, $guardName);
        if ($existing === null) {
            return false;
        }

        unset($this->roles[$existing->compositeKey()]);

        return true;
    }

    private function findRaw(int|string $idOrName, ?string $guardName = null): ?RoleRecord
    {
        $parsed = AccessControlCollectionEvaluator::parseCompositeKey($idOrName, $guardName);
        if ($parsed['name'] === '') {
            return null;
        }

        if ($parsed['guard'] !== null) {
            return $this->roles["{$parsed['guard']}:{$parsed['name']}"] ?? null;
        }

        foreach (AccessControlCollectionEvaluator::sortRoles($this->roles) as $record) {
            if ($record->name === $parsed['name'] || (string) $record->id === $parsed['name']) {
                return $record;
            }
        }

        return null;
    }

    /**
     * @param  array<int, int|string>  $candidates
     * @return list<string>
     */
    private function resolveValidPermissionNames(array $candidates, string $guardName): array
    {
        $matched = [];
        foreach ($candidates as $candidate) {
            $parsed = AccessControlCollectionEvaluator::parseCompositeKey($candidate);
            if ($parsed['guard'] !== null && $parsed['guard'] !== $guardName) {
                continue;
            }

            $found = $this->permissions->findByName($parsed['name'], $guardName);
            if ($found !== null) {
                $matched[$found->name] = true;
            }
        }

        $names = array_keys($matched);
        sort($names);

        return $names;
    }

    private function hydratePermissions(RoleRecord $role): RoleRecord
    {
        $validNames = $this->resolveValidPermissionNames($role->permissionNames, $role->guardName);
        $validIds = array_map(static fn (string $perm): string => "{$role->guardName}:{$perm}", $validNames);

        return new RoleRecord(
            name: $role->name,
            guardName: $role->guardName,
            homeScreen: $role->homeScreen,
            priority: $role->priority,
            permissionNames: $validNames,
            permissionIds: $validIds,
            id: $role->id,
        );
    }
}
