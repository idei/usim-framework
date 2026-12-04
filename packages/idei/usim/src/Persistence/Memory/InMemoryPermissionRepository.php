<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Memory;

use Idei\Usim\Contracts\Repositories\PermissionRepositoryInterface;
use Idei\Usim\DTOs\Persistence\PermissionRecord;
use Idei\Usim\Persistence\Support\AccessControlCollectionEvaluator;

/**
 * Ephemeral in-memory PermissionRepositoryInterface implementation.
 */
class InMemoryPermissionRepository implements PermissionRepositoryInterface
{
    /** @var array<string, PermissionRecord> */
    private array $permissions = [];

    /**
     * @param  list<PermissionRecord>  $seed
     */
    public function __construct(array $seed = [])
    {
        foreach ($seed as $permission) {
            $this->upsert($permission);
        }
    }

    public function all(?string $guardName = null): array
    {
        return AccessControlCollectionEvaluator::sortPermissions($this->permissions, $guardName);
    }

    public function find(int|string $idOrName, ?string $guardName = null): ?PermissionRecord
    {
        $parsed = AccessControlCollectionEvaluator::parseCompositeKey($idOrName, $guardName);
        if ($parsed['name'] === '') {
            return null;
        }

        if ($parsed['guard'] !== null) {
            return $this->permissions["{$parsed['guard']}:{$parsed['name']}"] ?? null;
        }

        foreach ($this->all() as $record) {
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

        return $this->permissions["{$normalizedGuard}:{$normalizedName}"] ?? null;
    }

    public function ensure(string $name, string $guardName = 'web'): array
    {
        $existing = $this->findByName($name, $guardName);
        if ($existing !== null) {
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

        $stored = new PermissionRecord(
            name: $name,
            guardName: $guard,
            id: $composite,
        );

        $this->permissions[$composite] = $stored;

        return $stored;
    }

    public function delete(int|string $idOrName, ?string $guardName = null): bool
    {
        $existing = $this->find($idOrName, $guardName);
        if ($existing === null) {
            return false;
        }

        unset($this->permissions[$existing->compositeKey()]);

        return true;
    }
}
