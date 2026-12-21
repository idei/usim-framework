<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\File;

use Idei\Usim\Contracts\Repositories\PermissionRepositoryInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\Persistence\Support\AccessControlCollectionEvaluator;
use Illuminate\Support\Facades\File;

/**
 * Filesystem-backed RoleRepositoryInterface storing global and unit-scoped roles in `usim_roles.json`.
 */
class PhpFileRoleRepository implements RoleRepositoryInterface
{
    private const MANIFEST_FILENAME = 'usim_roles.json';

    private readonly string $storagePath;

    private readonly PermissionRepositoryInterface $permissions;

    public function __construct(
        ?PermissionRepositoryInterface $permissions = null,
        ?string $storagePath = null,
        private readonly bool $seedFromConfigWhenMissing = true,
    ) {
        $this->storagePath = AccessControlCollectionEvaluator::resolveStorageDirectory($storagePath);
        $this->permissions = $permissions ?? new PhpFilePermissionRepository($this->storagePath, $seedFromConfigWhenMissing);
    }

    public function all(?string $guardName = null): array
    {
        $globalOnly = array_filter(
            $this->readAllMap(),
            static fn (RoleRecord $role): bool => $role->isGlobal(),
        );
        $hydrated = array_map($this->hydratePermissions(...), $globalOnly);

        return AccessControlCollectionEvaluator::sortRoles($hydrated, $guardName);
    }

    public function allForUnit(int|string $unitIdOrSlug, ?string $guardName = 'web', bool $includeGlobal = true): array
    {
        $targetScope = trim((string) $unitIdOrSlug);
        $matched = [];

        foreach ($this->readAllMap() as $role) {
            if ($role->isGlobal()) {
                if ($includeGlobal) {
                    $matched[] = $this->hydratePermissions($role);
                }

                continue;
            }

            if ($targetScope !== '' && ($role->unitScopeKey() === $targetScope || (string) $role->unitId === $targetScope)) {
                $matched[] = $this->hydratePermissions($role);
            }
        }

        return AccessControlCollectionEvaluator::sortRoles($matched, $guardName);
    }

    public function find(int|string $idOrName, ?string $guardName = null): ?RoleRecord
    {
        $raw = $this->findRaw($this->readAllMap(), $idOrName, $guardName);

        return $raw !== null ? $this->hydratePermissions($raw) : null;
    }

    public function findByName(string $name, string $guardName = 'web'): ?RoleRecord
    {
        $normalizedName = trim($name);
        $normalizedGuard = trim($guardName) !== '' ? trim($guardName) : 'web';

        if ($normalizedName === '') {
            return null;
        }

        $raw = $this->readAllMap()["{$normalizedGuard}:{$normalizedName}"] ?? null;

        return $raw !== null ? $this->hydratePermissions($raw) : null;
    }

    public function findByNameForUnit(
        string $name,
        int|string $unitIdOrSlug,
        string $guardName = 'web',
        bool $fallbackToGlobal = false,
    ): ?RoleRecord {
        $normalizedName = trim($name);
        $normalizedGuard = trim($guardName) !== '' ? trim($guardName) : 'web';
        $scope = trim((string) $unitIdOrSlug);

        if ($normalizedName === '') {
            return null;
        }

        $map = $this->readAllMap();
        if ($scope !== '') {
            $scoped = $map["{$normalizedGuard}@{$scope}:{$normalizedName}"] ?? null;
            if ($scoped !== null) {
                return $this->hydratePermissions($scoped);
            }
        }

        return $fallbackToGlobal ? $this->findByName($normalizedName, $normalizedGuard) : null;
    }

