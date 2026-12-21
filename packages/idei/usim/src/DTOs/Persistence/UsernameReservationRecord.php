<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

use Illuminate\Support\Carbon;

/**
 * Immutable ORM-agnostic representation of a temporary username reservation.
 */
final readonly class UsernameReservationRecord
{
    public function __construct(
        public string $username,
        public string $ownerKey,
        public string $expiresAt,
        public int|string|null $id = null,
    ) {}

    public function isExpired(): bool
    {
        return Carbon::parse($this->expiresAt)->isPast();
    }
}
