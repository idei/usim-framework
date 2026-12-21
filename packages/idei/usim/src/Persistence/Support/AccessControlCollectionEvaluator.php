<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Support;

use Idei\Usim\DTOs\Persistence\PermissionRecord;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;

/**
 * Shared pure-PHP sorting, filtering, and config-parsing helpers for non-SQL access-control drivers.
 */
final class AccessControlCollectionEvaluator
{
    /**
     * @param  iterable<UnitRecord>  $units
     * @return list<UnitRecord>
     */
    public static function sortUnits(iterable $units, bool $operationalOnly = false): array
    {
        $filtered = [];
        foreach ($units as $unit) {
            if (! $operationalOnly || $unit->isOperational()) {
                $filtered[] = $unit;
            }
        }

        return $filtered;
    }

    /**
     * @param  iterable<PermissionRecord>  $permissions
     * @return list<PermissionRecord>
     */
    public static function sortPermissions(iterable $permissions, ?string $guardName = null): array
    {
        $targetGuard = $guardName !== null && trim($guardName) !== '' ? trim($guardName) : null;
        $filtered = [];

        foreach ($permissions as $permission) {
            if ($targetGuard === null || $permission->guardName === $targetGuard) {
                $filtered[] = $permission;
            }
        }

        usort($filtered, static fn (PermissionRecord $a, PermissionRecord $b): int => strcmp($a->name, $b->name)
            ?: strcmp($a->guardName, $b->guardName));

        return $filtered;
    }

    /**
     * @param  iterable<RoleRecord>  $roles
     * @return list<RoleRecord>
     */
    public static function sortRoles(iterable $roles, ?string $guardName = null): array
    {
        $targetGuard = $guardName !== null && trim($guardName) !== '' ? trim($guardName) : null;
        $filtered = [];

        foreach ($roles as $role) {
            if ($targetGuard === null || $role->guardName === $targetGuard) {
                $filtered[] = $role;
            }
        }

        usort($filtered, static fn (RoleRecord $a, RoleRecord $b): int => ($a->priority <=> $b->priority)
            ?: strcasecmp($a->name, $b->name)
            ?: strcmp($a->guardName, $b->guardName));

        return $filtered;
    }

    /**
     * Parse a composite identifier ("guard:name", "guard@unit:name") or a plain name/ID.
     *
     * @return array{guard: ?string, name: string, unit: ?string}
     */
    public static function parseCompositeKey(int|string $idOrName, ?string $guardName = null): array
    {
        $fallbackGuard = $guardName !== null && trim($guardName) !== '' ? trim($guardName) : null;

        if (is_string($idOrName) && str_contains($idOrName, ':')) {
            [$rawPrefix, $rawName] = explode(':', $idOrName, 2);
            $unit = null;
            $rawGuard = $rawPrefix;

            if (str_contains($rawPrefix, '@')) {
                [$rawGuard, $rawUnit] = explode('@', $rawPrefix, 2);
                $trimmedUnit = trim($rawUnit);
                $unit = $trimmedUnit !== '' ? $trimmedUnit : null;
            }

            $parsedGuard = trim($rawGuard);

            return [
                'guard' => $parsedGuard !== '' ? $parsedGuard : $fallbackGuard,
                'name' => trim($rawName),
                'unit' => $unit,
            ];
        }

        return [
            'guard' => $fallbackGuard,
            'name' => trim((string) $idOrName),
            'unit' => null,
        ];
    }

    public static function resolveStorageDirectory(?string $explicitPath = null): string
    {
        if ($explicitPath !== null && trim($explicitPath) !== '') {
            return rtrim($explicitPath, '/\\');
        }

        $configured = config('usim.repositories.options.storage_path');
        if (is_string($configured) && trim($configured) !== '') {
            return rtrim($configured, '/\\');
        }

        return rtrim(storage_path('app/usim'), '/\\');
    }
}
