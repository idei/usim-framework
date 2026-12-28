<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Memory;

use Idei\Usim\Auth\UsimDeviceActor;
use Idei\Usim\Contracts\PairableActorInterface;
use Idei\Usim\Contracts\Repositories\DeviceRepositoryInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\DTOs\Persistence\DeviceRecord;
use Idei\Usim\Persistence\Support\ActorCollectionEvaluator;
use Illuminate\Support\Str;

/**
 * Ephemeral in-memory DeviceRepositoryInterface implementation.
 */
class InMemoryDeviceRepository implements DeviceRepositoryInterface
{
    /** @var array<string, DeviceRecord> */
    private array $devices = [];

    private readonly UnitRepositoryInterface $units;

    /**
     * @param  list<DeviceRecord>  $seed
     */
    public function __construct(
        ?UnitRepositoryInterface $units = null,
        private readonly ?RoleRepositoryInterface $roles = null,
        array $seed = [],
    ) {
        $this->units = $units ?? new InMemoryUnitRepository;

        foreach ($seed as $device) {
            $this->upsert($device);
        }
    }

    public function all(string $search = '', string $sortBy = 'name', string $sortDirection = 'asc'): array
    {
        return ActorCollectionEvaluator::filterAndSortDevices($this->devices, $search, $sortBy, $sortDirection);
    }

    public function find(int|string $id): ?DeviceRecord
    {
        $key = trim((string) $id);
        if ($key === '') {
            return null;
        }

        return $this->devices[$key] ?? $this->findByName($key);
    }

    public function findByName(string $name): ?DeviceRecord
    {
        $normalized = mb_strtolower(trim($name));
        if ($normalized === '') {
            return null;
        }

        foreach ($this->devices as $record) {
            if (mb_strtolower($record->name) === $normalized) {
                return $record;
            }
        }

        return null;
    }

    public function findByToken(string $token): ?DeviceRecord
    {
        $needle = trim($token);
        if ($needle === '') {
            return null;
        }

        foreach ($this->devices as $record) {
            if ($record->deviceToken !== null && hash_equals($record->deviceToken, $needle)) {
                return $record;
            }
        }

        return null;
    }

    public function findByApiKeyHash(string $hash): ?DeviceRecord
    {
        $needle = trim($hash);
        if ($needle === '') {
            return null;
        }

        foreach ($this->devices as $record) {
            if ($record->apiKeyHash !== null && hash_equals($record->apiKeyHash, $needle)) {
                return $record;
            }
        }

        return null;
    }

    public function findByOwnerUser(int|string $userId): array
    {
        $needle = trim((string) $userId);
        if ($needle === '') {
            return [];
        }

        $matches = [];
        foreach ($this->devices as $record) {
            if ($record->ownerUserId !== null && (string) $record->ownerUserId === $needle) {
                $matches[] = $record;
            }
        }

        usort($matches, static fn (DeviceRecord $a, DeviceRecord $b): int => strcmp($a->name, $b->name));

        return $matches;
    }

    public function first(): ?DeviceRecord
    {
        $all = $this->all();

        return $all[0] ?? null;
    }

    public function upsert(DeviceRecord $device): DeviceRecord
    {
        $name = trim($device->name);
        if ($name === '') {
            throw new \InvalidArgumentException('Device name cannot be empty.');
        }

        $existing = $device->id !== null ? $this->find($device->id) : null;
        $resolvedId = $existing !== null
            ? (string) $existing->identifier()
            : ($device->id !== null && trim((string) $device->id) !== '' ? trim((string) $device->id) : (string) Str::uuid());

        $unitSlugs = ActorCollectionEvaluator::resolveUnitSlugs($device->unitIds, $device->unitSlugs, $this->units);

        $stored = new DeviceRecord(
            name: $name,
            unitIds: $unitSlugs,
            unitSlugs: $unitSlugs,
            roles: ActorCollectionEvaluator::normalizeStringList($device->roles),
            pairingPin: $device->pairingPin ?? $existing?->pairingPin,
            deviceToken: $device->deviceToken ?? $existing?->deviceToken,
            hasSanctumTokens: false,
            specs: $device->specs ?? $existing?->specs,
            attributes: $device->attributes !== [] ? $device->attributes : ($existing !== null ? $existing->attributes : []),
            id: $resolvedId,
            provisioningMode: $device->provisioningMode !== '' ? $device->provisioningMode : ($existing !== null ? $existing->provisioningMode : 'pairing'),
            scope: $device->scope !== '' ? $device->scope : ($existing !== null ? $existing->scope : 'institutional'),
            ownerUserId: $device->ownerUserId,
            apiKeyPrefix: $device->apiKeyPrefix ?? $existing?->apiKeyPrefix,
            apiKeyHash: $device->apiKeyHash ?? $existing?->apiKeyHash,
            apiKeyExpiresAt: $device->apiKeyExpiresAt ?? $existing?->apiKeyExpiresAt,
            apiKeyLastUsedAt: $device->apiKeyLastUsedAt ?? $existing?->apiKeyLastUsedAt,
            delegatedScopes: ActorCollectionEvaluator::normalizeStringList($device->delegatedScopes),
            pairedByUserId: $device->pairedByUserId ?? $existing?->pairedByUserId,
        );

        $this->devices[$resolvedId] = $stored;

        return $stored;
    }

