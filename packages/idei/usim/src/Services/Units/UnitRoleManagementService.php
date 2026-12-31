<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Units;

use Idei\Usim\Contracts\Repositories\PermissionRepositoryInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\PermissionRecord;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\DTOs\Units\UnitOperationResult;
use Idei\Usim\Services\Access\PermissionChangeNotifier;
use Idei\Usim\Support\UsimConfig;

/**
 * Manages unit-scoped custom roles (`usim_unit_id = <unit>`) and deny-by-default assignable permissions.
 */
class UnitRoleManagementService
{
    private const string ROLE_NAME_PATTERN = '/^[a-zA-Z0-9][a-zA-Z0-9_.-]{1,48}$/';

    private readonly UnitRepositoryInterface $units;

    private readonly RoleRepositoryInterface $roles;

    private readonly PermissionRepositoryInterface $permissions;

    private readonly UserRepositoryInterface $users;

    private readonly UnitGovernancePolicy $policy;

    private readonly ?PermissionChangeNotifier $explicitPermissionNotifier;

    public function __construct(
        ?UnitRepositoryInterface $units = null,
        ?RoleRepositoryInterface $roles = null,
        ?PermissionRepositoryInterface $permissions = null,
        ?UserRepositoryInterface $users = null,
        ?UnitGovernancePolicy $policy = null,
        ?PermissionChangeNotifier $permissionNotifier = null,
    ) {
        $this->units = $units ?? app(UnitRepositoryInterface::class);
        $this->roles = $roles ?? app(RoleRepositoryInterface::class);
        $this->permissions = $permissions ?? app(PermissionRepositoryInterface::class);
        $this->users = $users ?? app(UserRepositoryInterface::class);
        $this->policy = $policy ?? new UnitGovernancePolicy;
        $this->explicitPermissionNotifier = $permissionNotifier;
    }

    /**
     * All operational roles assignable to members of a unit (global operational + unit-scoped custom roles).
     *
     * @return list<RoleRecord>
     */
    public function availableRolesForUnit(string $unitSlug): array
    {
        $unit = $this->units->findBySlug(trim($unitSlug));
        $scope = $unit !== null ? ($unit->id ?? $unit->slug) : trim($unitSlug);
        $all = $this->roles->allForUnit($scope, 'web', includeGlobal: true);
        $allowDelegation = UsimConfig::unitsPolicy()->selfManaged->allowAdminDelegation;
        $adminRole = $this->policy->adminRoleName();
        $filtered = [];

        foreach ($all as $role) {
            if ($this->policy->isReservedSystemRole($role->name)) {
                continue;
            }
            if (! $allowDelegation && ($role->name === $adminRole || $role->name === 'admin')) {
                continue;
            }
            $filtered[$role->name] = $role;
        }

        return array_values($filtered);
    }

    /**
     * Custom roles defined exclusively within the target unit (`isGlobal() === false`).
     *
     * @return list<RoleRecord>
     */
    public function customRolesForUnit(string $unitSlug): array
    {
        $unit = $this->units->findBySlug(trim($unitSlug));
        if ($unit === null) {
            return [];
        }

        $byId = $unit->id !== null ? $this->roles->allForUnit($unit->id, 'web', includeGlobal: false) : [];
        if ($byId !== []) {
            return $byId;
        }

        return $this->roles->allForUnit($unit->slug, 'web', includeGlobal: false);
    }

    /**
     * List existing permissions permitted by the application's `assignable_permissions` allowlist.
     *
     * @return list<PermissionRecord>
     */
    public function assignablePermissions(): array
    {
        $allowed = [];
        foreach ($this->permissions->all('web') as $permission) {
            if ($this->policy->isPermissionAssignable($permission->name)) {
                $allowed[] = $permission;
            }
        }

        return $allowed;
    }

