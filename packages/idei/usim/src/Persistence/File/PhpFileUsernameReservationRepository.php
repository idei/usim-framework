<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\File;

use DateTimeInterface;
use Idei\Usim\Contracts\Repositories\UsernameReservationRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UsernameReservationRecord;
use Idei\Usim\Persistence\Support\AccessControlCollectionEvaluator;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

/**
 * File-backed atomic username reservation repository using `flock(LOCK_EX)` over `usim_username_reservations.json`.
 */
class PhpFileUsernameReservationRepository implements UsernameReservationRepositoryInterface
{
    private readonly string $storagePath;

    public function __construct(?string $storagePath = null)
    {
        $this->storagePath = AccessControlCollectionEvaluator::resolveStorageDirectory($storagePath);
    }

    public function reserve(string $username, string $ownerKey, DateTimeInterface $expiresAt): bool
    {
        $normalized = UsernameNormalizer::normalize($username);
        $cleanOwner = trim($ownerKey);
        if ($normalized === null || $cleanOwner === '') {
            return false;
        }

        $expiresIso = Carbon::instance($expiresAt)->toIso8601String();

        return $this->withExclusiveLock(static function (array &$map) use ($normalized, $cleanOwner, $expiresIso): bool {
            self::pruneMap($map);

            foreach ($map as $key => $entry) {
                if ($entry->ownerKey === $cleanOwner && $key !== $normalized) {
                    unset($map[$key]);
                }
            }

            $existing = $map[$normalized] ?? null;
            if ($existing !== null && $existing->ownerKey !== $cleanOwner) {
                return false;
            }

            $map[$normalized] = new UsernameReservationRecord(
                username: $normalized,
                ownerKey: $cleanOwner,
                expiresAt: $expiresIso,
                id: $normalized,
            );

            return true;
        });
    }

    public function findActive(string $username): ?UsernameReservationRecord
    {
        $normalized = UsernameNormalizer::normalize($username);
        if ($normalized === null) {
            return null;
        }

        $map = $this->readMap();
        $found = $map[$normalized] ?? null;

        return $found !== null && ! $found->isExpired() ? $found : null;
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

        return $this->withExclusiveLock(static function (array &$map) use ($cleanOwner, $normalizedTarget): int {
            $deleted = 0;
            foreach ($map as $key => $entry) {
                if ($entry->ownerKey !== $cleanOwner) {
                    continue;
                }
                if ($normalizedTarget !== null && $key !== $normalizedTarget) {
                    continue;
                }
                unset($map[$key]);
                $deleted++;
            }

            return $deleted;
        });
    }

    public function consume(string $username, string $ownerKey): bool
    {
        $normalized = UsernameNormalizer::normalize($username);
        $cleanOwner = trim($ownerKey);
        if ($normalized === null || $cleanOwner === '') {
            return false;
        }

        return $this->withExclusiveLock(static function (array &$map) use ($normalized, $cleanOwner): bool {
            self::pruneMap($map);
            $existing = $map[$normalized] ?? null;
            if ($existing === null || $existing->ownerKey !== $cleanOwner) {
                return false;
            }

            unset($map[$normalized]);

            return true;
        });
    }

    public function purgeExpired(): int
    {
        return $this->withExclusiveLock(static function (array &$map): int {
            return self::pruneMap($map);
        });
    }

    /**
     * @template TReturn
     *
     * @param  callable(array<string, UsernameReservationRecord>&): TReturn  $callback
     * @return TReturn
     */
    private function withExclusiveLock(callable $callback): mixed
    {
        File::ensureDirectoryExists($this->storagePath);
        $file = $this->filePath();
        $handle = fopen($file, 'c+');
        if ($handle === false) {
            $map = [];

            return $callback($map);
        }

        try {
            flock($handle, LOCK_EX);
            rewind($handle);
            $raw = stream_get_contents($handle);
            $map = $this->decodeMap(is_string($raw) ? $raw : '');

            $result = $callback($map);

            $encoded = json_encode($this->encodeMap($map), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            ftruncate($handle, 0);
            rewind($handle);
            if (is_string($encoded)) {
                fwrite($handle, $encoded);
            }
            fflush($handle);

            return $result;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @return array<string, UsernameReservationRecord>
     */
    private function readMap(): array
    {
        $file = $this->filePath();
        if (! File::exists($file)) {
            return [];
        }

        return $this->decodeMap((string) File::get($file));
    }

    /**
     * @return array<string, UsernameReservationRecord>
     */
    private function decodeMap(string $raw): array
    {
        if (trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return [];
        }

        $map = [];
        foreach ($decoded as $item) {
            if (! is_array($item)) {
                continue;
            }
            $username = is_string($item['username'] ?? null) ? UsernameNormalizer::normalize($item['username']) : null;
            $ownerKey = is_string($item['owner_key'] ?? null) ? trim($item['owner_key']) : '';
            $expiresAt = is_string($item['expires_at'] ?? null) ? trim($item['expires_at']) : '';
            if ($username === null || $ownerKey === '' || $expiresAt === '') {
                continue;
            }

            $map[$username] = new UsernameReservationRecord(
                username: $username,
                ownerKey: $ownerKey,
                expiresAt: $expiresAt,
                id: $username,
            );
        }

        return $map;
    }

    /**
     * @param  array<string, UsernameReservationRecord>  $map
     * @return list<array{username: string, owner_key: string, expires_at: string}>
     */
    private function encodeMap(array $map): array
    {
        $rows = [];
        foreach ($map as $record) {
            $rows[] = [
                'username' => $record->username,
                'owner_key' => $record->ownerKey,
                'expires_at' => $record->expiresAt,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, UsernameReservationRecord>  $map
     */
    private static function pruneMap(array &$map): int
    {
        $removed = 0;
        foreach ($map as $key => $record) {
            if ($record->isExpired()) {
                unset($map[$key]);
                $removed++;
            }
        }

        return $removed;
    }

    private function filePath(): string
    {
        return rtrim($this->storagePath, '/').'/usim_username_reservations.json';
    }
}
