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
        );

        $map[$resolvedId] = $updated;
        $this->writeManifest($map);

        return $updated;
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
