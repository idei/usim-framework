<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\File;

use Idei\Usim\Contracts\Repositories\PermissionRepositoryInterface;
use Idei\Usim\DTOs\Persistence\PermissionRecord;
use Idei\Usim\Persistence\Support\AccessControlCollectionEvaluator;
use Illuminate\Support\Facades\File;

/**
 * Filesystem-backed PermissionRepositoryInterface storing permissions in `usim_permissions.json`
 * and bootstrapping from `config('usim')` when the manifest does not exist yet.
 */
class PhpFilePermissionRepository implements PermissionRepositoryInterface
{
    private const MANIFEST_FILENAME = 'usim_permissions.json';

    private readonly string $storagePath;

    public function __construct(
        ?string $storagePath = null,
        private readonly bool $seedFromConfigWhenMissing = true,
    ) {
        $this->storagePath = AccessControlCollectionEvaluator::resolveStorageDirectory($storagePath);
    }

    public function all(?string $guardName = null): array
    {
        return AccessControlCollectionEvaluator::sortPermissions($this->readAllMap(), $guardName);
    }

    public function find(int|string $idOrName, ?string $guardName = null): ?PermissionRecord
    {
        $parsed = AccessControlCollectionEvaluator::parseCompositeKey($idOrName, $guardName);
        if ($parsed['name'] === '') {
            return null;
        }

        $map = $this->readAllMap();
        if ($parsed['guard'] !== null) {
            return $map["{$parsed['guard']}:{$parsed['name']}"] ?? null;
        }

        foreach (AccessControlCollectionEvaluator::sortPermissions($map) as $record) {
            if ($record->name === $parsed['name'] || (string) $record->id === $parsed['name']) {
                return $record;
            }
        }

        return null;
    }

    public function findByName(string $name, string $guardName = 'web'): ?PermissionRecord
    {
        $normalizedName = trim($name);
        $normalizedGuard = trim($guardName) !== '' ? trim($guardName) : 'web';

        if ($normalizedName === '') {
            return null;
        }

        return $this->readAllMap()["{$normalizedGuard}:{$normalizedName}"] ?? null;
    }

    public function ensure(string $name, string $guardName = 'web'): array
    {
        $manifestExists = is_file($this->manifestPath());
        $existing = $this->findByName($name, $guardName);
        if ($existing !== null) {
            if (! $manifestExists) {
                $this->writeManifest($this->readAllMap());
            }

            return ['record' => $existing, 'created' => false];
        }

        $created = $this->upsert(new PermissionRecord(name: $name, guardName: $guardName));

        return ['record' => $created, 'created' => true];
    }

    public function upsert(PermissionRecord $permission): PermissionRecord
    {
        $name = trim($permission->name);
        if ($name === '') {
            throw new \InvalidArgumentException('Permission name cannot be empty.');
        }

        $guard = trim($permission->guardName) !== '' ? trim($permission->guardName) : 'web';
        $composite = "{$guard}:{$name}";
        $map = $this->readAllMap();

        $stored = new PermissionRecord(
            name: $name,
            guardName: $guard,
            id: $composite,
        );

        $map[$composite] = $stored;
        $this->writeManifest($map);

        return $stored;
    }

    public function delete(int|string $idOrName, ?string $guardName = null): bool
    {
        $existing = $this->find($idOrName, $guardName);
        if ($existing === null) {
            return false;
        }

        $map = $this->readAllMap();
        unset($map[$existing->compositeKey()]);
        $this->writeManifest($map);

        return true;
    }

    /**
     * @return array<string, PermissionRecord>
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
     * @return array<string, PermissionRecord>
     */
    private function parseItems(array $items): array
    {
        $map = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! is_string($item['name'] ?? null)) {
                continue;
            }

            $name = trim($item['name']);
            if ($name === '') {
                continue;
            }

            $rawGuard = is_string($item['guard_name'] ?? null) ? trim($item['guard_name']) : '';
            $guard = $rawGuard !== '' ? $rawGuard : 'web';
            $composite = "{$guard}:{$name}";

            $map[$composite] = new PermissionRecord(
                name: $name,
                guardName: $guard,
                id: $composite,
            );
        }

        return $map;
    }

    /**
     * @return array<string, PermissionRecord>
     */
    private function seedFromConfig(): array
    {
        $map = [];
        $configuredPermissions = config('usim.permissions', []);

        if (is_array($configuredPermissions)) {
            foreach (array_keys($configuredPermissions) as $permName) {
                $this->registerSeedPermission($map, (string) $permName, 'web');
            }
        }

        $configuredRoles = config('usim.roles', []);
        if (is_array($configuredRoles)) {
            foreach ($configuredRoles as $meta) {
                $this->registerRoleConfigPermissions($map, $meta);
            }
        }

        return $map;
    }

    /**
     * @param  array<string, PermissionRecord>  $map
     */
    private function registerRoleConfigPermissions(array &$map, mixed $meta): void
    {
        if (! is_array($meta) || ! is_array($meta['permissions'] ?? null)) {
            return;
        }

        $rawGuard = is_string($meta['guard_name'] ?? null) ? trim($meta['guard_name']) : '';
        $guard = $rawGuard !== '' ? $rawGuard : 'web';

        foreach ($meta['permissions'] as $permName) {
            if (is_string($permName)) {
                $this->registerSeedPermission($map, $permName, $guard);
            }
        }
    }

    /**
     * @param  array<string, PermissionRecord>  $map
     */
    private function registerSeedPermission(array &$map, string $rawName, string $guard): void
    {
        $name = trim($rawName);
        if ($name === '') {
            return;
        }

        $composite = "{$guard}:{$name}";
        $map[$composite] = new PermissionRecord(name: $name, guardName: $guard, id: $composite);
    }

    /**
     * @param  array<string, PermissionRecord>  $map
     */
    private function writeManifest(array $map): void
    {
        if (! File::exists($this->storagePath)) {
            File::makeDirectory($this->storagePath, 0755, true);
        }

        $ordered = AccessControlCollectionEvaluator::sortPermissions($map);
        $payload = array_map(static fn (PermissionRecord $perm): array => $perm->toDatasetItem(), $ordered);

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
