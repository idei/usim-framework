<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Units;

use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitInvitationRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UnitMemberRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\DTOs\Units\UnitOperationResult;
use Idei\Usim\DTOs\Units\UnitWorkspaceSummaryDTO;
use Idei\Usim\Services\Access\PermissionChangeNotifier;
use Idei\Usim\Support\Config\UnitMembershipPolicy;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Support\Str;

/**
 * Orchestrates user-scoped unit creation, member administration, role delegation, and admin succession.
 */
class UnitWorkspaceService
{
    public const string TOPIC = 'units.workspace';

    private readonly UnitRepositoryInterface $units;

    private readonly UserRepositoryInterface $users;

    private readonly RoleRepositoryInterface $roles;

    private readonly UnitInvitationRepositoryInterface $invitationRepo;

    private readonly UnitInvitationService $invitationService;

    private readonly UnitGovernancePolicy $policy;

    private readonly ?PermissionChangeNotifier $explicitPermissionNotifier;

    public function __construct(
        ?UnitRepositoryInterface $units = null,
        ?UserRepositoryInterface $users = null,
        ?RoleRepositoryInterface $roles = null,
        ?UnitInvitationRepositoryInterface $invitationRepo = null,
        ?UnitInvitationService $invitationService = null,
        ?UnitGovernancePolicy $policy = null,
        ?PermissionChangeNotifier $permissionNotifier = null,
    ) {
        $this->units = $units ?? app(UnitRepositoryInterface::class);
        $this->users = $users ?? app(UserRepositoryInterface::class);
        $this->roles = $roles ?? app(RoleRepositoryInterface::class);
        $this->invitationRepo = $invitationRepo ?? app(UnitInvitationRepositoryInterface::class);
        $this->policy = $policy ?? new UnitGovernancePolicy;
        $this->explicitPermissionNotifier = $permissionNotifier;
        $this->invitationService = $invitationService ?? new UnitInvitationService(
            $this->invitationRepo,
            $this->units,
            $this->users,
            $this->roles,
            $this->policy,
        );
    }

    /**
     * List only operational units to which the user belongs.
     *
     * @return list<UnitWorkspaceSummaryDTO>
     */
    public function listUserUnits(UserRecord $user): array
    {
        $freshUser = $this->users->find($user->identifier()) ?? $user;
        $summaries = [];

        foreach ($this->units->all(operationalOnly: true) as $unit) {
            if (! $this->policy->isMember($freshUser, $unit->slug)) {
                continue;
            }
            $summaries[] = $this->buildSummary($freshUser, $unit);
        }

        return $summaries;
    }

    public function findUnitSummary(UserRecord $user, string $unitSlug): ?UnitWorkspaceSummaryDTO
    {
        $freshUser = $this->users->find($user->identifier()) ?? $user;
        $unit = $this->units->findBySlug(trim($unitSlug));

        if ($unit === null || $unit->isSystem() || ! $this->policy->isMember($freshUser, $unit->slug)) {
            return null;
        }

        return $this->buildSummary($freshUser, $unit);
    }

    /**
     * List members of a unit, strictly scoped to members of that unit.
     *
     * @return list<UnitMemberRecord>
     */
    public function listUnitMembers(UserRecord $actor, string $unitSlug, string $search = ''): array
    {
        $freshActor = $this->users->find($actor->identifier()) ?? $actor;
        if (! $freshActor->isRoot() && ! $this->policy->isMember($freshActor, $unitSlug)) {
            return [];
        }

        $actorId = trim((string) $freshActor->identifier());

        return array_values(array_filter(
            $this->users->membersOfUnit($unitSlug, $search),
            static fn (UnitMemberRecord $member): bool => ! $member->user->isRoot()
                || trim((string) $member->user->identifier()) === $actorId,
        ));
    }