    /**
     * Create or update a unit-scoped custom role and synchronize its allowlisted permissions.
     *
     * @param  list<string>  $permissionNames
     */
    public function saveCustomRole(
        UserRecord $actor,
        string $unitSlug,
        string $roleName,
        array $permissionNames,
    ): UnitOperationResult {
        if (! UsimConfig::unitsPolicy()->selfManaged->allowCustomRoles) {
            return UnitOperationResult::failed($this->msg('custom_roles_disabled', 'Custom unit roles are disabled.'));
        }

        $unit = $this->resolveAdministeredUnit($actor, $unitSlug);
        if (! $unit instanceof UnitRecord) {
            return UnitOperationResult::failed($this->msg('forbidden', 'Only unit administrators can manage unit roles.'));
        }

        $cleanName = trim($roleName);
        $nameError = $this->validateCustomRoleName($cleanName);
        if ($nameError !== null) {
            return UnitOperationResult::failed($nameError, ['role_name' => [$nameError]]);
        }

        $disallowed = $this->detectDisallowedPermissions($permissionNames);
        if ($disallowed !== []) {
            $err = $this->msg('forbidden_permission', 'One or more requested permissions are not assignable to unit roles.');

            return UnitOperationResult::failed($err, ['permissions' => [$err]]);
        }

        $allowedPerms = $this->policy->filterAssignablePermissions($permissionNames);
        foreach ($allowedPerms as $permName) {
            $this->permissions->ensure($permName, 'web');
        }

        $existingRole = ($unit->id !== null ? $this->roles->findByNameForUnit($cleanName, $unit->id, 'web', fallbackToGlobal: false) : null)
            ?? $this->roles->findByNameForUnit($cleanName, $unit->slug, 'web', fallbackToGlobal: false);

        $upserted = $this->roles->upsert(new RoleRecord(
            name: $cleanName,
            guardName: 'web',
            homeScreen: 'home',
            priority: 50,
            permissionNames: $allowedPerms,
            unitId: $unit->id ?? $unit->slug,
            unitSlug: $unit->slug,
        ));

        $synced = $this->roles->syncPermissions($upserted->identifier(), $allowedPerms, 'web') ?? $upserted;

        if ($existingRole !== null) {
            $this->resolvePermissionNotifier()->notifyRolePermissionsChanged(
                previousRole: $existingRole,
                updatedRole: $synced,
                unitSlug: $unit->slug,
                unitName: $unit->resolvedDisplayName(),
                reason: 'unit_role_permissions_updated',
            );
        }

        return UnitOperationResult::success(
            message: $this->msg('role_saved', 'Unit role saved successfully.'),
            unit: $unit,
        );
    }

    public function deleteCustomRole(UserRecord $actor, string $unitSlug, string $roleName): UnitOperationResult
    {
        $unit = $this->resolveAdministeredUnit($actor, $unitSlug);
        if (! $unit instanceof UnitRecord) {
            return UnitOperationResult::failed($this->msg('forbidden', 'Only unit administrators can manage unit roles.'));
        }

        $cleanName = trim($roleName);
        $existing = ($unit->id !== null ? $this->roles->findByNameForUnit($cleanName, $unit->id, 'web', fallbackToGlobal: false) : null)
            ?? $this->roles->findByNameForUnit($cleanName, $unit->slug, 'web', fallbackToGlobal: false);

        if ($existing === null || $existing->isGlobal()) {
            return UnitOperationResult::failed($this->msg('role_not_found', 'Custom unit role not found.'));
        }

        $affectedMembers = array_values(array_filter(
            $this->users->membersOfUnit($unit->slug),
            static fn ($member): bool => $member->hasRole($cleanName),
        ));

        $this->detachRoleFromUnitMembers($unit->slug, $cleanName);
        $this->roles->delete($existing->identifier(), 'web');

        $this->resolvePermissionNotifier()->notifyUnitRoleDeleted(
            unitSlug: $unit->slug,
            unitName: $unit->resolvedDisplayName(),
            deletedRoleName: $cleanName,
            affectedMembers: $affectedMembers,
            fallbackRole: $this->policy->defaultMemberRoleName(),
        );

        return UnitOperationResult::success(
            message: $this->msg('role_deleted', 'Unit role deleted.'),
            unit: $unit,
        );
    }

