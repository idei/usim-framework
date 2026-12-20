<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Eloquent;

use Idei\Usim\Contracts\Repositories\UserInvitationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UserInvitationRecord;
use Idei\Usim\Models\UsimUserInvitation;

/**
 * Eloquent adapter for UserInvitationRepositoryInterface backed by `usim_user_invitations`.
 */
class EloquentUserInvitationRepository implements UserInvitationRepositoryInterface
{
    public function create(UserInvitationRecord $record): UserInvitationRecord
    {
        $model = UsimUserInvitation::query()->create([
            'code' => $record->code,
            'label' => $record->label,
            'roles' => $record->roles,
            'unit_slug' => $record->unitSlug,
            'created_by' => is_numeric($record->createdBy) ? (int) $record->createdBy : null,
            'expires_at' => $record->expiresAt,
            'used_at' => $record->usedAt,
            'used_by' => is_numeric($record->usedBy) ? (int) $record->usedBy : null,
        ]);

        return $this->toRecord($model);
    }

    public function findByCode(string $code): ?UserInvitationRecord
    {
        $model = UsimUserInvitation::query()
            ->where('code', $code)
            ->first();

        return $model instanceof UsimUserInvitation ? $this->toRecord($model) : null;
    }

    public function codeExists(string $code): bool
    {
        return UsimUserInvitation::query()
            ->where('code', $code)
            ->exists();
    }

    public function listActive(?string $unitSlug = null): array
    {
        $query = UsimUserInvitation::query()
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->orderByDesc('created_at');

        if ($unitSlug !== null && trim($unitSlug) !== '') {
            $query->where('unit_slug', trim($unitSlug));
        }

        $records = [];
        /** @var UsimUserInvitation $model */
        foreach ($query->get() as $model) {
            $records[] = $this->toRecord($model);
        }

        return $records;
    }

    public function deleteUnusedByCode(string $code): bool
    {
        return UsimUserInvitation::query()
            ->where('code', $code)
            ->whereNull('used_at')
            ->delete() > 0;
    }

    public function markUsed(string $code, int|string|null $userId = null): bool
    {
        return UsimUserInvitation::query()
            ->where('code', $code)
            ->whereNull('used_at')
            ->update([
                'used_at' => now(),
                'used_by' => is_numeric($userId) ? (int) $userId : null,
            ]) > 0;
    }

    private function toRecord(UsimUserInvitation $model): UserInvitationRecord
    {
        $rawRoles = $model->roles;
        /** @var list<string> $roles */
        $roles = array_values(array_filter(
            is_array($rawRoles) ? $rawRoles : [],
            static fn (mixed $role): bool => is_string($role) && $role !== '',
        ));

        return new UserInvitationRecord(
            code: (string) $model->code,
            roles: $roles,
            unitSlug: (string) $model->unit_slug,
            expiresAt: $model->expires_at->toAtomString(),
            label: is_string($model->label) && $model->label !== '' ? $model->label : null,
            createdBy: $model->created_by,
            usedAt: $model->used_at?->toAtomString(),
            usedBy: $model->used_by,
            createdAt: $model->created_at?->toAtomString(),
            id: $model->id,
        );
    }
}