    public function savePairingCredentials(int|string $id, string $pin, string $deviceToken): ?DeviceRecord
    {
        $existing = $this->find($id);
        if ($existing === null) {
            return null;
        }

        $key = (string) $existing->identifier();
        $updated = new DeviceRecord(
            name: $existing->name,
            unitIds: $existing->unitIds,
            unitSlugs: $existing->unitSlugs,
            roles: $existing->roles,
            pairingPin: trim($pin),
            deviceToken: trim($deviceToken),
            hasSanctumTokens: false,
            specs: $existing->specs,
            attributes: $existing->attributes,
            id: $key,
            provisioningMode: $existing->provisioningMode,
            scope: $existing->scope,
            ownerUserId: $existing->ownerUserId,
            apiKeyPrefix: $existing->apiKeyPrefix,
            apiKeyHash: $existing->apiKeyHash,
            apiKeyExpiresAt: $existing->apiKeyExpiresAt,
            apiKeyLastUsedAt: $existing->apiKeyLastUsedAt,
            delegatedScopes: $existing->delegatedScopes,
            pairedByUserId: $existing->pairedByUserId,
        );

        $this->devices[$key] = $updated;

        return $updated;
    }

    public function saveApiKeyCredentials(int|string $id, string $prefix, string $hash, ?string $expiresAt = null): ?DeviceRecord
    {
        $existing = $this->find($id);
        if ($existing === null) {
            return null;
        }

        $key = (string) $existing->identifier();
        $updated = new DeviceRecord(
            name: $existing->name,
            unitIds: $existing->unitIds,
            unitSlugs: $existing->unitSlugs,
            roles: $existing->roles,
            pairingPin: $existing->pairingPin,
            deviceToken: $existing->deviceToken,
            hasSanctumTokens: false,
            specs: $existing->specs,
            attributes: $existing->attributes,
            id: $key,
            provisioningMode: 'api_key',
            scope: $existing->scope,
            ownerUserId: $existing->ownerUserId,
            apiKeyPrefix: trim($prefix),
            apiKeyHash: trim($hash),
            apiKeyExpiresAt: $expiresAt !== null && trim($expiresAt) !== '' ? trim($expiresAt) : null,
            apiKeyLastUsedAt: null,
            delegatedScopes: $existing->delegatedScopes,
            pairedByUserId: $existing->pairedByUserId,
        );

        $this->devices[$key] = $updated;

        return $updated;
    }

    public function touchApiKeyLastUsed(int|string $id, ?string $timestamp = null): void
    {
        $existing = $this->find($id);
        if ($existing === null) {
            return;
        }

        $key = (string) $existing->identifier();
        $this->devices[$key] = new DeviceRecord(
            name: $existing->name,
            unitIds: $existing->unitIds,
            unitSlugs: $existing->unitSlugs,
            roles: $existing->roles,
            pairingPin: $existing->pairingPin,
            deviceToken: $existing->deviceToken,
            hasSanctumTokens: false,
            specs: $existing->specs,
            attributes: $existing->attributes,
            id: $key,
            provisioningMode: $existing->provisioningMode,
            scope: $existing->scope,
            ownerUserId: $existing->ownerUserId,
            apiKeyPrefix: $existing->apiKeyPrefix,
            apiKeyHash: $existing->apiKeyHash,
            apiKeyExpiresAt: $existing->apiKeyExpiresAt,
            apiKeyLastUsedAt: $timestamp !== null && trim($timestamp) !== '' ? trim($timestamp) : now()->toIso8601String(),
            delegatedScopes: $existing->delegatedScopes,
            pairedByUserId: $existing->pairedByUserId,
        );
    }

    public function revokeApiKey(int|string $id): bool
    {
        $existing = $this->find($id);
        if ($existing === null) {
            return false;
        }

        $key = (string) $existing->identifier();
        $this->devices[$key] = new DeviceRecord(
            name: $existing->name,
            unitIds: $existing->unitIds,
            unitSlugs: $existing->unitSlugs,
            roles: $existing->roles,
            pairingPin: $existing->pairingPin,
            deviceToken: $existing->deviceToken,
            hasSanctumTokens: false,
            specs: $existing->specs,
            attributes: $existing->attributes,
            id: $key,
            provisioningMode: $existing->provisioningMode,
            scope: $existing->scope,
            ownerUserId: $existing->ownerUserId,
            apiKeyPrefix: null,
            apiKeyHash: null,
            apiKeyExpiresAt: null,
            apiKeyLastUsedAt: null,
            delegatedScopes: $existing->delegatedScopes,
            pairedByUserId: $existing->pairedByUserId,
        );

        return true;
    }

    public function clearPairingCredentials(int|string $id): bool
    {
        $existing = $this->find($id);
        if ($existing === null) {
            return false;
        }

        $key = (string) $existing->identifier();
        $this->devices[$key] = new DeviceRecord(
            name: $existing->name,
            unitIds: $existing->unitIds,
            unitSlugs: $existing->unitSlugs,
            roles: $existing->roles,
            pairingPin: null,
            deviceToken: null,
            hasSanctumTokens: false,
            specs: $existing->specs,
            attributes: $existing->attributes,
            id: $key,
            provisioningMode: $existing->provisioningMode,
            scope: $existing->scope,
            ownerUserId: $existing->ownerUserId,
            apiKeyPrefix: null,
            apiKeyHash: null,
            apiKeyExpiresAt: null,
            apiKeyLastUsedAt: null,
            delegatedScopes: $existing->delegatedScopes,
            pairedByUserId: $existing->pairedByUserId,
        );

        return true;
    }

    public function delete(int|string $id): bool
    {
        $existing = $this->find($id);
        if ($existing === null) {
            return false;
        }

        unset($this->devices[(string) $existing->identifier()]);

        return true;
    }

    public function findAuthenticatable(int|string $id): ?PairableActorInterface
    {
        $record = $this->find($id);

        return $record !== null ? new UsimDeviceActor($record, $this->roles) : null;
    }
}
