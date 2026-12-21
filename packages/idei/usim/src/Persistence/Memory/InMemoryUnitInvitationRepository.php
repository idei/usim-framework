<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Memory;

use Idei\Usim\Contracts\Repositories\UnitInvitationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UnitInvitationRecord;

/**
 * In-memory adapter for UnitInvitationRepositoryInterface for zero-database tests and runtimes.
 */
class InMemoryUnitInvitationRepository implements UnitInvitationRepositoryInterface
{
    /** @var array<string, UnitInvitationRecord> */
    private array $records = [];

    private int $sequence = 1;

    public function create(UnitInvitationRecord $record): UnitInvitationRecord
    {
        $resolvedId = $record->id ?? $this->sequence++;
        $stored = new UnitInvitationRecord(
            unitSlug: trim($record->unitSlug),
            inviteeUserId: $record->inviteeUserId,
            roles: $record->roles,
            expiresAt: $record->expiresAt,
            inviterUserId: $record->inviterUserId,
            status: $record->status,
            respondedAt: $record->respondedAt,
            createdAt: $record->createdAt ?? now()->toAtomString(),
            id: $resolvedId,
        );

        $this->records[(string) $resolvedId] = $stored;

        return $stored;
    }

    public function find(int|string $id): ?UnitInvitationRecord
    {
        return $this->records[trim((string) $id)] ?? null;
    }

    public function findActivePending(string $unitSlug, int|string $inviteeUserId): ?UnitInvitationRecord
    {
        $slug = trim($unitSlug);
        $targetUser = trim((string) $inviteeUserId);

        foreach ($this->records as $record) {
            if ($record->unitSlug === $slug
                && trim((string) $record->inviteeUserId) === $targetUser
                && $record->isActive()
            ) {
                return $record;
            }
        }

        return null;
    }

    public function listPendingForUser(int|string $inviteeUserId): array
    {
        $targetUser = trim((string) $inviteeUserId);
        $pending = [];

        foreach ($this->records as $record) {
            if (trim((string) $record->inviteeUserId) === $targetUser && $record->isActive()) {
                $pending[] = $record;
            }
        }

        usort($pending, static fn (UnitInvitationRecord $a, UnitInvitationRecord $b): int => strcmp((string) $b->createdAt, (string) $a->createdAt));

        return $pending;
    }

    public function listPendingForUnit(string $unitSlug): array
    {
        $slug = trim($unitSlug);
        $pending = [];

        foreach ($this->records as $record) {
            if ($record->unitSlug === $slug && $record->isActive()) {
                $pending[] = $record;
            }
        }

        usort($pending, static fn (UnitInvitationRecord $a, UnitInvitationRecord $b): int => strcmp((string) $b->createdAt, (string) $a->createdAt));

        return $pending;
    }

    public function updateStatus(int|string $id, string $status, ?string $respondedAt = null): ?UnitInvitationRecord
    {
        $key = trim((string) $id);
        $existing = $this->records[$key] ?? null;

        if (! $existing instanceof UnitInvitationRecord) {
            return null;
        }

        $updated = new UnitInvitationRecord(
            unitSlug: $existing->unitSlug,
            inviteeUserId: $existing->inviteeUserId,
            roles: $existing->roles,
            expiresAt: $existing->expiresAt,
            inviterUserId: $existing->inviterUserId,
            status: $status,
            respondedAt: $respondedAt ?? now()->toAtomString(),
            createdAt: $existing->createdAt,
            id: $existing->id,
        );

        $this->records[$key] = $updated;

        return $updated;
    }

    public function deleteForUnit(string $unitSlug): int
    {
        $slug = trim($unitSlug);
        $deleted = 0;

        foreach ($this->records as $key => $record) {
            if ($record->unitSlug === $slug) {
                unset($this->records[$key]);
                $deleted++;
            }
        }

        return $deleted;
    }
}
