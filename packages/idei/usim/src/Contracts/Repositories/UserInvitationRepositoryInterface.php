<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts\Repositories;

use Idei\Usim\DTOs\Persistence\UserInvitationRecord;

/**
 * ORM-agnostic repository port for persisting single-use user invitations.
 */
interface UserInvitationRepositoryInterface
{
    public function create(UserInvitationRecord $record): UserInvitationRecord;

    public function findByCode(string $code): ?UserInvitationRecord;

    public function codeExists(string $code): bool;

    /**
     * @return list<UserInvitationRecord>
     */
    public function listActive(?string $unitSlug = null): array;

    public function deleteUnusedByCode(string $code): bool;

    public function markUsed(string $code, int|string|null $userId = null): bool;
}
