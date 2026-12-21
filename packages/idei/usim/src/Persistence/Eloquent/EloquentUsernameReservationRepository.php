<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Eloquent;

use DateTimeInterface;
use Idei\Usim\Contracts\Repositories\UsernameReservationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UsernameReservationRecord;
use Idei\Usim\Models\UsimUsernameReservation;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Eloquent-backed atomic username reservation repository using DB UNIQUE lock on `username`.
 */
class EloquentUsernameReservationRepository implements UsernameReservationRepositoryInterface
{
    public function reserve(string $username, string $ownerKey, DateTimeInterface $expiresAt): bool
    {
        $normalized = UsernameNormalizer::normalize($username);
        $cleanOwner = trim($ownerKey);

        if ($normalized === null || $cleanOwner === '' || ! Schema::hasTable('usim_username_reservations')) {
            return false;
        }

        $now = now();
        $expires = Carbon::instance($expiresAt);

        // 1. Clean expired reservation on this username and release any other stale hold by this same owner
        UsimUsernameReservation::query()
            ->where('username', $normalized)
            ->where('expires_at', '<=', $now)
            ->delete();

        UsimUsernameReservation::query()
            ->where('owner_key', $cleanOwner)
            ->where('username', '!=', $normalized)
            ->delete();

        // 2. If already reserved by the same owner, refresh expiration
        /** @var UsimUsernameReservation|null $existing */
        $existing = UsimUsernameReservation::query()->where('username', $normalized)->first();
        if ($existing !== null) {
            if ((string) $existing->owner_key === $cleanOwner) {
                $existing->expires_at = $expires;
                $existing->save();

                return true;
            }

            return false;
        }

        // 3. Atomic DB INSERT guarded by UNIQUE(username) for true race-condition protection
        try {
            UsimUsernameReservation::query()->create([
                'username' => $normalized,
                'owner_key' => $cleanOwner,
                'expires_at' => $expires,
            ]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        } catch (QueryException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            if (in_array($sqlState, ['23000', '23505', '19'], true)) {
                return false;
            }

            throw $e;
        }
    }

    public function findActive(string $username): ?UsernameReservationRecord
    {
        $normalized = UsernameNormalizer::normalize($username);
        if ($normalized === null || ! Schema::hasTable('usim_username_reservations')) {
            return null;
        }

        /** @var UsimUsernameReservation|null $found */
        $found = UsimUsernameReservation::query()
            ->where('username', $normalized)
            ->where('expires_at', '>', now())
            ->first();

        return $found !== null ? $this->toRecord($found) : null;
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
        if ($cleanOwner === '' || ! Schema::hasTable('usim_username_reservations')) {
            return 0;
        }

        $query = UsimUsernameReservation::query()->where('owner_key', $cleanOwner);
        if ($username !== null) {
            $normalized = UsernameNormalizer::normalize($username);
            if ($normalized !== null) {
                $query->where('username', $normalized);
            }
        }

        /** @var int $deleted */
        $deleted = $query->delete();

        return $deleted;
    }

    public function consume(string $username, string $ownerKey): bool
    {
        $normalized = UsernameNormalizer::normalize($username);
        $cleanOwner = trim($ownerKey);

        if ($normalized === null || $cleanOwner === '' || ! Schema::hasTable('usim_username_reservations')) {
            return false;
        }

        /** @var int $deleted */
        $deleted = UsimUsernameReservation::query()
            ->where('username', $normalized)
            ->where('owner_key', $cleanOwner)
            ->where('expires_at', '>', now())
            ->delete();

        return $deleted > 0;
    }

    public function purgeExpired(): int
    {
        if (! Schema::hasTable('usim_username_reservations')) {
            return 0;
        }

        /** @var int $deleted */
        $deleted = UsimUsernameReservation::query()
            ->where('expires_at', '<=', now())
            ->delete();

        return $deleted;
    }

    private function toRecord(UsimUsernameReservation $model): UsernameReservationRecord
    {
        $key = $model->getKey();
        $id = is_int($key) || is_string($key) ? $key : null;

        return new UsernameReservationRecord(
            username: (string) $model->username,
            ownerKey: (string) $model->owner_key,
            expiresAt: $model->expires_at->toIso8601String(),
            id: $id,
        );
    }
}