    /**
     * Create a new self-managed unit enforcing `min_members` (creator + initial added/invited users).
     *
     * @param  list<array{user_id: int|string, roles?: list<string>}>  $initialSelections
     */
    public function createUnit(
        UserRecord $creator,
        string $name,
        ?string $description,
        ?string $icon,
        array $initialSelections,
    ): UnitOperationResult {
        $selfManaged = UsimConfig::unitsPolicy()->selfManaged;
        if (! $selfManaged->enabled && ! $creator->isRoot()) {
            return UnitOperationResult::failed($this->msg('self_managed_disabled', 'Self-managed units are disabled.'));
        }

        $cleanName = trim($name);
        if ($cleanName === '' || mb_strlen($cleanName) > 120) {
            $err = $this->msg('name_required', 'Unit name is required (max 120 characters).');

            return UnitOperationResult::failed($err, ['name' => [$err]]);
        }

        $targets = $this->normalizeInitialTargets($creator, $initialSelections);
        $requiredInitial = max(0, $selfManaged->minMembers - 1);
        if (count($targets) < $requiredInitial) {
            $err = $this->msg(
                'min_members_required',
                "A unit requires at least {$selfManaged->minMembers} participants (select at least {$requiredInitial} other user).",
                ['min' => $selfManaged->minMembers, 'needed' => $requiredInitial],
            );

            return UnitOperationResult::failed($err, ['members' => [$err]]);
        }

        $slug = $this->generateUniqueSlug($cleanName);
        $resolvedIcon = $this->sanitizeIcon($icon);
        $cleanDesc = $description !== null && trim($description) !== '' ? mb_substr(trim($description), 0, 255) : null;

        $unit = $this->units->upsert(new UnitRecord(
            slug: $slug,
            type: 'unit',
            parentSlug: null,
            name: $cleanName,
            description: $cleanDesc,
            icon: $resolvedIcon,
            createdBy: $creator->identifier(),
            isPredefined: false,
        ));

        $freshCreator = $this->users->find($creator->identifier()) ?? $creator;
        $creatorRoles = $freshCreator->unitRoles;
        $creatorRoles[$unit->slug] = [$this->policy->adminRoleName()];
        $savedCreator = $this->users->upsert($this->withUpdatedUnitRoles($freshCreator, $creatorRoles));

        $this->onboardInitialTargets($savedCreator, $unit, $targets, $selfManaged->membershipPolicy);

        return UnitOperationResult::success(
            message: $this->msg('unit_created', 'Unit created successfully.'),
            unit: $unit,
        );
    }

    public function updateMetadata(
        UserRecord $actor,
        string $unitSlug,
        string $name,
        ?string $description,
        ?string $icon,
    ): UnitOperationResult {
        $unit = $this->resolveAdministeredUnit($actor, $unitSlug);
        if ($unit === null) {
            return UnitOperationResult::failed($this->msg('forbidden', 'Only unit administrators can update this unit.'));
        }

        $cleanName = trim($name);
        if ($cleanName === '' || mb_strlen($cleanName) > 120) {
            $err = $this->msg('name_required', 'Unit name is required (max 120 characters).');

            return UnitOperationResult::failed($err, ['name' => [$err]]);
        }

        $updated = $this->units->upsert(new UnitRecord(
            slug: $unit->slug,
            type: $unit->type,
            parentSlug: $unit->parentSlug,
            id: $unit->id,
            parentId: $unit->parentId,
            name: $cleanName,
            description: $description !== null && trim($description) !== '' ? mb_substr(trim($description), 0, 255) : '',
            icon: $this->sanitizeIcon($icon),
            createdBy: $unit->createdBy,
            isPredefined: $unit->isPredefined,
        ));

        return UnitOperationResult::success(
            message: $this->msg('unit_updated', 'Unit updated successfully.'),
            unit: $updated,
        );
    }

