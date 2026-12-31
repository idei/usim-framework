<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Access;

use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\DTOs\Persistence\UnitMemberRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Events\UserPermissionsChanged;
use Illuminate\Support\Facades\Auth;

/**
 * Computes diffs on role/permission mutations and dispatches `UserPermissionsChanged`
 * events only when a user's effective access actually changed.
 */
class PermissionChangeNotifier
{
    public function __construct(
        private readonly ?UserRepositoryInterface $users = null,
        private readonly ?UnitRepositoryInterface $units = null,
    ) {}

    /**
     * @param  list<string>  $previousRoles
     * @param  list<string>  $currentRoles
     */
    public function notifyUserRolesChanged(
        UserRecord $user,
        array $previousRoles,
        array $currentRoles,
        string $reason,
        ?string $unitSlug = null,
        ?string $unitName = null,
    ): void {
        $prev = $this->normalizeList($previousRoles);
        $curr = $this->normalizeList($currentRoles);

        $addedRoles = array_values(array_diff($curr, $prev));
        $removedRoles = array_values(array_diff($prev, $curr));

        if ($addedRoles === [] && $removedRoles === []) {
            return;
        }

        [$actorId, $actorName] = $this->resolveCurrentActor();
        $resolvedUnitName = $this->resolveUnitName($unitSlug, $unitName);

        UserPermissionsChanged::dispatch(
            userId: $user->identifier(),
            userName: $user->name,
            userEmail: $user->email,
            reason: $reason,
            unitSlug: $unitSlug,
            unitName: $resolvedUnitName,
            roleName: null,
            addedRoles: $addedRoles,
            removedRoles: $removedRoles,
            addedPermissions: [],
            removedPermissions: [],
            changedByName: $actorName,
            changedById: $actorId,
        );
    }

    public function notifyRolePermissionsChanged(
        RoleRecord $previousRole,
        RoleRecord $updatedRole,
        ?string $unitSlug = null,
        ?string $unitName = null,
        string $reason = 'role_permissions_updated',
    ): void {
        if ($updatedRole->guardName !== 'web') {
            return;
        }

        $prev = $this->normalizeList($previousRole->permissionNames);
        $curr = $this->normalizeList($updatedRole->permissionNames);

        $addedPermissions = array_values(array_diff($curr, $prev));
        $removedPermissions = array_values(array_diff($prev, $curr));

        if ($addedPermissions === [] && $removedPermissions === []) {
            return;
        }

        $usersRepo = $this->resolveUsersRepository();
        if ($usersRepo === null) {
            return;
        }

        [$actorId, $actorName] = $this->resolveCurrentActor();
        $resolvedUnitName = $this->resolveUnitName($unitSlug, $unitName);
        $affectedUsers = $this->resolveUsersAffectedByRole($usersRepo, $updatedRole->name, $unitSlug);

        foreach ($affectedUsers as $user) {
            UserPermissionsChanged::dispatch(
                userId: $user->identifier(),
                userName: $user->name,
                userEmail: $user->email,
                reason: $reason,
                unitSlug: $unitSlug,
                unitName: $resolvedUnitName,
                roleName: $updatedRole->name,
                addedRoles: [],
                removedRoles: [],
                addedPermissions: $addedPermissions,
                removedPermissions: $removedPermissions,
                changedByName: $actorName,
                changedById: $actorId,
            );
        }
    }

