<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\File;

use Idei\Usim\Contracts\Repositories\UnitInvitationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UnitInvitationRecord;
use Idei\Usim\Persistence\Support\AccessControlCollectionEvaluator;
use Illuminate\Support\Facades\File;

/**
 * Filesystem adapter for UnitInvitationRepositoryInterface storing records in `usim_unit_invitations.json`.
 */
class PhpFileUnitInvitationRepository implements UnitInvitationRepositoryInterface
{
    private const MANIFEST_FILENAME = 'usim_unit_invitations.json';

    private readonly string $storagePath;

    public function __construct(?string $storagePath = null)
    {
        $this->storagePath = AccessControlCollectionEvaluator::resolveStorageDirectory($storagePath);
    }

    public function create(UnitInvitationRecord $record): UnitInvitationRecord
    {
        $all = $this->readAll();
        $nextId = $this->nextId($all);
        $resolvedId = $record->id ?? $nextId;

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

        $all[(string) $resolvedId] = $stored;
        $this->writeAll($all);

        return $stored;
    }

    public function find(int|string $id): ?UnitInvitationRecord
    {
        return $this->readAll()[trim((string) $id)] ?? null;
    }

    public function findActivePending(string $unitSlug, int|string $inviteeUserId): ?UnitInvitationRecord
    {
        $slug = trim($unitSlug);
        $targetUser = trim((string) $inviteeUserId);

        foreach ($this->readAll() as $record) {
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

        foreach ($this->readAll() as $record) {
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

        foreach ($this->readAll() as $record) {
            if ($record->unitSlug === $slug && $record->isActive()) {
                $pending[] = $record;
            }
        }

        usort($pending, static fn (UnitInvitationRecord $a, UnitInvitationRecord $b): int => strcmp((string) $b->createdAt, (string) $a->createdAt));

        return $pending;
    }

    public function updateStatus(int|string $id, string $status, ?string $respondedAt = null): ?UnitInvitationRecord
    {
        $all = $this->readAll();
        $key = trim((string) $id);
        $existing = $all[$key] ?? null;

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

        $all[$key] = $updated;
        $this->writeAll($all);

        return $updated;
    }

    public function deleteForUnit(string $unitSlug): int
    {
        $slug = trim($unitSlug);
        $all = $this->readAll();
        $deleted = 0;

        foreach ($all as $key => $record) {
            if ($record->unitSlug === $slug) {
                unset($all[$key]);
                $deleted++;
            }
        }

        if ($deleted > 0) {
            $this->writeAll($all);
        }

        return $deleted;
    }

    /**
     * @param  array<string, UnitInvitationRecord>  $all
     */
    private function nextId(array $all): int
    {
        $max = 0;
        foreach ($all as $record) {
            if (is_numeric($record->id)) {
                $max = max($max, (int) $record->id);
            }
        }

        return $max + 1;
    }

    /**
     * @return array<string, UnitInvitationRecord>
     */
    private function readAll(): array
    {
        $filePath = $this->filePath();
        if (! File::exists($filePath)) {
            return [];
        }

        $decoded = json_decode((string) File::get($filePath), true);
        if (! is_array($decoded)) {
            return [];
        }

        $records = [];
        foreach ($decoded as $item) {
            if (! is_array($item)) {
                continue;
            }
            $record = $this->hydrateRecord($item);
            if ($record !== null && $record->id !== null) {
                $records[(string) $record->id] = $record;
            }
        }

        return $records;
    }

    /**
     * @param  array<string, UnitInvitationRecord>  $records
     */
    private function writeAll(array $records): void
    {
        if (! File::isDirectory($this->storagePath)) {
            File::makeDirectory($this->storagePath, 0755, true);
        }

        $payload = array_values(array_map(
            static fn (UnitInvitationRecord $record): array => $record->toArray(),
            $records,
        ));

        File::put($this->filePath(), json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function filePath(): string
    {
        return rtrim($this->storagePath, '/\\').DIRECTORY_SEPARATOR.self::MANIFEST_FILENAME;
    }

    /**
     * @param  array<mixed, mixed>  $item
     */
    private function hydrateRecord(array $item): ?UnitInvitationRecord
    {
        $unitSlug = isset($item['unit_slug']) && is_string($item['unit_slug']) ? trim($item['unit_slug']) : '';
        $expiresAt = isset($item['expires_at']) && is_string($item['expires_at']) ? $item['expires_at'] : '';
        $inviteeId = $item['invitee_user_id'] ?? null;

        if ($unitSlug === '' || $expiresAt === '' || (! is_int($inviteeId) && ! is_string($inviteeId))) {
            return null;
        }

        /** @var list<string> $roles */
        $roles = array_values(array_filter(
            is_array($item['roles'] ?? null) ? $item['roles'] : [],
            static fn (mixed $role): bool => is_string($role) && trim($role) !== '',
        ));

        return new UnitInvitationRecord(
            unitSlug: $unitSlug,
            inviteeUserId: $inviteeId,
            roles: $roles,
            expiresAt: $expiresAt,
            inviterUserId: isset($item['inviter_user_id']) && (is_int($item['inviter_user_id']) || is_string($item['inviter_user_id']))
                ? $item['inviter_user_id']
                : null,
            status: isset($item['status']) && is_string($item['status']) && $item['status'] !== ''
                ? $item['status']
                : UnitInvitationRecord::STATUS_PENDING,
            respondedAt: isset($item['responded_at']) && is_string($item['responded_at']) && $item['responded_at'] !== ''
                ? $item['responded_at']
                : null,
            createdAt: isset($item['created_at']) && is_string($item['created_at']) && $item['created_at'] !== ''
                ? $item['created_at']
                : null,
            id: isset($item['id']) && (is_int($item['id']) || is_string($item['id'])) ? $item['id'] : null,
        );
    }
}
