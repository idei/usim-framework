<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts;

use Idei\Usim\DTOs\Persistence\UserInvitationRecord;

/**
 * Contract for generating, validating, listing, revoking, and consuming user invitation codes.
 */
interface UserInvitationServiceInterface
{
    /**
     * @param  list<string>  $roles
     */
    public function create(
        array $roles,
        ?string $unitSlug = null,
        ?string $label = null,
        int|string|null $createdBy = null,
        ?int $expiresHours = null,
    ): UserInvitationRecord;

    public function normalizeCode(string $code): string;

    public function findActiveByCode(string $code): ?UserInvitationRecord;

    /**
     * @return list<UserInvitationRecord>
     */
    public function listActive(?string $unitSlug = null): array;

    public function revokeByCode(string $code): bool;

    public function markUsed(UserInvitationRecord $invitation, int|string|null $userId = null): void;

    public function defaultExpiresHours(): int;
}