    /**
     * Add directly or send an invitation according to `units.self_managed.membership_policy`.
     *
     * @param  list<string>  $roles
     */
    public function addOrInviteMember(
        UserRecord $actor,
        string $unitSlug,
        int|string $targetUserId,
        array $roles = [],
    ): UnitOperationResult {
        $policyMode = UsimConfig::unitsPolicy()->selfManaged->membershipPolicy;
        if ($policyMode === UnitMembershipPolicy::INVITATION) {
            return $this->invitationService->invite($actor, $unitSlug, $targetUserId, $roles);
        }

        $unit = $this->resolveAdministeredUnit($actor, $unitSlug);
        if ($unit === null) {
            return UnitOperationResult::failed($this->msg('forbidden', 'Only unit administrators can add members.'));
        }

        $target = $this->users->find($targetUserId);
        if ($target === null || $target->isRoot()) {
            return UnitOperationResult::failed($this->msg('user_not_found', 'Target user not found.'));
        }

        if ($this->policy->isMember($target, $unit->slug)) {
            return UnitOperationResult::failed($this->msg('already_member', 'This user is already a member of the unit.'));
        }

        $cleanRoles = $this->sanitizeUnitRoles($unit, $roles, $actor);
        if ($cleanRoles === []) {
            return UnitOperationResult::failed($this->msg('invalid_roles', 'At least one valid role is required.'));
        }

        $nextRoles = $target->unitRoles;
        $nextRoles[$unit->slug] = $cleanRoles;
        $savedTarget = $this->users->upsert($this->withUpdatedUnitRoles($target, $nextRoles));

        $this->resolvePermissionNotifier()->notifyUserRolesChanged(
            user: $savedTarget,
            previousRoles: [],
            currentRoles: $cleanRoles,
            reason: 'unit_member_added',
            unitSlug: $unit->slug,
            unitName: $unit->resolvedDisplayName(),
        );

        return UnitOperationResult::success(
            message: $this->msg('member_added', 'Member added to unit.'),
            unit: $unit,
        );
    }

    /**
     * @param  list<string>  $roles
     */
    public function updateMemberRoles(
        UserRecord $actor,
        string $unitSlug,
        int|string $memberUserId,
        array $roles,
    ): UnitOperationResult {
        $unit = $this->resolveAdministeredUnit($actor, $unitSlug);
        if ($unit === null) {
            return UnitOperationResult::failed($this->msg('forbidden', 'Only unit administrators can change member roles.'));
        }

        $member = $this->users->find($memberUserId);
        if ($member === null || $member->isRoot() || ! $this->policy->isMember($member, $unit->slug)) {
            return UnitOperationResult::failed($this->msg('member_not_found', 'Member not found in this unit.'));
        }

        $cleanRoles = $this->sanitizeUnitRoles($unit, $roles, $actor);
        if ($cleanRoles === []) {
            return UnitOperationResult::failed($this->msg('invalid_roles', 'Each member must hold at least one role.'));
        }

        $adminRole = $this->policy->adminRoleName();
        $hadAdmin = in_array($adminRole, $member->rolesForUnit($unit->slug), true) || in_array('admin', $member->rolesForUnit($unit->slug), true);
        $willHaveAdmin = in_array($adminRole, $cleanRoles, true) || in_array('admin', $cleanRoles, true);

        if ($hadAdmin !== $willHaveAdmin
            && trim((string) $member->identifier()) !== trim((string) $actor->identifier())
            && ! UsimConfig::unitsPolicy()->selfManaged->allowAdminDelegation
            && ! $actor->isRoot()
        ) {
            return UnitOperationResult::failed($this->msg('delegation_disabled', 'Administrator role delegation is disabled.'));
        }

        if ($hadAdmin && ! $willHaveAdmin) {
            $ordered = $this->users->membersOfUnit($unit->slug);
            if ($this->policy->countAdminsExcluding($ordered, $member->identifier()) === 0) {
                return UnitOperationResult::failed($this->msg('last_admin_required', 'A unit must retain at least one administrator.'));
            }
        }

        $previousRoles = $member->rolesForUnit($unit->slug);
        $nextRoles = $member->unitRoles;
        $nextRoles[$unit->slug] = $cleanRoles;
        $savedMember = $this->users->upsert($this->withUpdatedUnitRoles($member, $nextRoles));

        $this->resolvePermissionNotifier()->notifyUserRolesChanged(
            user: $savedMember,
            previousRoles: $previousRoles,
            currentRoles: $cleanRoles,
            reason: 'unit_member_roles_updated',
            unitSlug: $unit->slug,
            unitName: $unit->resolvedDisplayName(),
        );

        return UnitOperationResult::success(
            message: $this->msg('roles_updated', 'Member roles updated.'),
            unit: $unit,
        );
    }

