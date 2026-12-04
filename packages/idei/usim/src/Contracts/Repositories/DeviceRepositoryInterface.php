<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts\Repositories;

use Idei\Usim\Contracts\PairableActorInterface;
use Idei\Usim\DTOs\Persistence\DeviceRecord;

/**
 * ORM-agnostic repository port for managing pairable hardware devices, unit scopes, and roles.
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

    public function first(): ?DeviceRecord;

    public function upsert(DeviceRecord $device): DeviceRecord;

    public function savePairingCredentials(int|string $id, string $pin, string $deviceToken): ?DeviceRecord;

    public function clearPairingCredentials(int|string $id): bool;

    public function delete(int|string $id): bool;

    public function findAuthenticatable(int|string $id): ?PairableActorInterface;
}
