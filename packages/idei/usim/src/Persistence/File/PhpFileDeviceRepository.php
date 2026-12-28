<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\File;

use Idei\Usim\Auth\UsimDeviceActor;
use Idei\Usim\Contracts\PairableActorInterface;
use Idei\Usim\Contracts\Repositories\DeviceRepositoryInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\DTOs\Persistence\DeviceRecord;
use Idei\Usim\Persistence\Support\AccessControlCollectionEvaluator;
use Idei\Usim\Persistence\Support\ActorCollectionEvaluator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Filesystem-backed DeviceRepositoryInterface storing devices in `usim_devices.json`.
 */
class PhpFileDeviceRepository implements DeviceRepositoryInterface
{
    private const MANIFEST_FILENAME = 'usim_devices.json';

    private readonly string $storagePath;

    private readonly UnitRepositoryInterface $units;

    public function __construct(
        ?UnitRepositoryInterface $units = null,
        private readonly ?RoleRepositoryInterface $roles = null,
        ?string $storagePath = null,
    ) {
        $this->storagePath = AccessControlCollectionEvaluator::resolveStorageDirectory($storagePath);
        $this->units = $units ?? new PhpFileUnitRepository($this->storagePath);
    }

    public function all(string $search = '', string $sortBy = 'name', string $sortDirection = 'asc'): array
    {
        return ActorCollectionEvaluator::filterAndSortDevices($this->readAllMap(), $search, $sortBy, $sortDirection);
    }

    public function find(int|string $id): ?DeviceRecord
    {
        $key = trim((string) $id);
        if ($key === '') {
            return null;
        }

        $map = $this->readAllMap();

        return $map[$key] ?? $this->findByNameInMap($map, $key);
    }

    public function findByName(string $name): ?DeviceRecord
    {
        return $this->findByNameInMap($this->readAllMap(), $name);
    }

