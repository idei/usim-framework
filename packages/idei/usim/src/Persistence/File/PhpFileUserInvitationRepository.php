<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\File;

use Idei\Usim\Contracts\Repositories\UserInvitationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UserInvitationRecord;
use Idei\Usim\Persistence\Support\AccessControlCollectionEvaluator;
use Illuminate\Support\Facades\File;

/**
 * Filesystem adapter for UserInvitationRepositoryInterface storing records in `usim_user_invitations.json`.
 */
class PhpFileUserInvitationRepository implements UserInvitationRepositoryInterface
{
    private const MANIFEST_FILENAME = 'usim_user_invitations.json';

    private readonly string $storagePath;

    public function __construct(?string $storagePath = null)
    {
        $this->storagePath = AccessControlCollectionEvaluator::resolveStorageDirectory($storagePath);
    }

    public function create(UserInvitationRecord $record): UserInvitationRecord
    {
        $all = $this->readAll();
        $nextId = count($all) + 1;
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
            id: $record->id ?? $nextId,
        );

        $all[$stored->code] = $stored;
        $this->writeAll($all);

        return $stored;
    }

    public function findByCode(string $code): ?UserInvitationRecord
    {
        return $this->readAll()[$code] ?? null;
    }

    public function codeExists(string $code): bool
    {
        return isset($this->readAll()[$code]);
    }

    public function listActive(?string $unitSlug = null): array
    {
        $targetUnit = $unitSlug !== null && trim($unitSlug) !== '' ? trim($unitSlug) : null;
        $active = [];

        foreach ($this->readAll() as $record) {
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
        $all = $this->readAll();
        $existing = $all[$code] ?? null;
        if (! $existing instanceof UserInvitationRecord || $existing->isUsed()) {
            return false;
        }

        unset($all[$code]);
        $this->writeAll($all);

        return true;
    }

    public function markUsed(string $code, int|string|null $userId = null): bool
    {
        $all = $this->readAll();
        $existing = $all[$code] ?? null;
        if (! $existing instanceof UserInvitationRecord || $existing->isUsed()) {
            return false;
        }

        $all[$code] = new UserInvitationRecord(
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

        $this->writeAll($all);

        return true;
    }

    /**
     * @return array<string, UserInvitationRecord>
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
            if ($record !== null) {
                $records[$record->code] = $record;
            }
        }

        return $records;
    }

    /**
     * @param  array<string, UserInvitationRecord>  $records
     */
    private function writeAll(array $records): void
    {
        if (! File::isDirectory($this->storagePath)) {
            File::makeDirectory($this->storagePath, 0755, true);
        }

        $payload = array_values(array_map(
            static fn (UserInvitationRecord $record): array => $record->toArray(),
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
    private function hydrateRecord(array $item): ?UserInvitationRecord
    {
        $code = isset($item['code']) && is_string($item['code']) ? $item['code'] : '';
        $expiresAt = isset($item['expires_at']) && is_string($item['expires_at']) ? $item['expires_at'] : '';
        if ($code === '' || $expiresAt === '') {
            return null;
        }

        /** @var list<string> $roles */
        $roles = array_values(array_filter(
            is_array($item['roles'] ?? null) ? $item['roles'] : [],
            static fn (mixed $role): bool => is_string($role) && $role !== '',
        ));

        $unitSlug = isset($item['unit_slug']) && is_string($item['unit_slug']) && $item['unit_slug'] !== ''
            ? $item['unit_slug']
            : 'main';

        return new UserInvitationRecord(
            code: $code,
            roles: $roles,
            unitSlug: $unitSlug,
            expiresAt: $expiresAt,
            label: isset($item['label']) && is_string($item['label']) && $item['label'] !== '' ? $item['label'] : null,
            createdBy: isset($item['created_by']) && (is_int($item['created_by']) || is_string($item['created_by'])) ? $item['created_by'] : null,
            usedAt: isset($item['used_at']) && is_string($item['used_at']) && $item['used_at'] !== '' ? $item['used_at'] : null,
            usedBy: isset($item['used_by']) && (is_int($item['used_by']) || is_string($item['used_by'])) ? $item['used_by'] : null,
            createdAt: isset($item['created_at']) && is_string($item['created_at']) && $item['created_at'] !== '' ? $item['created_at'] : null,
            id: isset($item['id']) && (is_int($item['id']) || is_string($item['id'])) ? $item['id'] : null,
        );
    }
}
