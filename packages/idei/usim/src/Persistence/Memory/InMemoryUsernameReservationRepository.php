<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Memory;

use DateTimeInterface;
use Idei\Usim\Contracts\Repositories\UsernameReservationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UsernameReservationRecord;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Illuminate\Support\Carbon;

/**
 * Octane-safe ephemeral in-memory username reservation repository.
 */
class InMemoryUsernameReservationRepository implements UsernameReservationRepositoryInterface
{
    /** @var array<string, UsernameReservationRecord> */
    private array $reservations = [];

    public function reserve(string $username, string $ownerKey, DateTimeInterface $expiresAt): bool
    {
        $normalized = UsernameNormalizer::normalize($username);
        $cleanOwner = trim($ownerKey);
        if ($normalized === null || $cleanOwner === '') {
            return false;
        }

        $this->purgeExpired();

        foreach ($this->reservations as $key => $entry) {
            if ($entry->ownerKey === $cleanOwner && $key !== $normalized) {
                unset($this->reservations[$key]);
            }
        }

        $existing = $this->reservations[$normalized] ?? null;
        if ($existing !== null && $existing->ownerKey !== $cleanOwner) {
            return false;
        }

        $this->reservations[$normalized] = new UsernameReservationRecord(
            username: $normalized,
            ownerKey: $cleanOwner,
            expiresAt: Carbon::instance($expiresAt)->toIso8601String(),
            id: $normalized,
        );

        return true;
    }

    public function findActive(string $username): ?UsernameReservationRecord
    {
        $normalized = UsernameNormalizer::normalize($username);
        if ($normalized === null) {
            return null;
        }

        $found = $this->reservations[$normalized] ?? null;
        if ($found === null || $found->isExpired()) {
            unset($this->reservations[$normalized]);

            return null;
        }

        return $found;
    }

    public function isReservedByOwner(string $username, string $ownerKey): bool
    {
        $active = $this->findActive($username);

        return $active !== null && $active->ownerKey === trim($ownerKey);
    }

    public function isReservedByOther(string $username, string $ownerKey): bool
    {
        $active = $this->findActive($username);

        return $active !== null && $active->ownerKey !== trim($ownerKey);
    }

    public function releaseForOwner(string $ownerKey, ?string $username = null): int
    {
        $cleanOwner = trim($ownerKey);
        if ($cleanOwner === '') {
            return 0;
        }

        $normalizedTarget = $username !== null ? UsernameNormalizer::normalize($username) : null;
        $deleted = 0;

        foreach ($this->reservations as $key => $entry) {
            if ($entry->ownerKey !== $cleanOwner) {
                continue;
            }
            if ($normalizedTarget !== null && $key !== $normalizedTarget) {
                continue;
            }
            unset($this->reservations[$key]);
            $deleted++;
        }

        return $deleted;
    }

    public function consume(string $username, string $ownerKey): bool
    {
        $normalized = UsernameNormalizer::normalize($username);
        $cleanOwner = trim($ownerKey);
        if ($normalized === null || $cleanOwner === '') {
            return false;
        }

        $active = $this->findActive($normalized);
        if ($active === null || $active->ownerKey !== $cleanOwner) {
            return false;
        }

        unset($this->reservations[$normalized]);

        return true;
    }

    public function purgeExpired(): int
    {
        $removed = 0;
        foreach ($this->reservations as $key => $entry) {
            if ($entry->isExpired()) {
                unset($this->reservations[$key]);
                $removed++;
            }
        }

        return $removed;
    }
}