    public function findByToken(string $token): ?DeviceRecord
    {
        $needle = trim($token);
        if ($needle === '') {
            return null;
        }

        foreach ($this->readAllMap() as $record) {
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

        foreach ($this->readAllMap() as $record) {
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
        foreach ($this->readAllMap() as $record) {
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

        $map = $this->readAllMap();
        $existing = $device->id !== null ? ($map[trim((string) $device->id)] ?? null) : null;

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

        $map[$resolvedId] = $stored;
        $this->writeManifest($map);

        return $stored;
    }

    public function savePairingCredentials(int|string $id, string $pin, string $deviceToken): ?DeviceRecord
    {
        $map = $this->readAllMap();
        $key = trim((string) $id);
        $existing = $map[$key] ?? $this->findByNameInMap($map, $key);

        if ($existing === null) {
            return null;
        }

        $resolvedId = (string) $existing->identifier();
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
            id: $resolvedId,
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

        $map[$resolvedId] = $updated;
        $this->writeManifest($map);

        return $updated;
    }

    public function saveApiKeyCredentials(int|string $id, string $prefix, string $hash, ?string $expiresAt = null): ?DeviceRecord
    {
        $map = $this->readAllMap();
        $key = trim((string) $id);
        $existing = $map[$key] ?? $this->findByNameInMap($map, $key);

        if ($existing === null) {
            return null;
        }

        $resolvedId = (string) $existing->identifier();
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
            id: $resolvedId,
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

        $map[$resolvedId] = $updated;
        $this->writeManifest($map);

        return $updated;
    }

    public function touchApiKeyLastUsed(int|string $id, ?string $timestamp = null): void
    {
        $map = $this->readAllMap();
        $key = trim((string) $id);
        $existing = $map[$key] ?? $this->findByNameInMap($map, $key);

        if ($existing === null) {
            return;
        }

        $resolvedId = (string) $existing->identifier();
        $map[$resolvedId] = new DeviceRecord(
            name: $existing->name,
            unitIds: $existing->unitIds,
            unitSlugs: $existing->unitSlugs,
            roles: $existing->roles,
            pairingPin: $existing->pairingPin,
            deviceToken: $existing->deviceToken,
            hasSanctumTokens: false,
            specs: $existing->specs,
            attributes: $existing->attributes,
            id: $resolvedId,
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

        $this->writeManifest($map);
    }

    public function revokeApiKey(int|string $id): bool
    {
        $map = $this->readAllMap();
        $key = trim((string) $id);
        $existing = $map[$key] ?? $this->findByNameInMap($map, $key);

        if ($existing === null) {
            return false;
        }

        $resolvedId = (string) $existing->identifier();
        $map[$resolvedId] = new DeviceRecord(
            name: $existing->name,
            unitIds: $existing->unitIds,
            unitSlugs: $existing->unitSlugs,
            roles: $existing->roles,
            pairingPin: $existing->pairingPin,
            deviceToken: $existing->deviceToken,
            hasSanctumTokens: false,
            specs: $existing->specs,
            attributes: $existing->attributes,
            id: $resolvedId,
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

        $this->writeManifest($map);

        return true;
    }

    public function clearPairingCredentials(int|string $id): bool
    {
        $map = $this->readAllMap();
        $key = trim((string) $id);
        $existing = $map[$key] ?? $this->findByNameInMap($map, $key);

        if ($existing === null) {
            return false;
        }

        $resolvedId = (string) $existing->identifier();
        $map[$resolvedId] = new DeviceRecord(
            name: $existing->name,
            unitIds: $existing->unitIds,
            unitSlugs: $existing->unitSlugs,
            roles: $existing->roles,
            pairingPin: null,
            deviceToken: null,
            hasSanctumTokens: false,
            specs: $existing->specs,
            attributes: $existing->attributes,
            id: $resolvedId,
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

        $this->writeManifest($map);

        return true;
    }

    public function delete(int|string $id): bool
    {
        $map = $this->readAllMap();
        $key = trim((string) $id);
        $existing = $map[$key] ?? $this->findByNameInMap($map, $key);

        if ($existing === null) {
            return false;
        }

        unset($map[(string) $existing->identifier()]);
        $this->writeManifest($map);

        return true;
    }

    public function findAuthenticatable(int|string $id): ?PairableActorInterface
    {
        $record = $this->find($id);

        return $record !== null ? new UsimDeviceActor($record, $this->roles) : null;
    }

    /**
     * @param  array<string, DeviceRecord>  $map
     */
    private function findByNameInMap(array $map, string $name): ?DeviceRecord
    {
        $normalized = mb_strtolower(trim($name));
        if ($normalized === '') {
            return null;
        }

        foreach ($map as $record) {
            if (mb_strtolower($record->name) === $normalized) {
                return $record;
            }
        }

        return null;
    }

    /**
     * @return array<string, DeviceRecord>
     */
    private function readAllMap(): array
    {
        $manifest = $this->manifestPath();
        if (! is_file($manifest)) {
            return [];
        }

        $decoded = json_decode(File::get($manifest), true);
        if (! is_array($decoded)) {
            return [];
        }

        $map = [];
        foreach ($decoded as $item) {
            $record = $this->itemToRecord($item);
            if ($record !== null) {
                $map[(string) $record->identifier()] = $record;
            }
        }

        return $map;
    }

    private function itemToRecord(mixed $item): ?DeviceRecord
    {
        if (! is_array($item) || ! is_string($item['name'] ?? null)) {
            return null;
        }

        $name = trim($item['name']);
        if ($name === '') {
            return null;
        }

        $rawId = $item['id'] ?? null;
        $id = is_string($rawId) || is_int($rawId) ? (string) $rawId : $name;
        $unitSlugs = is_array($item['unit_slugs'] ?? null)
            ? ActorCollectionEvaluator::normalizeStringList($item['unit_slugs'])
            : [];
        $roles = is_array($item['roles'] ?? null)
            ? ActorCollectionEvaluator::normalizeStringList($item['roles'])
            : [];

        /** @var array<string, mixed>|null $specs */
        $specs = is_array($item['specs'] ?? null) ? $item['specs'] : null;
        /** @var array<string, mixed> $attributes */
        $attributes = is_array($item['attributes'] ?? null) ? $item['attributes'] : [];

        $rawOwner = $item['owner_user_id'] ?? null;
        $ownerUserId = is_int($rawOwner) || is_string($rawOwner) ? $rawOwner : null;
        $rawPairedBy = $item['paired_by_user_id'] ?? null;
        $pairedByUserId = is_int($rawPairedBy) || is_string($rawPairedBy) ? $rawPairedBy : null;
        $delegatedScopes = is_array($item['delegated_scopes'] ?? null)
            ? ActorCollectionEvaluator::normalizeStringList($item['delegated_scopes'])
            : [];

        return new DeviceRecord(
            name: $name,
            unitIds: $unitSlugs,
            unitSlugs: $unitSlugs,
            roles: $roles,
            pairingPin: $this->optionalString($item['pairing_pin'] ?? null),
            deviceToken: $this->optionalString($item['device_token'] ?? null),
            hasSanctumTokens: false,
            specs: $specs,
            attributes: $attributes,
            id: $id,
            provisioningMode: $this->optionalString($item['provisioning_mode'] ?? null) ?? 'pairing',
            scope: $this->optionalString($item['scope'] ?? null) ?? 'institutional',
            ownerUserId: $ownerUserId,
            apiKeyPrefix: $this->optionalString($item['api_key_prefix'] ?? null),
            apiKeyHash: $this->optionalString($item['api_key_hash'] ?? null),
            apiKeyExpiresAt: $this->optionalString($item['api_key_expires_at'] ?? null),
            apiKeyLastUsedAt: $this->optionalString($item['api_key_last_used_at'] ?? null),
            delegatedScopes: $delegatedScopes,
            pairedByUserId: $pairedByUserId,
        );
    }

    private function optionalString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @param  array<string, DeviceRecord>  $map
     */
    private function writeManifest(array $map): void
    {
        if (! File::exists($this->storagePath)) {
            File::makeDirectory($this->storagePath, 0755, true);
        }

        $ordered = ActorCollectionEvaluator::filterAndSortDevices($map);
        $payload = array_map(static fn (DeviceRecord $d): array => $d->toDatasetItem(), $ordered);

        File::put(
            $this->manifestPath(),
            (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n"
        );
    }

    private function manifestPath(): string
    {
        return $this->storagePath.DIRECTORY_SEPARATOR.self::MANIFEST_FILENAME;
    }
}
