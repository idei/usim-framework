<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts\Repositories;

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

    public function emailExists(string $email, int|string|null $ignoreId = null): bool;

    /**
     * Create or update a user record (preserving existing passwordHash when $user->passwordHash is null).
     */
    public function upsert(UserRecord $user): UserRecord;

    public function delete(int|string $id): bool;

    public function findAuthenticatable(int|string $id): ?Authenticatable;
}
