<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Memory;

use Idei\Usim\Contracts\Repositories\UserInvitationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UserInvitationRecord;

/**
 * In-memory adapter for UserInvitationRepositoryInterface for zero-database tests and runtimes.
 */
class InMemoryUserInvitationRepository implements UserInvitationRepositoryInterface
{
    /** @var array<string, UserInvitationRecord> */
    private array $records = [];

    private int $sequence = 1;

    public function create(UserInvitationRecord $record): UserInvitationRecord
    {
        $stored = new UserInvitationRecord(
            code: $record->code,
            roles: $record->roles,
            unitSlug: $record->unitSlug,
            expiresAt: $record->expiresAt,
            label: $record->label,
            createdBy: $record->createdBy,
            usedAt: $record->usedAt,
            usedBy: $record->usedBy,
            createdAt: $record->createdAt ?? now()->toAtomString(),
            id: $record->id ?? $this->sequence++,
        );

        $this->records[$stored->code] = $stored;

        return $stored;
    }

    public function findByCode(string $code): ?UserInvitationRecord
    {
        return $this->records[$code] ?? null;
    }

    public function codeExists(string $code): bool
    {
        return isset($this->records[$code]);
    }

    public function listActive(?string $unitSlug = null): array
    {
        $targetUnit = $unitSlug !== null && trim($unitSlug) !== '' ? trim($unitSlug) : null;
        $active = [];

        foreach ($this->records as $record) {
            if (! $record->isActive()) {
                continue;
            }
            if ($targetUnit !== null && $record->unitSlug !== $targetUnit) {
                continue;
            }
            $active[] = $record;
        }

        usort($active, static fn (UserInvitationRecord $a, UserInvitationRecord $b): int => strcmp((string) $b->createdAt, (string) $a->createdAt));

        return $active;
    }

    public function deleteUnusedByCode(string $code): bool
    {
        $existing = $this->records[$code] ?? null;
        if (! $existing instanceof UserInvitationRecord || $existing->isUsed()) {
            return false;
        }

        unset($this->records[$code]);

        return true;
    }

    public function markUsed(string $code, int|string|null $userId = null): bool
    {
        $existing = $this->records[$code] ?? null;
        if (! $existing instanceof UserInvitationRecord || $existing->isUsed()) {
            return false;
        }

        $this->records[$code] = new UserInvitationRecord(
            code: $existing->code,
            roles: $existing->roles,
            unitSlug: $existing->unitSlug,
            expiresAt: $existing->expiresAt,
            label: $existing->label,
            createdBy: $existing->createdBy,
            usedAt: now()->toAtomString(),
            usedBy: $userId,
            createdAt: $existing->createdAt,
            id: $existing->id,
        );

        return true;
    }
}
