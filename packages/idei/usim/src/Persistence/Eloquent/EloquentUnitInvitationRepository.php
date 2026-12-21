<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Eloquent;

use Idei\Usim\Contracts\Repositories\UnitInvitationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UnitInvitationRecord;
use Idei\Usim\Models\UsimUnitInvitation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Eloquent adapter for UnitInvitationRepositoryInterface backed by `usim_unit_invitations`.
 */
class EloquentUnitInvitationRepository implements UnitInvitationRepositoryInterface
{
    public function create(UnitInvitationRecord $record): UnitInvitationRecord
    {
        if (! is_numeric($record->inviteeUserId)) {
            throw new \InvalidArgumentException('Eloquent unit invitation requires a numeric invitee user ID.');
        }

        $model = UsimUnitInvitation::query()->create([
            'unit_slug' => trim($record->unitSlug),
            'invitee_user_id' => (int) $record->inviteeUserId,
            'inviter_user_id' => is_numeric($record->inviterUserId) ? (int) $record->inviterUserId : null,
            'roles' => $record->roles,
            'status' => $record->status,
            'expires_at' => Carbon::parse($record->expiresAt),
            'responded_at' => $record->respondedAt !== null ? Carbon::parse($record->respondedAt) : null,
        ]);

        return $this->toRecord($model);
    }

    public function find(int|string $id): ?UnitInvitationRecord
    {
        if (! $this->hasTable() || ! is_numeric($id)) {
            return null;
        }

        /** @var UsimUnitInvitation|null $model */
        $model = UsimUnitInvitation::query()->find((int) $id);

        return $model !== null ? $this->toRecord($model) : null;
    }

    public function findActivePending(string $unitSlug, int|string $inviteeUserId): ?UnitInvitationRecord
    {
        $slug = trim($unitSlug);
        if (! $this->hasTable() || $slug === '' || ! is_numeric($inviteeUserId)) {
            return null;
        }

        /** @var UsimUnitInvitation|null $model */
        $model = UsimUnitInvitation::query()
            ->where('unit_slug', $slug)
            ->where('invitee_user_id', (int) $inviteeUserId)
            ->where('status', UnitInvitationRecord::STATUS_PENDING)
            ->where('expires_at', '>', now())
            ->orderByDesc('id')
            ->first();

        return $model !== null ? $this->toRecord($model) : null;
    }

    public function listPendingForUser(int|string $inviteeUserId): array
    {
        if (! $this->hasTable() || ! is_numeric($inviteeUserId)) {
            return [];
        }

        $query = UsimUnitInvitation::query()
            ->where('invitee_user_id', (int) $inviteeUserId)
            ->where('status', UnitInvitationRecord::STATUS_PENDING)
            ->where('expires_at', '>', now())
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $records = [];
        /** @var UsimUnitInvitation $model */
        foreach ($query->get() as $model) {
            $records[] = $this->toRecord($model);
        }

        return $records;
    }

    public function listPendingForUnit(string $unitSlug): array
    {
        $slug = trim($unitSlug);
        if (! $this->hasTable() || $slug === '') {
            return [];
        }

        $query = UsimUnitInvitation::query()
            ->where('unit_slug', $slug)
            ->where('status', UnitInvitationRecord::STATUS_PENDING)
            ->where('expires_at', '>', now())
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $records = [];
        /** @var UsimUnitInvitation $model */
        foreach ($query->get() as $model) {
            $records[] = $this->toRecord($model);
        }

        return $records;
    }

    public function updateStatus(int|string $id, string $status, ?string $respondedAt = null): ?UnitInvitationRecord
    {
        if (! $this->hasTable() || ! is_numeric($id)) {
            return null;
        }

        /** @var UsimUnitInvitation|null $model */
        $model = UsimUnitInvitation::query()->find((int) $id);
        if ($model === null) {
            return null;
        }

        $model->status = $status;
        $model->responded_at = $respondedAt !== null ? Carbon::parse($respondedAt) : now();
        $model->save();

        return $this->toRecord($model);
    }

    public function deleteForUnit(string $unitSlug): int
    {
        $slug = trim($unitSlug);
        if (! $this->hasTable() || $slug === '') {
            return 0;
        }

        /** @var int $deleted */
        $deleted = UsimUnitInvitation::query()
            ->where('unit_slug', $slug)
            ->delete();

        return $deleted;
    }

    private function hasTable(): bool
    {
        return Schema::hasTable('usim_unit_invitations');
    }

    private function toRecord(UsimUnitInvitation $model): UnitInvitationRecord
    {
        $rawRoles = $model->roles;
        /** @var list<string> $roles */
        $roles = array_values(array_filter(
            is_array($rawRoles) ? $rawRoles : [],
            static fn (mixed $role): bool => is_string($role) && trim($role) !== '',
        ));

        return new UnitInvitationRecord(
            unitSlug: (string) $model->unit_slug,
            inviteeUserId: (int) $model->invitee_user_id,
            roles: $roles,
            expiresAt: $model->expires_at->toAtomString(),
            inviterUserId: $model->inviter_user_id,
            status: (string) $model->status,
            respondedAt: $model->responded_at?->toAtomString(),
            createdAt: $model->created_at?->toAtomString(),
            id: $model->id,
        );
    }
}
