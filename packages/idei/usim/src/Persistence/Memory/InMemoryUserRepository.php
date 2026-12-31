<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Memory;

use Idei\Usim\Auth\UsimUserActor;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UnitMemberRecord;
use Idei\Usim\DTOs\Persistence\UserDirectoryEntry;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Persistence\Support\ActorCollectionEvaluator;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;

/**
 * Ephemeral in-memory UserRepositoryInterface implementation.
 */
class InMemoryUserRepository implements UserRepositoryInterface
{
    /** @var array<string, UserRecord> */
    private array $users = [];

    /**
     * @param  list<UserRecord>  $seed
     */
    public function __construct(
        private readonly ?RoleRepositoryInterface $roles = null,
        array $seed = [],
    ) {
        foreach ($seed as $user) {
            $this->upsert($user);
        }
    }

    public function all(string $search = '', string $sortBy = 'name', string $sortDirection = 'asc'): array
    {
        return ActorCollectionEvaluator::filterAndSortUsers($this->users, $search, $sortBy, $sortDirection);
    }

    public function find(int|string $id): ?UserRecord
    {
        $key = trim((string) $id);
        if ($key === '') {
            return null;
        }

        return $this->users[$key] ?? $this->findByEmail($key);
    }

    public function findByEmail(string $email): ?UserRecord
    {
        $normalized = mb_strtolower(trim($email));
        if ($normalized === '') {
            return null;
        }

        foreach ($this->users as $record) {
            if (mb_strtolower($record->email) === $normalized) {
                return $record;
            }
        }

        return null;
    }

    public function findByUsername(string $username): ?UserRecord
    {
        return ActorCollectionEvaluator::findByUsername($this->users, $username);
    }

    public function findByIdentifier(string $identifier): ?UserRecord
    {
        return ActorCollectionEvaluator::findByIdentifier($this->users, $identifier);
    }

    public function emailExists(string $email, int|string|null $ignoreId = null): bool
    {
        $found = $this->findByEmail($email);
        if ($found === null) {
            return false;
        }

        if ($ignoreId === null) {
            return true;
        }

        return (string) $found->identifier() !== trim((string) $ignoreId);
    }

    public function usernameExists(string $username, int|string|null $ignoreId = null): bool
    {
        $found = $this->findByUsername($username);
        if ($found === null) {
            return false;
        }

        if ($ignoreId === null) {
            return true;
        }

        return (string) $found->identifier() !== trim((string) $ignoreId);
    }

    /**
     * @param  list<int|string>  $excludeIds
     * @return list<UserDirectoryEntry>
     */
    public function searchDirectory(string $query, int $limit = 10, array $excludeIds = []): array
    {
        return ActorCollectionEvaluator::searchDirectory($this->users, $query, $limit, $excludeIds);
    }

    /**
     * @return list<UnitMemberRecord>
     */
    public function membersOfUnit(string $unitSlug, string $search = ''): array
    {
        return ActorCollectionEvaluator::membersOfUnit($this->users, $unitSlug, $search);
    }

    public function upsert(UserRecord $user): UserRecord
    {
        $email = trim($user->email);
        if ($email === '') {
            throw new \InvalidArgumentException('User email cannot be empty.');
        }

        $existing = ($user->id !== null ? $this->find($user->id) : null) ?? $this->findByEmail($email);
        $resolvedId = $existing !== null
            ? ($existing->id ?? $existing->identifier())
            : (is_int($user->id)
                ? $user->id
                : (is_string($user->id) && trim($user->id) !== '' ? trim($user->id) : (string) Str::uuid()));

        $normalizedUnitRoles = ActorCollectionEvaluator::normalizeUnitRoles($user->unitRoles);
        $normalizedUsername = $user->username !== null
            ? UsernameNormalizer::normalize($user->username)
            : $existing?->username;

        $stored = new UserRecord(
            name: trim($user->name),
            email: $email,
            passwordHash: $user->passwordHash ?? $existing?->passwordHash,
            profileImage: $user->profileImage !== null && trim($user->profileImage) !== '' ? trim($user->profileImage) : null,
            emailVerifiedAt: $user->emailVerifiedAt,
            termsAcceptedAt: $user->termsAcceptedAt ?? $existing?->termsAcceptedAt,
            unitRoles: $normalizedUnitRoles,
            globalRoles: ActorCollectionEvaluator::normalizeStringList($user->globalRoles),
            attributes: $user->attributes !== [] ? $user->attributes : ($existing !== null ? $existing->attributes : []),
            id: $resolvedId,
            username: $normalizedUsername,
            unitJoinedAt: ActorCollectionEvaluator::mergeUnitJoinedAt(
                $existing !== null ? $existing->unitJoinedAt : [],
                $normalizedUnitRoles,
                $user->unitJoinedAt,
            ),
        );

        $this->users[(string) $resolvedId] = $stored;

        return $stored;
    }

    public function delete(int|string $id): bool
    {
        $existing = $this->find($id);
        if ($existing === null || $existing->isRoot()) {
            return false;
        }

        unset($this->users[(string) $existing->identifier()]);

        return true;
    }

    public function findAuthenticatable(int|string $id): ?Authenticatable
    {
        $record = $this->find($id);

        return $record !== null ? new UsimUserActor($record, $this->roles) : null;
    }
}
