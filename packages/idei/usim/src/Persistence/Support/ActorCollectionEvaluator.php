<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Support;

use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\DTOs\Persistence\DeviceRecord;
use Idei\Usim\DTOs\Persistence\UnitMemberRecord;
use Idei\Usim\DTOs\Persistence\UserDirectoryEntry;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Idei\Usim\Support\UsimConfig;

/**
 * Shared pure-PHP filtering, sorting, and normalization helpers for non-SQL user and device drivers.
 */
final class ActorCollectionEvaluator
{
    private static int $monotonicJoinCounter = 0;

    /**
     * @param  iterable<UserRecord>  $users
     * @return list<UserRecord>
     */
    public static function filterAndSortUsers(
        iterable $users,
        string $search = '',
        string $sortBy = 'name',
        string $sortDirection = 'asc',
    ): array {
        $term = mb_strtolower(trim($search));
        $matched = [];

        foreach ($users as $user) {
            if ($term === '' || self::userMatches($user, $term)) {
                $matched[] = $user;
            }
        }

        $desc = strtolower(trim($sortDirection)) === 'desc';
        $field = strtolower(trim($sortBy));

        usort($matched, static function (UserRecord $a, UserRecord $b) use ($field, $desc): int {
            $cmp = match ($field) {
                'email' => strcasecmp($a->email, $b->email),
                'username' => strcasecmp((string) $a->username, (string) $b->username),
                'id' => strcasecmp((string) $a->identifier(), (string) $b->identifier()),
                default => strcasecmp($a->name, $b->name) ?: strcasecmp($a->email, $b->email),
            };

            return $desc ? -$cmp : $cmp;
        });

        return $matched;
    }

    /**
     * @param  iterable<DeviceRecord>  $devices
     * @return list<DeviceRecord>
     */
    public static function filterAndSortDevices(
        iterable $devices,
        string $search = '',
        string $sortBy = 'name',
        string $sortDirection = 'asc',
    ): array {
        $term = mb_strtolower(trim($search));
        $matched = [];

        foreach ($devices as $device) {
            if ($term === '' || self::deviceMatches($device, $term)) {
                $matched[] = $device;
            }
        }

        $desc = strtolower(trim($sortDirection)) === 'desc';
        $field = strtolower(trim($sortBy));

        usort($matched, static function (DeviceRecord $a, DeviceRecord $b) use ($field, $desc): int {
            $cmp = $field === 'id'
                ? strcasecmp((string) $a->identifier(), (string) $b->identifier())
                : (strcasecmp($a->name, $b->name) ?: strcasecmp((string) $a->identifier(), (string) $b->identifier()));

            return $desc ? -$cmp : $cmp;
        });

        return $matched;
    }

    /**
     * @param  iterable<UserRecord>  $users
     */
    public static function findByUsername(iterable $users, string $username): ?UserRecord
    {
        $normalized = UsernameNormalizer::normalize($username);
        if ($normalized === null) {
            return null;
        }

        foreach ($users as $user) {
            if ($user->username !== null && UsernameNormalizer::normalize($user->username) === $normalized) {
                return $user;
            }
        }

        return null;
    }

    /**
     * @param  iterable<UserRecord>  $users
     */
    public static function findByIdentifier(iterable $users, string $identifier): ?UserRecord
    {
        $trimmed = trim($identifier);
        if ($trimmed === '') {
            return null;
        }

        $lowerEmail = mb_strtolower($trimmed);
        $normalizedUsername = UsernameNormalizer::normalize($trimmed);

        foreach ($users as $user) {
            if (mb_strtolower($user->email) === $lowerEmail) {
                return $user;
            }
            if ($normalizedUsername !== null
                && $user->username !== null
                && UsernameNormalizer::normalize($user->username) === $normalizedUsername
            ) {
                return $user;
            }
        }

        return null;
    }

    /**
     * @param  iterable<UserRecord>  $users
     * @param  list<int|string>  $excludeIds
     * @return list<UserDirectoryEntry>
     */
    public static function searchDirectory(
        iterable $users,
        string $query,
        int $limit = 10,
        array $excludeIds = [],
    ): array {
        $rawTerm = mb_strtolower(trim($query));
        $handleTerm = ltrim($rawTerm, '@');
        if ($handleTerm === '' || $limit <= 0) {
            return [];
        }

        $excluded = [];
        foreach ($excludeIds as $id) {
            $excluded[trim((string) $id)] = true;
        }

        $usernameEnabled = UsimConfig::identity()->username->enabled;
        $entries = [];

        foreach ($users as $user) {
            $idKey = trim((string) $user->identifier());
            if (isset($excluded[$idKey]) || $user->isRoot()) {
                continue;
            }

            if ($usernameEnabled) {
                $matched = $user->username !== null
                    && str_contains(mb_strtolower($user->username), $handleTerm);
            } else {
                $nameMatch = ! str_starts_with($rawTerm, '@')
                    && str_contains(mb_strtolower($user->name), $handleTerm);
                $emailFallbackMatch = ! str_starts_with($rawTerm, '@')
                    && str_contains(mb_strtolower($user->email), $handleTerm);
                $matched = $nameMatch || $emailFallbackMatch;
            }

            if ($matched) {
                $entries[] = UserDirectoryEntry::fromUserRecord($user);
            }
        }

        usort($entries, static function (UserDirectoryEntry $a, UserDirectoryEntry $b) use ($handleTerm): int {
            $aExact = $a->username !== null && mb_strtolower($a->username) === $handleTerm ? 0 : 1;
            $bExact = $b->username !== null && mb_strtolower($b->username) === $handleTerm ? 0 : 1;

            return ($aExact <=> $bExact) ?: strcasecmp($a->name, $b->name);
        });

        return array_slice($entries, 0, $limit);
    }

