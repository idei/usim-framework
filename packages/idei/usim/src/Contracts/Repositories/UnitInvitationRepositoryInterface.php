<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts\Repositories;

use Idei\Usim\DTOs\Persistence\UnitInvitationRecord;

/**
 * ORM-agnostic repository port for directed unit membership invitations.
 */
interface UnitInvitationRepositoryInterface
{
    public function create(UnitInvitationRecord $record): UnitInvitationRecord;

    public function find(int|string $id): ?UnitInvitationRecord;

    public function findActivePending(string $unitSlug, int|string $inviteeUserId): ?UnitInvitationRecord;

    /**
     * @return list<UnitInvitationRecord>
     */
    public function listPendingForUser(int|string $inviteeUserId): array;

    /**
     * @return list<UnitInvitationRecord>
     */
    public function listPendingForUnit(string $unitSlug): array;

    public function updateStatus(int|string $id, string $status, ?string $respondedAt = null): ?UnitInvitationRecord;

    public function deleteForUnit(string $unitSlug): int;
}