    public function removeMember(UserRecord $actor, string $unitSlug, int|string $memberUserId): UnitOperationResult
    {
        $unit = $this->resolveAdministeredUnit($actor, $unitSlug);
        if ($unit === null) {
            return UnitOperationResult::failed($this->msg('forbidden', 'Only unit administrators can remove members.'));
        }

        if (trim((string) $actor->identifier()) === trim((string) $memberUserId)) {
            return $this->leaveUnit($actor, $unitSlug);
        }

        $member = $this->users->find($memberUserId);
        if ($member === null || $member->isRoot() || ! $this->policy->isMember($member, $unit->slug)) {
            return UnitOperationResult::failed($this->msg('member_not_found', 'Member not found in this unit.'));
        }

        $previousRoles = $member->rolesForUnit($unit->slug);
        $nextRoles = $member->unitRoles;
        unset($nextRoles[$unit->slug]);
        $savedMember = $this->users->upsert($this->withUpdatedUnitRoles($member, $nextRoles));

        $this->resolvePermissionNotifier()->notifyUserRolesChanged(
            user: $savedMember,
            previousRoles: $previousRoles,
            currentRoles: [],
            reason: 'unit_member_removed',
            unitSlug: $unit->slug,
            unitName: $unit->resolvedDisplayName(),
        );

        return UnitOperationResult::success(
            message: $this->msg('member_removed', 'Member removed from unit.'),
            unit: $unit,
        );
    }

    /**
     * Voluntary exit from a unit. Never holds non-admin members hostage; if the sole admin leaves
     * while other members remain, automatically promotes the earliest-joined member to admin.
     */
    public function leaveUnit(UserRecord $actor, string $unitSlug): UnitOperationResult
    {
        $unit = $this->units->findBySlug(trim($unitSlug));
        if ($unit === null || ! $this->policy->isSelfManageableUnit($unit)) {
            return UnitOperationResult::failed($this->msg('cannot_leave_baseline', 'Cannot leave a system or default unit.'));
        }

        $freshActor = $this->users->find($actor->identifier()) ?? $actor;
        if (! $this->policy->isMember($freshActor, $unit->slug)) {
            return UnitOperationResult::failed($this->msg('not_a_member', 'You are not a member of this unit.'));
        }

        $orderedMembers = $this->users->membersOfUnit($unit->slug);
        $successor = $this->policy->findEarliestSuccessor($orderedMembers, $freshActor->identifier());

        if ($successor === null) {
            return $this->dissolveUnit($freshActor, $unit);
        }

        $promotedId = null;
        if ($this->policy->countAdminsExcluding($orderedMembers, $freshActor->identifier()) === 0) {
            $promotedId = $this->promoteSuccessorToAdmin($successor, $unit->slug);
        }

        $nextActorRoles = $freshActor->unitRoles;
        unset($nextActorRoles[$unit->slug]);
        $this->users->upsert($this->withUpdatedUnitRoles($freshActor, $nextActorRoles));

        return UnitOperationResult::success(
            message: $this->msg('left_unit', 'You have left the unit.'),
            unit: $unit,
            promotedAdminUserId: $promotedId,
        );
    }

