<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Units;

use Idei\Usim\DTOs\Persistence\UnitMemberRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Services\Auth\RegistrationOnboardingResolver;
use Idei\Usim\Support\Config\SelfManagedUnitsConfig;
use Idei\Usim\Support\UsimConfig;

/**
 * Stateless authorization and invariant policy for self-managed organizational units.
 */
final class UnitGovernancePolicy
{
    /** @var list<string> */
    private const array UNCONDITIONALLY_FORBIDDEN_PERMISSIONS = [
        'manage.roles',
        'debug',
        'create.users',
        'remove.users',
    ];

    /** @var list<string> */
    private const array AVAILABLE_UNIT_ICONS = [
        'users',
        'globe',
        'folder',
        'layout-grid',
        'shield',
        'briefcase',
        'file',
        'bolt',
        'sliders',
        'sparkles',
    ];

    /**
     * @return list<string>
     */
    public static function allowedIcons(): array
    {
        return self::AVAILABLE_UNIT_ICONS;
    }

    public function isMember(UserRecord $user, string $unitSlug): bool
    {
        $slug = trim($unitSlug);

        return $slug !== '' && array_key_exists($slug, $user->unitRoles);
    }

    public function isUnitAdmin(UserRecord $user, string $unitSlug): bool
    {
        if ($user->isRoot()) {
            return true;
        }

        $roles = $user->rolesForUnit($unitSlug);
        $creatorRole = $this->adminRoleName();

        return in_array($creatorRole, $roles, true) || in_array('admin', $roles, true);
    }

    public function isBaselineUnit(UnitRecord $unit): bool
    {
        return $unit->slug === UsimConfig::unitsPolicy()->defaultUnit;
    }

    public function isSelfManageableUnit(UnitRecord $unit): bool
    {
        return ! $unit->isSystem() && ! $this->isBaselineUnit($unit);
    }

    public function adminRoleName(): string
    {
        return UsimConfig::unitsPolicy()->selfManaged->creatorRole;
    }

    public function defaultMemberRoleName(): string
    {
        return UsimConfig::unitsPolicy()->selfManaged->defaultMemberRole;
    }

    public function isReservedSystemRole(string $roleName): bool
    {
        $clean = trim($roleName);
        if ($clean === '') {
            return true;
        }

        return in_array($clean, [
            'root',
            'developer',
            'guest',
            RegistrationOnboardingResolver::defaultRegisteringRole(),
        ], true);
    }

    /**
     * Deny-by-default check for permissions assignable to unit-scoped custom roles.
     */
    public function isPermissionAssignable(string $permissionName, ?SelfManagedUnitsConfig $config = null): bool
    {
        $perm = trim($permissionName);
        if ($perm === '' || in_array($perm, self::UNCONDITIONALLY_FORBIDDEN_PERMISSIONS, true)) {
            return false;
        }

        if (str_starts_with($perm, 'admin.')) {
            return false;
        }

        $effective = $config ?? UsimConfig::unitsPolicy()->selfManaged;
        foreach ($effective->assignablePermissions as $pattern) {
            if ($this->matchesPattern($perm, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $candidates
     * @return list<string>
     */
    public function filterAssignablePermissions(array $candidates, ?SelfManagedUnitsConfig $config = null): array
    {
        $effective = $config ?? UsimConfig::unitsPolicy()->selfManaged;
        $allowed = [];

        foreach ($candidates as $candidate) {
            $trimmed = trim($candidate);
            if ($this->isPermissionAssignable($trimmed, $effective)) {
                $allowed[$trimmed] = true;
            }
        }

        $list = array_keys($allowed);
        sort($list);

        return $list;
    }

    /**
     * @param  list<UnitMemberRecord>  $orderedMembers
     */
    public function countAdminsExcluding(array $orderedMembers, int|string $excludedUserId): int
    {
        $excludedKey = trim((string) $excludedUserId);
        $adminRole = $this->adminRoleName();
        $count = 0;

        foreach ($orderedMembers as $member) {
            if (trim((string) $member->user->identifier()) === $excludedKey) {
                continue;
            }
            if ($member->hasRole($adminRole) || $member->hasRole('admin')) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Select the earliest-joined remaining member when the sole admin leaves a unit.
     *
     * @param  list<UnitMemberRecord>  $orderedMembers
     */
    public function findEarliestSuccessor(array $orderedMembers, int|string $departingUserId): ?UnitMemberRecord
    {
        $departingKey = trim((string) $departingUserId);

        foreach ($orderedMembers as $member) {
            if (trim((string) $member->user->identifier()) !== $departingKey) {
                return $member;
            }
        }

        return null;
    }

    private function matchesPattern(string $permission, string $pattern): bool
    {
        $cleanPattern = trim($pattern);
        if ($cleanPattern === '') {
            return false;
        }

        if ($cleanPattern === $permission) {
            return true;
        }

        if (str_ends_with($cleanPattern, '.*')) {
            $prefix = substr($cleanPattern, 0, -1);

            return $prefix !== '' && str_starts_with($permission, $prefix);
        }

        return false;
    }
}