    private function resolveAdministeredUnit(UserRecord $actor, string $unitSlug): ?UnitRecord
    {
        $unit = $this->units->findBySlug(trim($unitSlug));
        if ($unit === null || ! $this->policy->isSelfManageableUnit($unit)) {
            return null;
        }

        return $this->policy->isUnitAdmin($actor, $unit->slug) ? $unit : null;
    }

    private function validateCustomRoleName(string $name): ?string
    {
        if ($name === '' || preg_match(self::ROLE_NAME_PATTERN, $name) !== 1) {
            return $this->msg('invalid_role_name', 'Invalid role name. Use letters, numbers, hyphens, or underscores.');
        }

        if ($this->policy->isReservedSystemRole($name) || $this->roles->findByName($name, 'web') !== null) {
            return $this->msg('reserved_role_name', 'This role name conflicts with a global system role.');
        }

        return null;
    }

    /**
     * @param  list<string>  $candidates
     * @return list<string>
     */
    private function detectDisallowedPermissions(array $candidates): array
    {
        $disallowed = [];
        foreach ($candidates as $candidate) {
            $trimmed = trim($candidate);
            if ($trimmed !== '' && ! $this->policy->isPermissionAssignable($trimmed)) {
                $disallowed[] = $trimmed;
            }
        }

        return $disallowed;
    }

    private function detachRoleFromUnitMembers(string $unitSlug, string $deletedRoleName): void
    {
        $fallbackRole = $this->policy->defaultMemberRoleName();

        foreach ($this->users->membersOfUnit($unitSlug) as $member) {
            if (! $member->hasRole($deletedRoleName)) {
                continue;
            }

            $remainingRoles = array_values(array_filter(
                $member->roles,
                static fn (string $r): bool => $r !== $deletedRoleName,
            ));

            if ($remainingRoles === []) {
                $remainingRoles = [$fallbackRole];
            }

            $nextUnitRoles = $member->user->unitRoles;
            $nextUnitRoles[$unitSlug] = $remainingRoles;
            $this->users->upsert($this->rebuildUserWithUnitRoles($member->user, $nextUnitRoles));
        }
    }

    /**
     * @param  array<string, list<string>>  $unitRoles
     */
    private function rebuildUserWithUnitRoles(UserRecord $user, array $unitRoles): UserRecord
    {
        $global = [];
        foreach ($unitRoles as $roles) {
            foreach ($roles as $r) {
                $global[$r] = true;
            }
        }

        return new UserRecord(
            name: $user->name,
            email: $user->email,
            passwordHash: $user->passwordHash,
            profileImage: $user->profileImage,
            emailVerifiedAt: $user->emailVerifiedAt,
            termsAcceptedAt: $user->termsAcceptedAt,
            unitRoles: $unitRoles,
            globalRoles: array_keys($global),
            attributes: $user->attributes,
            id: $user->id,
            username: $user->username,
            unitJoinedAt: $user->unitJoinedAt,
        );
    }

    private function resolvePermissionNotifier(): PermissionChangeNotifier
    {
        if ($this->explicitPermissionNotifier !== null) {
            return $this->explicitPermissionNotifier;
        }

        if (app()->bound(PermissionChangeNotifier::class)) {
            $candidate = app(PermissionChangeNotifier::class);
            if ($candidate instanceof PermissionChangeNotifier) {
                return $candidate;
            }
        }

        return new PermissionChangeNotifier($this->users, $this->units);
    }

    private function msg(string $suffix, string $fallback): string
    {
        $key = "usim::units.messages.{$suffix}";
        $translated = __($key);

        return is_string($translated) && $translated !== '' && $translated !== $key ? $translated : $fallback;
    }
}