    public function deleteUnit(UserRecord $actor, string $unitSlug): UnitOperationResult
    {
        $unit = $this->resolveAdministeredUnit($actor, $unitSlug);
        if ($unit === null) {
            return UnitOperationResult::failed($this->msg('forbidden', 'Only unit administrators can delete this unit.'));
        }

        foreach ($this->users->membersOfUnit($unit->slug) as $member) {
            $nextRoles = $member->user->unitRoles;
            unset($nextRoles[$unit->slug]);
            $this->users->upsert($this->withUpdatedUnitRoles($member->user, $nextRoles));
        }

        foreach ($this->roles->allForUnit($unit->id ?? $unit->slug, 'web', includeGlobal: false) as $customRole) {
            $this->roles->delete($customRole->identifier(), 'web');
        }

        $this->invitationRepo->deleteForUnit($unit->slug);
        $this->units->delete($unit->slug);

        return UnitOperationResult::success(
            message: $this->msg('unit_deleted', 'Unit deleted.'),
            dissolved: true,
        );
    }

    private function dissolveUnit(UserRecord $lastMember, UnitRecord $unit): UnitOperationResult
    {
        $nextRoles = $lastMember->unitRoles;
        unset($nextRoles[$unit->slug]);
        $this->users->upsert($this->withUpdatedUnitRoles($lastMember, $nextRoles));

        foreach ($this->roles->allForUnit($unit->id ?? $unit->slug, 'web', includeGlobal: false) as $customRole) {
            $this->roles->delete($customRole->identifier(), 'web');
        }

        $this->invitationRepo->deleteForUnit($unit->slug);
        $this->units->delete($unit->slug);

        return UnitOperationResult::success(
            message: $this->msg('unit_dissolved', 'You left the unit and it was dissolved as no members remained.'),
            dissolved: true,
        );
    }

    private function promoteSuccessorToAdmin(UnitMemberRecord $successor, string $unitSlug): int|string
    {
        $adminRole = $this->policy->adminRoleName();
        $freshSuccessor = $this->users->find($successor->user->identifier()) ?? $successor->user;
        $currentRoles = $freshSuccessor->rolesForUnit($unitSlug);

        if (! in_array($adminRole, $currentRoles, true)) {
            $currentRoles[] = $adminRole;
        }

        $nextUnitRoles = $freshSuccessor->unitRoles;
        $nextUnitRoles[$unitSlug] = array_values(array_unique($currentRoles));
        $this->users->upsert($this->withUpdatedUnitRoles($freshSuccessor, $nextUnitRoles));

        return $freshSuccessor->identifier();
    }

    private function buildSummary(UserRecord $user, UnitRecord $unit): UnitWorkspaceSummaryDTO
    {
        $selfManaged = UsimConfig::unitsPolicy()->selfManaged;
        $members = $this->users->membersOfUnit($unit->slug);
        $pendingCount = count($this->invitationRepo->listPendingForUnit($unit->slug));

        return new UnitWorkspaceSummaryDTO(
            slug: $unit->slug,
            name: $unit->resolvedDisplayName(),
            description: $unit->resolvedDescription(),
            icon: $unit->resolvedIcon($this->policy->isBaselineUnit($unit) ? 'globe' : $selfManaged->defaultIcon),
            isBaseline: $this->policy->isBaselineUnit($unit),
            isAdmin: $this->policy->isUnitAdmin($user, $unit->slug),
            userRoles: $user->rolesForUnit($unit->slug),
            activeMemberCount: count($members),
            pendingInvitationCount: $pendingCount,
            minMembers: $selfManaged->minMembers,
        );
    }

    private function resolveAdministeredUnit(UserRecord $actor, string $unitSlug): ?UnitRecord
    {
        $freshActor = $this->users->find($actor->identifier()) ?? $actor;
        $unit = $this->units->findBySlug(trim($unitSlug));

        if ($unit === null || ! $this->policy->isSelfManageableUnit($unit)) {
            return null;
        }

        return $this->policy->isUnitAdmin($freshActor, $unit->slug) ? $unit : null;
    }

