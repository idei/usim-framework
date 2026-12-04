<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Support;

use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\DTOs\Persistence\DeviceRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;

/**
 * Shared pure-PHP filtering, sorting, and normalization helpers for non-SQL user and device drivers.
 */
final class ActorCollectionEvaluator
{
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

    private static function userMatches(UserRecord $user, string $term): bool
    {
        $haystack = mb_strtolower(implode(' ', [
            $user->name,
            $user->email,
            implode(' ', $user->allRoleNames()),
        ]));

        return str_contains($haystack, $term);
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
