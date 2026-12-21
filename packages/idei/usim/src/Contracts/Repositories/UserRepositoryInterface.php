<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts\Repositories;

use Idei\Usim\DTOs\Persistence\UnitMemberRecord;
use Idei\Usim\DTOs\Persistence\UserDirectoryEntry;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * ORM-agnostic repository port for managing users, unit memberships, and role assignments.
 */
interface UserRepositoryInterface
{
    /**
     * @return list<UserRecord>
     */
    public function all(string $search = '', string $sortBy = 'name', string $sortDirection = 'asc'): array;

    public function find(int|string $id): ?UserRecord;

    public function findByEmail(string $email): ?UserRecord;

    public function findByUsername(string $username): ?UserRecord;

    /**
     * Resolve a user by email address or `@username` handle.
     */
    public function findByIdentifier(string $identifier): ?UserRecord;

    public function emailExists(string $email, int|string|null $ignoreId = null): bool;

    public function usernameExists(string $username, int|string|null $ignoreId = null): bool;

    /**
     * Search users for invitation/addition using privacy-safe directory projections (never exposing email).
     *
     * @param  list<int|string>  $excludeIds
     * @return list<UserDirectoryEntry>
     */
    public function searchDirectory(string $query, int $limit = 10, array $excludeIds = []): array;

    /**
     * List members belonging to a unit in deterministic chronological join order (earliest joined first).
     *
     * @return list<UnitMemberRecord>
     */
    public function membersOfUnit(string $unitSlug, string $search = ''): array;

    /**
     * Create or update a user record (preserving existing passwordHash when $user->passwordHash is null).
     */
    public function upsert(UserRecord $user): UserRecord;

    public function delete(int|string $id): bool;

    public function findAuthenticatable(int|string $id): ?Authenticatable;
}