    /**
     * @param  list<array{user_id: int|string, roles?: list<string>}>  $selections
     * @return list<array{user: UserRecord, roles: list<string>}>
     */
    private function normalizeInitialTargets(UserRecord $creator, array $selections): array
    {
        $creatorId = trim((string) $creator->identifier());
        $seen = [];
        $targets = [];

        foreach ($selections as $item) {
            $rawId = $item['user_id'];
            $idKey = trim((string) $rawId);
            if ($idKey === '' || $idKey === $creatorId || isset($seen[$idKey])) {
                continue;
            }

            $found = $this->users->find($rawId);
            if ($found === null || $found->isRoot()) {
                continue;
            }

            $seen[$idKey] = true;
            $rawRoles = $item['roles'] ?? [];
            $targets[] = [
                'user' => $found,
                'roles' => $rawRoles,
            ];
        }

        return $targets;
    }

    /**
     * @param  list<array{user: UserRecord, roles: list<string>}>  $targets
     */
    private function onboardInitialTargets(
        UserRecord $creator,
        UnitRecord $unit,
        array $targets,
        UnitMembershipPolicy $policyMode,
    ): void {
        foreach ($targets as $entry) {
            $roles = $this->sanitizeUnitRoles($unit, $entry['roles'], $creator);
            if ($roles === []) {
                $roles = [$this->policy->defaultMemberRoleName()];
            }

            if ($policyMode === UnitMembershipPolicy::DIRECT) {
                $target = $this->users->find($entry['user']->identifier()) ?? $entry['user'];
                $nextRoles = $target->unitRoles;
                $nextRoles[$unit->slug] = $roles;
                $this->users->upsert($this->withUpdatedUnitRoles($target, $nextRoles));
            } else {
                $this->invitationService->invite($creator, $unit->slug, $entry['user']->identifier(), $roles);
            }
        }
    }

    /**
     * @param  list<string>  $requestedRoles
     * @return list<string>
     */
    private function sanitizeUnitRoles(UnitRecord $unit, array $requestedRoles, UserRecord $actor): array
    {
        $candidates = $requestedRoles !== [] ? $requestedRoles : [$this->policy->defaultMemberRoleName()];
        $allowDelegation = UsimConfig::unitsPolicy()->selfManaged->allowAdminDelegation;
        $adminRole = $this->policy->adminRoleName();
        $valid = [];

        foreach ($candidates as $role) {
            $clean = trim($role);
            if ($this->policy->isReservedSystemRole($clean)) {
                continue;
            }
            if (($clean === $adminRole || $clean === 'admin') && ! $allowDelegation && ! $actor->isRoot()) {
                continue;
            }

            $exists = $this->roles->findByNameForUnit($clean, $unit->identifier(), 'web', fallbackToGlobal: true) !== null
                || $this->roles->findByNameForUnit($clean, $unit->slug, 'web', fallbackToGlobal: true) !== null;

            if ($exists || $clean === $this->policy->defaultMemberRoleName() || $clean === $adminRole) {
                $valid[$clean] = true;
            }
        }

        return array_keys($valid);
    }

    private function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        if ($base === '' || in_array($base, ['main', 'lobby'], true)) {
            $base = 'unit-'.strtolower(Str::random(6));
        }

        $base = substr($base, 0, 56);
        $candidate = $base;
        $suffix = 2;

        while ($this->units->findBySlug($candidate) !== null) {
            $candidate = "{$base}-{$suffix}";
            $suffix++;
        }

        return $candidate;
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

    private function sanitizeIcon(?string $icon): string
    {
        $default = UsimConfig::unitsPolicy()->selfManaged->defaultIcon;
        if ($icon === null || trim($icon) === '') {
            return $default;
        }

        $clean = trim($icon);

        return mb_strlen($clean) <= 64 ? $clean : $default;
    }

    /**
     * @param  array<string, list<string>>  $unitRoles
     */
    private function withUpdatedUnitRoles(UserRecord $user, array $unitRoles): UserRecord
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

    /**
     * @param  array<string, int|string>  $replace
     */
    private function msg(string $suffix, string $fallback, array $replace = []): string
    {
        $key = "usim::units.messages.{$suffix}";
        $translated = __($key, $replace);

        return is_string($translated) && $translated !== '' && $translated !== $key ? $translated : $fallback;
    }
}