    /**
     * @param  iterable<UserRecord>  $users
     * @return list<UnitMemberRecord>
     */
    public static function membersOfUnit(iterable $users, string $unitSlug, string $search = ''): array
    {
        $slug = trim($unitSlug);
        if ($slug === '') {
            return [];
        }

        $term = mb_strtolower(ltrim(trim($search), '@'));
        $members = [];
        $index = 0;

        foreach ($users as $user) {
            if (! array_key_exists($slug, $user->unitRoles)) {
                continue;
            }

            $roles = $user->unitRoles[$slug];
            if ($term !== '' && ! self::memberMatches($user, $roles, $term)) {
                continue;
            }

            $members[] = new UnitMemberRecord(
                user: $user,
                roles: $roles,
                joinedAt: $user->unitJoinedAt[$slug] ?? null,
                orderIndex: $index++,
            );
        }

        usort($members, static function (UnitMemberRecord $a, UnitMemberRecord $b): int {
            $aTime = $a->joinedAt ?? '9999-12-31T23:59:59Z';
            $bTime = $b->joinedAt ?? '9999-12-31T23:59:59Z';

            return strcmp($aTime, $bTime) ?: ($a->orderIndex <=> $b->orderIndex);
        });

        return $members;
    }

    /**
     * @param  array<string, string>  $existingJoinedAt
     * @param  array<string, list<string>>  $nextUnitRoles
     * @param  array<array-key, mixed>  $incomingJoinedAt
     * @return array<string, string>
     */
    public static function mergeUnitJoinedAt(
        array $existingJoinedAt,
        array $nextUnitRoles,
        array $incomingJoinedAt = [],
    ): array {
        $normalizedIncoming = self::normalizeUnitJoinedAt($incomingJoinedAt);
        $merged = [];

        foreach (array_keys($nextUnitRoles) as $slug) {
            if (isset($normalizedIncoming[$slug])) {
                $merged[$slug] = $normalizedIncoming[$slug];
            } elseif (isset($existingJoinedAt[$slug])) {
                $merged[$slug] = $existingJoinedAt[$slug];
            } else {
                self::$monotonicJoinCounter++;
                $merged[$slug] = now()->format('Y-m-d\TH:i:s.uP').'#'.str_pad((string) self::$monotonicJoinCounter, 6, '0', STR_PAD_LEFT);
            }
        }

        return $merged;
    }

    /**
     * @param  array<array-key, mixed>  $rawJoinedAt
     * @return array<string, string>
     */
    public static function normalizeUnitJoinedAt(array $rawJoinedAt): array
    {
        $normalized = [];
        foreach ($rawJoinedAt as $rawSlug => $rawTimestamp) {
            $slug = trim((string) $rawSlug);
            if ($slug !== '' && is_string($rawTimestamp) && trim($rawTimestamp) !== '') {
                $normalized[$slug] = trim($rawTimestamp);
            }
        }

        return $normalized;
    }

    /**
     * @param  array<array-key, mixed>  $unitRoles
     * @return array<string, list<string>>
     */
    public static function normalizeUnitRoles(array $unitRoles): array
    {
        $normalized = [];

        foreach ($unitRoles as $rawSlug => $rawRoles) {
            $slug = trim((string) $rawSlug);
            if ($slug === '' || ! is_array($rawRoles)) {
                continue;
            }

            $normalized[$slug] = self::normalizeStringList($rawRoles);
        }

        return $normalized;
    }

    /**
     * @param  array<array-key, mixed>  $items
     * @return list<string>
     */
    public static function normalizeStringList(array $items): array
    {
        $unique = [];
        foreach ($items as $item) {
            if (is_string($item) && trim($item) !== '') {
                $unique[trim($item)] = true;
            }
        }

        return array_keys($unique);
    }

    /**
     * @param  list<int|string>  $unitIds
     * @param  list<string>  $unitSlugs
     * @return list<string>
     */
    public static function resolveUnitSlugs(
        array $unitIds,
        array $unitSlugs,
        UnitRepositoryInterface $units,
    ): array {
        $resolved = [];
        foreach ([...$unitSlugs, ...$unitIds] as $candidate) {
            $record = $units->findBySlug(trim((string) $candidate)) ?? $units->findById($candidate);
            if ($record !== null) {
                $resolved[$record->slug] = true;
            }
        }

        return array_keys($resolved);
    }

    /**
     * @param  list<string>  $roles
     */
    private static function memberMatches(UserRecord $user, array $roles, string $term): bool
    {
        $haystack = mb_strtolower(implode(' ', [
            $user->name,
            $user->username ?? '',
            implode(' ', $roles),
        ]));

        return str_contains($haystack, $term);
    }

    private static function userMatches(UserRecord $user, string $term): bool
    {
        $cleanTerm = ltrim($term, '@');
        $haystack = mb_strtolower(implode(' ', [
            $user->name,
            $user->username ?? '',
            $user->email,
            implode(' ', $user->allRoleNames()),
        ]));

        return str_contains($haystack, $term) || ($cleanTerm !== '' && str_contains($haystack, $cleanTerm));
    }

    private static function deviceMatches(DeviceRecord $device, string $term): bool
    {
        $haystack = mb_strtolower(implode(' ', [
            $device->name,
            implode(' ', $device->unitSlugs),
            implode(' ', $device->roles),
        ]));

        return str_contains($haystack, $term);
    }
}
