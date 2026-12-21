<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Units;

use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitInvitationRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UnitInvitationRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\DTOs\Units\UnitInvitationViewDTO;
use Idei\Usim\DTOs\Units\UnitOperationResult;
use Idei\Usim\Support\UsimConfig;

/**
 * Domain service for sending, listing, accepting, rejecting, and revoking directed unit invitations.
 */
class UnitInvitationService
{
    private readonly UnitInvitationRepositoryInterface $invitations;

    private readonly UnitRepositoryInterface $units;

    private readonly UserRepositoryInterface $users;

    private readonly RoleRepositoryInterface $roles;

    private readonly UnitGovernancePolicy $policy;

    public function __construct(
        ?UnitInvitationRepositoryInterface $invitations = null,
        ?UnitRepositoryInterface $units = null,
        ?UserRepositoryInterface $users = null,
        ?RoleRepositoryInterface $roles = null,
        ?UnitGovernancePolicy $policy = null,
    ) {
        $this->invitations = $invitations ?? app(UnitInvitationRepositoryInterface::class);
        $this->units = $units ?? app(UnitRepositoryInterface::class);
        $this->users = $users ?? app(UserRepositoryInterface::class);
        $this->roles = $roles ?? app(RoleRepositoryInterface::class);
        $this->policy = $policy ?? new UnitGovernancePolicy;
    }

    /**
     * @param  list<string>  $roles
     */
    public function invite(
        UserRecord $actor,
        string $unitSlug,
        int|string $inviteeUserId,
        array $roles = [],
    ): UnitOperationResult {
        $unit = $this->units->findBySlug(trim($unitSlug));
        if ($unit === null || ! $this->policy->isSelfManageableUnit($unit)) {
            return UnitOperationResult::failed($this->msg('unit_not_found', 'Unit not found.'));
        }

        if (! $this->policy->isUnitAdmin($actor, $unit->slug)) {
            return UnitOperationResult::failed($this->msg('forbidden', 'Only unit administrators can invite members.'));
        }

        $invitee = $this->users->find($inviteeUserId);
        if ($invitee === null || $invitee->isRoot()) {
            return UnitOperationResult::failed($this->msg('user_not_found', 'Target user not found.'));
        }

        if ($this->policy->isMember($invitee, $unit->slug)) {
            return UnitOperationResult::failed($this->msg('already_member', 'This user is already a member of the unit.'));
        }

        if ($this->invitations->findActivePending($unit->slug, $invitee->identifier()) !== null) {
            return UnitOperationResult::failed($this->msg('already_invited', 'A pending invitation already exists for this user.'));
        }

        $validatedRoles = $this->sanitizeRequestedRoles($unit, $roles, $actor);
        if ($validatedRoles === []) {
            return UnitOperationResult::failed($this->msg('invalid_roles', 'At least one valid role is required.'), [
                'roles' => [$this->msg('invalid_roles', 'At least one valid role is required.')],
            ]);
        }

        $ttlHours = UsimConfig::unitsPolicy()->selfManaged->invitationExpiresHours;
        $record = $this->invitations->create(new UnitInvitationRecord(
            unitSlug: $unit->slug,
            inviteeUserId: $invitee->identifier(),
            roles: $validatedRoles,
            expiresAt: now()->addHours($ttlHours)->toAtomString(),
            inviterUserId: $actor->identifier(),
        ));

        return UnitOperationResult::success(
            message: $this->msg('invitation_sent', 'Invitation sent successfully.'),
            unit: $unit,
            invitation: $record,
        );
    }

    public function accept(UserRecord $actor, int|string $invitationId): UnitOperationResult
    {
        $invitation = $this->invitations->find($invitationId);
        if ($invitation === null || ! $invitation->isActive()) {
            return UnitOperationResult::failed($this->msg('invitation_expired', 'This invitation is no longer active.'));
        }

        if (trim((string) $invitation->inviteeUserId) !== trim((string) $actor->identifier())) {
            return UnitOperationResult::failed($this->msg('forbidden_invitation', 'This invitation belongs to another user.'));
        }

        $unit = $this->units->findBySlug($invitation->unitSlug);
        if ($unit === null) {
            $this->invitations->updateStatus($invitationId, UnitInvitationRecord::STATUS_REVOKED);

            return UnitOperationResult::failed($this->msg('unit_not_found', 'The unit no longer exists.'));
        }

        $freshUser = $this->users->find($actor->identifier()) ?? $actor;
        $effectiveRoles = $this->sanitizeRequestedRoles($unit, $invitation->roles, null);
        if ($effectiveRoles === []) {
            $effectiveRoles = [$this->policy->defaultMemberRoleName()];
        }

        $nextUnitRoles = $freshUser->unitRoles;
        $nextUnitRoles[$unit->slug] = $effectiveRoles;

        $this->users->upsert($this->withUpdatedUnitRoles($freshUser, $nextUnitRoles));
        $updatedInvitation = $this->invitations->updateStatus($invitationId, UnitInvitationRecord::STATUS_ACCEPTED);

        return UnitOperationResult::success(
            message: $this->msg('invitation_accepted', 'You have joined the unit.'),
            unit: $unit,
            invitation: $updatedInvitation,
        );
    }

