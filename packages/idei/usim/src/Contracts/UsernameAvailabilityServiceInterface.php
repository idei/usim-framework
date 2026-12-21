<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts;

/**
 * Validates username format, verifies uniqueness against persisted users,
 * and acquires/releases atomic temporary reservations to prevent registration race conditions.
 */
interface UsernameAvailabilityServiceInterface
{
    /**
     * Validate format, check users repository, and atomically reserve `$rawUsername` for `$ownerKey`.
     *
     * @return array{
     *     ok: bool,
     *     username?: string,
     *     expires_at?: string,
     *     error?: string
     * }
     */
    public function checkAndReserve(
        string $rawUsername,
        string $ownerKey,
        int|string|null $ignoreUserId = null,
        bool $allowReserved = false,
    ): array;

    public function isReservedByOwner(string $rawUsername, string $ownerKey): bool;

    public function release(string $ownerKey, ?string $rawUsername = null): void;

    public function consume(string $rawUsername, string $ownerKey): bool;
}