    /**
     * @param  list<UnitMemberRecord>  $affectedMembers
     */
    public function notifyUnitRoleDeleted(
        string $unitSlug,
        ?string $unitName,
        string $deletedRoleName,
        array $affectedMembers,
        ?string $fallbackRole = null,
    ): void {
        if ($affectedMembers === []) {
            return;
        }

        [$actorId, $actorName] = $this->resolveCurrentActor();
        $resolvedUnitName = $this->resolveUnitName($unitSlug, $unitName);

        foreach ($affectedMembers as $member) {
            if ($member->user->isRoot()) {
                continue;
            }

            $remaining = array_values(array_filter(
                $member->roles,
                static fn (string $r): bool => $r !== $deletedRoleName,
            ));

            $addedRoles = ($remaining === [] && $fallbackRole !== null && trim($fallbackRole) !== '')
                ? [trim($fallbackRole)]
                : [];

            UserPermissionsChanged::dispatch(
                userId: $member->user->identifier(),
                userName: $member->user->name,
                userEmail: $member->user->email,
                reason: 'unit_role_deleted',
                unitSlug: $unitSlug,
                unitName: $resolvedUnitName,
                roleName: $deletedRoleName,
                addedRoles: $addedRoles,
                removedRoles: [$deletedRoleName],
                addedPermissions: [],
                removedPermissions: [],
                changedByName: $actorName,
                changedById: $actorId,
            );
        }
    }

    /**
     * @return list<UserRecord>
     */
    private function resolveUsersAffectedByRole(
        UserRepositoryInterface $usersRepo,
        string $roleName,
        ?string $unitSlug,
    ): array {
        $affected = [];
        $seen = [];

        if ($unitSlug !== null && trim($unitSlug) !== '') {
            foreach ($usersRepo->membersOfUnit($unitSlug) as $member) {
                if ($member->user->isRoot() || ! $member->hasRole($roleName)) {
                    continue;
                }
                $key = (string) $member->user->identifier();
                if (! isset($seen[$key])) {
                    $seen[$key] = true;
                    $affected[] = $member->user;
                }
            }

            return $affected;
        }

        foreach ($usersRepo->all() as $user) {
            if ($user->isRoot() || ! in_array($roleName, $user->allRoleNames(), true)) {
                continue;
            }
            $key = (string) $user->identifier();
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $affected[] = $user;
            }
        }

        return $affected;
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function normalizeList(array $values): array
    {
        $clean = [];
        foreach ($values as $value) {
            $trimmed = trim($value);
            if ($trimmed !== '') {
                $clean[$trimmed] = $trimmed;
            }
        }

        $result = array_values($clean);
        sort($result);

        return $result;
    }

    private function resolveUsersRepository(): ?UserRepositoryInterface
    {
        if ($this->users !== null) {
            return $this->users;
        }

        return app()->bound(UserRepositoryInterface::class)
            ? app(UserRepositoryInterface::class)
            : null;
    }

    private function resolveUnitsRepository(): ?UnitRepositoryInterface
    {
        if ($this->units !== null) {
            return $this->units;
        }

        return app()->bound(UnitRepositoryInterface::class)
            ? app(UnitRepositoryInterface::class)
            : null;
    }

    private function resolveUnitName(?string $unitSlug, ?string $unitName): ?string
    {
        if ($unitName !== null && trim($unitName) !== '') {
            return trim($unitName);
        }

        if ($unitSlug === null || trim($unitSlug) === '') {
            return null;
        }

        $unitsRepo = $this->resolveUnitsRepository();
        $unit = $unitsRepo?->findBySlug(trim($unitSlug));

        return $unit !== null ? $unit->resolvedDisplayName() : $unitSlug;
    }

    /**
     * @return array{0: int|string|null, 1: ?string}
     */
    private function resolveCurrentActor(): array
    {
        $actor = Auth::user();
        if (! is_object($actor)) {
            return [null, null];
        }

        $id = method_exists($actor, 'getAuthIdentifier') ? $actor->getAuthIdentifier() : null;
        $resolvedId = is_int($id) || is_string($id) ? $id : null;

        $name = null;
        if (method_exists($actor, 'getDisplayName')) {
            $candidate = $actor->getDisplayName();
            $name = is_string($candidate) && trim($candidate) !== '' ? trim($candidate) : null;
        } elseif (isset($actor->name) && is_string($actor->name) && trim($actor->name) !== '') {
            $name = trim($actor->name);
        } elseif (isset($actor->email) && is_string($actor->email) && trim($actor->email) !== '') {
            $name = trim($actor->email);
        }

        return [$resolvedId, $name];
    }
}
