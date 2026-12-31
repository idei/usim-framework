<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\File;

use Idei\Usim\Auth\UsimUserActor;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UnitMemberRecord;
use Idei\Usim\DTOs\Persistence\UserDirectoryEntry;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Persistence\Support\AccessControlCollectionEvaluator;
use Idei\Usim\Persistence\Support\ActorCollectionEvaluator;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Filesystem-backed UserRepositoryInterface storing users in `usim_users.json`.
 */
class PhpFileUserRepository implements UserRepositoryInterface
{
    private const MANIFEST_FILENAME = 'usim_users.json';

    private readonly string $storagePath;

    public function __construct(
        private readonly ?RoleRepositoryInterface $roles = null,
        ?string $storagePath = null,
    ) {
        $this->storagePath = AccessControlCollectionEvaluator::resolveStorageDirectory($storagePath);
    }

    public function all(string $search = '', string $sortBy = 'name', string $sortDirection = 'asc'): array
    {
        return ActorCollectionEvaluator::filterAndSortUsers($this->readAllMap(), $search, $sortBy, $sortDirection);
    }

    public function find(int|string $id): ?UserRecord
    {
        $key = trim((string) $id);
        if ($key === '') {
            return null;
        }

        $map = $this->readAllMap();

        return $map[$key] ?? $this->findByEmailInMap($map, $key);
    }

    public function findByEmail(string $email): ?UserRecord
    {
        return $this->findByEmailInMap($this->readAllMap(), $email);
    }

    public function findByUsername(string $username): ?UserRecord
    {
        return ActorCollectionEvaluator::findByUsername($this->readAllMap(), $username);
    }

    public function findByIdentifier(string $identifier): ?UserRecord
    {
        return ActorCollectionEvaluator::findByIdentifier($this->readAllMap(), $identifier);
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
        return ActorCollectionEvaluator::searchDirectory($this->readAllMap(), $query, $limit, $excludeIds);
    }

    /**
     * @return list<UnitMemberRecord>
     */
    public function membersOfUnit(string $unitSlug, string $search = ''): array
    {
        return ActorCollectionEvaluator::membersOfUnit($this->readAllMap(), $unitSlug, $search);
    }

    public function upsert(UserRecord $user): UserRecord
    {
        $email = trim($user->email);
        if ($email === '') {
            throw new \InvalidArgumentException('User email cannot be empty.');
        }

        $map = $this->readAllMap();
        $existing = ($user->id !== null ? ($map[trim((string) $user->id)] ?? null) : null)
            ?? $this->findByEmailInMap($map, $email);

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

        $map[(string) $resolvedId] = $stored;
        $this->writeManifest($map);

        return $stored;
    }

    public function delete(int|string $id): bool
    {
        $map = $this->readAllMap();
        $key = trim((string) $id);
        $existing = $map[$key] ?? $this->findByEmailInMap($map, $key);

        if ($existing === null || $existing->isRoot()) {
            return false;
        }

        unset($map[(string) $existing->identifier()]);
        $this->writeManifest($map);

        return true;
    }

    public function findAuthenticatable(int|string $id): ?Authenticatable
    {
        $record = $this->find($id);

        return $record !== null ? new UsimUserActor($record, $this->roles) : null;
    }

    /**
     * @param  array<string, UserRecord>  $map
     */
    private function findByEmailInMap(array $map, string $email): ?UserRecord
    {
        $normalized = mb_strtolower(trim($email));
        if ($normalized === '') {
            return null;
        }

        foreach ($map as $record) {
            if (mb_strtolower($record->email) === $normalized) {
                return $record;
            }
        }

        return null;
    }

    /**
     * @return array<string, UserRecord>
     */
    private function readAllMap(): array
    {
        $manifest = $this->manifestPath();
        if (! is_file($manifest)) {
            return [];
        }

        $decoded = json_decode(File::get($manifest), true);
        if (! is_array($decoded)) {
            return [];
        }

        $map = [];
        foreach ($decoded as $item) {
            $record = $this->itemToRecord($item);
            if ($record !== null) {
                $map[(string) $record->identifier()] = $record;
            }
        }

        return $map;
    }

    private function itemToRecord(mixed $item): ?UserRecord
    {
        if (! is_array($item) || ! is_string($item['email'] ?? null)) {
            return null;
        }

        $email = trim($item['email']);
        if ($email === '') {
            return null;
        }

        $rawId = $item['id'] ?? null;
        $id = is_string($rawId) || is_int($rawId) ? (string) $rawId : $email;
        $unitRoles = is_array($item['unit_roles'] ?? null)
            ? ActorCollectionEvaluator::normalizeUnitRoles($item['unit_roles'])
            : [];
        $unitJoinedAt = is_array($item['unit_joined_at'] ?? null)
            ? ActorCollectionEvaluator::normalizeUnitJoinedAt($item['unit_joined_at'])
            : [];
        $globalRoles = is_array($item['global_roles'] ?? null)
            ? ActorCollectionEvaluator::normalizeStringList($item['global_roles'])
            : [];

        /** @var array<string, mixed> $attributes */
        $attributes = is_array($item['attributes'] ?? null) ? $item['attributes'] : [];

        return new UserRecord(
            name: is_string($item['name'] ?? null) ? trim($item['name']) : '',
            email: $email,
            passwordHash: $this->optionalString($item['password_hash'] ?? null),
            profileImage: $this->optionalString($item['profile_image'] ?? null),
            emailVerifiedAt: $this->optionalString($item['email_verified_at'] ?? null),
            termsAcceptedAt: $this->optionalString($item['terms_accepted_at'] ?? null),
            unitRoles: $unitRoles,
            globalRoles: $globalRoles,
            attributes: $attributes,
            id: $id,
            username: UsernameNormalizer::normalize($this->optionalString($item['username'] ?? null)),
            unitJoinedAt: $unitJoinedAt,
        );
    }

    private function optionalString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @param  array<string, UserRecord>  $map
     */
    private function writeManifest(array $map): void
    {
        if (! File::exists($this->storagePath)) {
            File::makeDirectory($this->storagePath, 0755, true);
        }

        $ordered = ActorCollectionEvaluator::filterAndSortUsers($map);
        $payload = array_map(static fn (UserRecord $u): array => $u->toDatasetItem(), $ordered);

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