    public function reject(UserRecord $actor, int|string $invitationId): UnitOperationResult
    {
        $invitation = $this->invitations->find($invitationId);
        if ($invitation === null || ! $invitation->isActive()) {
            return UnitOperationResult::failed($this->msg('invitation_expired', 'This invitation is no longer active.'));
        }

        if (trim((string) $invitation->inviteeUserId) !== trim((string) $actor->identifier())) {
            return UnitOperationResult::failed($this->msg('forbidden_invitation', 'This invitation belongs to another user.'));
        }

        $updated = $this->invitations->updateStatus($invitationId, UnitInvitationRecord::STATUS_REJECTED);

        return UnitOperationResult::success(
            message: $this->msg('invitation_rejected', 'Invitation declined.'),
            invitation: $updated,
        );
    }

    public function revoke(UserRecord $actor, int|string $invitationId): UnitOperationResult
    {
        $invitation = $this->invitations->find($invitationId);
        if ($invitation === null || ! $invitation->isPending()) {
            return UnitOperationResult::failed($this->msg('invitation_not_found', 'Invitation not found.'));
        }

        if (! $this->policy->isUnitAdmin($actor, $invitation->unitSlug)) {
            return UnitOperationResult::failed($this->msg('forbidden', 'Only unit administrators can revoke invitations.'));
        }

        $updated = $this->invitations->updateStatus($invitationId, UnitInvitationRecord::STATUS_REVOKED);

        return UnitOperationResult::success(
            message: $this->msg('invitation_revoked', 'Invitation revoked.'),
            invitation: $updated,
        );
    }

    /**
     * @return list<UnitInvitationViewDTO>
     */
    public function listIncomingForUser(int|string $userId): array
    {
        $records = $this->invitations->listPendingForUser($userId);

        return $this->hydrateInvitationViews($records);
    }

    /**
     * @return list<UnitInvitationViewDTO>
     */
    public function listOutgoingForUnit(UserRecord $actor, string $unitSlug): array
    {
        if (! $this->policy->isUnitAdmin($actor, $unitSlug)) {
            return [];
        }

        return $this->hydrateInvitationViews($this->invitations->listPendingForUnit($unitSlug));
    }

    public function countIncomingForUser(int|string $userId): int
    {
        return count($this->invitations->listPendingForUser($userId));
    }

    /**
     * @param  list<UnitInvitationRecord>  $records
     * @return list<UnitInvitationViewDTO>
     */
    private function hydrateInvitationViews(array $records): array
    {
        if ($records === []) {
            return [];
        }

        $views = [];
        $defaultIcon = UsimConfig::unitsPolicy()->selfManaged->defaultIcon;

        foreach ($records as $record) {
            if ($record->id === null) {
                continue;
            }

            $unit = $this->units->findBySlug($record->unitSlug);
            if ($unit === null) {
                continue;
            }

            $invitee = $this->users->find($record->inviteeUserId);
            $inviter = $record->inviterUserId !== null ? $this->users->find($record->inviterUserId) : null;

            $views[] = new UnitInvitationViewDTO(
                id: $record->id,
                unitSlug: $unit->slug,
                unitName: $unit->resolvedDisplayName(),
                unitIcon: $unit->resolvedIcon($defaultIcon),
                inviteeId: $record->inviteeUserId,
                inviteeName: $invitee !== null ? $invitee->name : (string) $record->inviteeUserId,
                inviteeUsername: $invitee?->username,
                inviterId: $record->inviterUserId,
                inviterName: $inviter !== null ? $inviter->name : 'System',
                inviterUsername: $inviter?->username,
                roles: $record->roles,
                expiresAtFormatted: $record->formattedExpiresAt(),
            );
        }

        return $views;
    }

    /**
     * @param  list<string>  $requestedRoles
     * @return list<string>
     */
    private function sanitizeRequestedRoles(UnitRecord $unit, array $requestedRoles, ?UserRecord $actor): array
    {
        $candidates = $requestedRoles !== [] ? $requestedRoles : [$this->policy->defaultMemberRoleName()];
        $allowDelegation = UsimConfig::unitsPolicy()->selfManaged->allowAdminDelegation;
        $adminRole = $this->policy->adminRoleName();
        $valid = [];

        foreach ($candidates as $roleName) {
            $clean = trim($roleName);
            if ($this->policy->isReservedSystemRole($clean)) {
                continue;
            }
            if (($clean === $adminRole || $clean === 'admin') && ! $allowDelegation && ($actor === null || ! $actor->isRoot())) {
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

    /**
     * @param  array<string, list<string>>  $unitRoles
     */
    private function withUpdatedUnitRoles(UserRecord $user, array $unitRoles): UserRecord
    {
        $global = [];
        foreach ($unitRoles as $roleList) {
            foreach ($roleList as $role) {
                $global[$role] = true;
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

    private function msg(string $suffix, string $fallback): string
    {
        $key = "usim::units.messages.{$suffix}";
        $translated = __($key);

        return is_string($translated) && $translated !== '' && $translated !== $key ? $translated : $fallback;
    }
}