    public function upsert(RoleRecord $role): RoleRecord
    {
        $name = trim($role->name);
        if ($name === '') {
            throw new \InvalidArgumentException('Role name cannot be empty.');
        }

        $guard = trim($role->guardName) !== '' ? trim($role->guardName) : 'web';
        $homeScreen = trim($role->homeScreen) !== '' ? trim($role->homeScreen) : 'home';
        $unitSlug = $role->unitSlug !== null && trim($role->unitSlug) !== '' ? trim($role->unitSlug) : null;
        $unitId = $role->unitId ?? $unitSlug;

        $draft = new RoleRecord(
            name: $name,
            guardName: $guard,
            homeScreen: $homeScreen,
            priority: $role->priority,
            unitId: $unitId,
            unitSlug: $unitSlug,
        );
        $composite = $draft->compositeKey();
        $map = $this->readAllMap();
        $existing = $map[$composite] ?? null;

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
            unitId: $unitId,
            unitSlug: $unitSlug,
        );

        $map[$composite] = $stored;
        $this->writeManifest($map);

        return $this->hydratePermissions($stored);
    }

    public function syncPermissions(int|string $roleIdOrName, array $permissionIdsOrNames, ?string $guardName = null): ?RoleRecord
    {
        $map = $this->readAllMap();
        $existing = $this->findRaw($map, $roleIdOrName, $guardName);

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
            unitId: $existing->unitId,
            unitSlug: $existing->unitSlug,
        );

        $map[$composite] = $updated;
        $this->writeManifest($map);

        return $this->hydratePermissions($updated);
    }

    public function delete(int|string $idOrName, ?string $guardName = null): bool
    {
        $map = $this->readAllMap();
        $existing = $this->findRaw($map, $idOrName, $guardName);

        if ($existing === null) {
            return false;
        }

        unset($map[$existing->compositeKey()]);
        $this->writeManifest($map);

        return true;
    }

    /**
     * @param  array<string, RoleRecord>  $map
     */
    private function findRaw(array $map, int|string $idOrName, ?string $guardName = null): ?RoleRecord
    {
        $rawKey = trim((string) $idOrName);
        if ($rawKey !== '' && isset($map[$rawKey])) {
            return $map[$rawKey];
        }

        $parsed = AccessControlCollectionEvaluator::parseCompositeKey($idOrName, $guardName);
        if ($parsed['name'] === '') {
            return null;
        }

        if ($parsed['guard'] !== null && $parsed['unit'] !== null) {
            return $map["{$parsed['guard']}@{$parsed['unit']}:{$parsed['name']}"] ?? null;
        }

        if ($parsed['guard'] !== null) {
            return $map["{$parsed['guard']}:{$parsed['name']}"] ?? null;
        }

        foreach (AccessControlCollectionEvaluator::sortRoles($map) as $record) {
            if (! $record->isGlobal()) {
                continue;
            }
            if ($record->name === $parsed['name'] || (string) $record->id === $parsed['name']) {
                return $record;
            }
        }

        return null;
    }

    /**
     * @return array<string, RoleRecord>
     */
    private function readAllMap(): array
    {
        $manifest = $this->manifestPath();
        if (! is_file($manifest)) {
            return $this->seedFromConfigWhenMissing ? $this->seedFromConfig() : [];
        }

        $decoded = json_decode(File::get($manifest), true);
        if (! is_array($decoded)) {
            return $this->seedFromConfigWhenMissing ? $this->seedFromConfig() : [];
        }

        return $this->parseItems($decoded);
    }

    /**
     * @param  array<mixed>  $items
     * @return array<string, RoleRecord>
     */
    private function parseItems(array $items): array
    {
        $map = [];
        foreach ($items as $item) {
            $record = $this->itemToRecord($item);
            if ($record !== null) {
                $map[$record->compositeKey()] = $record;
            }
        }

        return $map;
    }

    private function itemToRecord(mixed $item): ?RoleRecord
    {
        if (! is_array($item) || ! is_string($item['name'] ?? null)) {
            return null;
        }

        $name = trim($item['name']);
        if ($name === '') {
            return null;
        }

        $rawGuard = is_string($item['guard_name'] ?? null) ? trim($item['guard_name']) : '';
        $guard = $rawGuard !== '' ? $rawGuard : 'web';
        $rawHome = is_string($item['home_screen'] ?? null) ? trim($item['home_screen']) : '';
        $homeScreen = $rawHome !== '' ? $rawHome : 'home';
        $priority = is_numeric($item['priority'] ?? null) ? (int) $item['priority'] : 100;
        $perms = $this->extractStringList($item['permissions'] ?? []);
        $unitSlug = is_string($item['unit_slug'] ?? null) && trim($item['unit_slug']) !== ''
            ? trim($item['unit_slug'])
            : null;
        $unitId = is_int($item['unit_id'] ?? null) || is_string($item['unit_id'] ?? null)
            ? $item['unit_id']
            : $unitSlug;

        $draft = new RoleRecord(
            name: $name,
            guardName: $guard,
            unitId: $unitId,
            unitSlug: $unitSlug,
        );
        $composite = $draft->compositeKey();

        return new RoleRecord(
            name: $name,
            guardName: $guard,
            homeScreen: $homeScreen,
            priority: $priority,
            permissionNames: $perms,
            permissionIds: array_map(static fn (string $perm): string => "{$guard}:{$perm}", $perms),
            id: $composite,
            unitId: $unitId,
            unitSlug: $unitSlug,
        );
    }

    /**
     * @return array<string, RoleRecord>
     */
    private function seedFromConfig(): array
    {
        $configuredRoles = config('usim.roles', []);
        if (! is_array($configuredRoles)) {
            return [];
        }

        $configuredPerms = config('usim.permissions', []);
        $globalPermNames = is_array($configuredPerms)
            ? array_values(array_map('strval', array_keys($configuredPerms)))
            : [];

        $map = [];
        foreach ($configuredRoles as $rawName => $meta) {
            $record = $this->seedRoleFromMeta((string) $rawName, $meta, $globalPermNames);
            if ($record !== null) {
                $map[$record->compositeKey()] = $record;
            }
        }

        return $map;
    }

    /**
     * @param  list<string>  $globalPermNames
     */
    private function seedRoleFromMeta(string $rawName, mixed $meta, array $globalPermNames): ?RoleRecord
    {
        $name = trim($rawName);
        if ($name === '' || ! is_array($meta)) {
            return null;
        }

        $rawGuard = is_string($meta['guard_name'] ?? null) ? trim($meta['guard_name']) : '';
        $guard = $rawGuard !== '' ? $rawGuard : 'web';
        $rawHome = is_string($meta['home_screen'] ?? null) ? trim($meta['home_screen']) : '';
        $homeScreen = $rawHome !== '' ? $rawHome : 'welcome';
        $priority = is_numeric($meta['priority'] ?? null) ? (int) $meta['priority'] : 100;

        $declared = $this->extractStringList($meta['permissions'] ?? []);
        $combined = $name === 'root' ? array_values(array_unique(array_merge($globalPermNames, $declared))) : $declared;
        sort($combined);
        $composite = "{$guard}:{$name}";

        return new RoleRecord(
            name: $name,
            guardName: $guard,
            homeScreen: $homeScreen,
            priority: $priority,
            permissionNames: $combined,
            permissionIds: array_map(static fn (string $perm): string => "{$guard}:{$perm}", $combined),
            id: $composite,
        );
    }

    /**
     * @return list<string>
     */
    private function extractStringList(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $unique = [];
        foreach ($raw as $entry) {
            if (is_string($entry) && trim($entry) !== '') {
                $unique[trim($entry)] = true;
            }
        }

        $list = array_keys($unique);
        sort($list);

        return $list;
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
            unitId: $role->unitId,
            unitSlug: $role->unitSlug,
        );
    }

    /**
     * @param  array<string, RoleRecord>  $map
     */
    private function writeManifest(array $map): void
    {
        if (! File::exists($this->storagePath)) {
            File::makeDirectory($this->storagePath, 0755, true);
        }

        $ordered = AccessControlCollectionEvaluator::sortRoles($map);
        $payload = array_map(static fn (RoleRecord $role): array => $role->toDatasetItem(), $ordered);

        File::put(
            $this->manifestPath(),
            (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n"
        );
    }

    private function manifestPath(): string
    {
        return $this->storagePath.DIRECTORY_SEPARATOR.self::MANIFEST_FILENAME;
    }
}
