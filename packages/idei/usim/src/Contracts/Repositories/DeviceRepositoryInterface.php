<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts\Repositories;

use Idei\Usim\Contracts\PairableActorInterface;
use Idei\Usim\DTOs\Persistence\DeviceRecord;

/**
 * ORM-agnostic repository port for managing pairable hardware devices,
 * headless IoT API keys, user-bound personal devices, unit scopes, and roles.
 */
interface DeviceRepositoryInterface
{
    /**
     * @return list<DeviceRecord>
     */
    public function all(string $search = '', string $sortBy = 'name', string $sortDirection = 'asc'): array;

    public function find(int|string $id): ?DeviceRecord;

    public function findByName(string $name): ?DeviceRecord;

    public function findByToken(string $token): ?DeviceRecord;

    public function findByApiKeyHash(string $hash): ?DeviceRecord;

    /**
     * @return list<DeviceRecord>
     */
    public function findByOwnerUser(int|string $userId): array;

    public function first(): ?DeviceRecord;

    public function upsert(DeviceRecord $device): DeviceRecord;

    public function savePairingCredentials(int|string $id, string $pin, string $deviceToken): ?DeviceRecord;

    public function saveApiKeyCredentials(int|string $id, string $prefix, string $hash, ?string $expiresAt = null): ?DeviceRecord;

    public function touchApiKeyLastUsed(int|string $id, ?string $timestamp = null): void;

    public function revokeApiKey(int|string $id): bool;

    public function clearPairingCredentials(int|string $id): bool;

    public function delete(int|string $id): bool;

    public function findAuthenticatable(int|string $id): ?PairableActorInterface;
}
