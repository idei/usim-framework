<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts\Repositories;

use DateTimeInterface;
use Idei\Usim\DTOs\Persistence\UsernameReservationRecord;

/**
 * Hexagonal persistence port for atomic temporary username reservations preventing race conditions.
 */
interface UsernameReservationRepositoryInterface
{
    /**
     * Atomically reserve `$username` for `$ownerKey` until `$expiresAt`.
     * Returns `true` if reserved (or already held by the same owner and refreshed),
     * or `false` if actively reserved by another concurrent owner.
     */
    public function reserve(string $username, string $ownerKey, DateTimeInterface $expiresAt): bool;

    public function findActive(string $username): ?UsernameReservationRecord;

    public function isReservedByOwner(string $username, string $ownerKey): bool;

    public function isReservedByOther(string $username, string $ownerKey): bool;

    public function releaseForOwner(string $ownerKey, ?string $username = null): int;

    public function consume(string $username, string $ownerKey): bool;

    public function purgeExpired(): int;
}
