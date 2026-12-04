<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts\Repositories;

use Idei\Usim\DTOs\Persistence\PermissionRecord;

/**
 * ORM-agnostic repository port for managing access-control permissions.
 */
interface PermissionRepositoryInterface
{
    /**
     * List permissions ordered alphabetically by name (optionally filtered by guard).
     *
     * @return list<PermissionRecord>
     */
    public function all(?string $guardName = null): array;

    public function find(int|string $idOrName, ?string $guardName = null): ?PermissionRecord;

    public function findByName(string $name, string $guardName = 'web'): ?PermissionRecord;

    /**
     * Ensure a permission exists for the given (name, guardName), reporting whether it was newly created.
     *
     * @return array{record: PermissionRecord, created: bool}
     */
    public function ensure(string $name, string $guardName = 'web'): array;

    public function upsert(PermissionRecord $permission): PermissionRecord;

    /**
     * Delete a permission by ID or name (optionally scoped by guard) and detach it from roles.
     */
    public function delete(int|string $idOrName, ?string $guardName = null): bool;
}
