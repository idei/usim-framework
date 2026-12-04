<?php

declare(strict_types=1);

namespace Idei\Usim\Support;

use Idei\Usim\Contracts\DeviceSyncResult;
use Idei\Usim\Contracts\Repositories\DeviceRepositoryInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\DTOs\Persistence\DeviceRecord;

/**
 * Synchronizes pre-configured hardware devices into the active DeviceRepositoryInterface.
 */
class DeviceSyncService
{
    private readonly DeviceRepositoryInterface $devices;

    private readonly UnitRepositoryInterface $units;

    private readonly RoleRepositoryInterface $roles;

    public function __construct(
        ?DeviceRepositoryInterface $devices = null,
        ?UnitRepositoryInterface $units = null,
        ?RoleRepositoryInterface $roles = null,
    ) {
        $this->devices = $devices ?? app(DeviceRepositoryInterface::class);
        $this->units = $units ?? app(UnitRepositoryInterface::class);
        $this->roles = $roles ?? app(RoleRepositoryInterface::class);
    }

    /**
     * @param  array<string, array<string, mixed>>  $devicesConfig
     */
    public function sync(array $devicesConfig): DeviceSyncResult
    {
        if ($devicesConfig === []) {
            return new DeviceSyncResult;
        }

        $synced = [];
        $errors = [];

        foreach ($devicesConfig as $deviceSlug => $data) {
            $deviceName = $this->normalizeStringValue($data['name'] ?? $deviceSlug, (string) $deviceSlug);
            $resolution = $this->resolveUnitsAndRoles($deviceName, $data['unit_roles'] ?? null);

            foreach ($resolution['errors'] as $err) {
                $errors[] = $err;
            }

            /** @var array<string, mixed>|null $specs */
            $specs = is_array($data['specs'] ?? null) ? $data['specs'] : null;
            $existing = $this->devices->findByName($deviceName);

            $this->devices->upsert(new DeviceRecord(
                name: $deviceName,
                unitIds: $resolution['unit_slugs'],
                unitSlugs: $resolution['unit_slugs'],
                roles: $resolution['roles'],
                pairingPin: $existing?->pairingPin,
                deviceToken: $existing?->deviceToken,
                specs: $specs,
                attributes: $existing !== null ? $existing->attributes : [],
                id: $existing?->id,
            ));

            $synced[] = $deviceName;
        }

        return new DeviceSyncResult(synced: $synced, errors: $errors);
    }

    /**
     * @return array{unit_slugs: list<string>, roles: list<string>, errors: list<string>}
     */
    private function resolveUnitsAndRoles(string $deviceName, mixed $rawUnitRoles): array
    {
        if (! is_array($rawUnitRoles)) {
            return ['unit_slugs' => [], 'roles' => [], 'errors' => []];
        }

        $unitSlugs = [];
        $roleNames = [];
        $errors = [];

        foreach ($rawUnitRoles as $unitSlug => $roles) {
            if (! is_string($unitSlug) || trim($unitSlug) === '') {
                continue;
            }

            $cleanSlug = trim($unitSlug);
            if ($this->units->findBySlug($cleanSlug) === null) {
                $errors[] = "Unidad '{$cleanSlug}' no encontrada para '{$deviceName}'.";

                continue;
            }

            $unitSlugs[$cleanSlug] = true;

            if (! is_array($roles)) {
                continue;
            }

            foreach ($roles as $rawRole) {
                $roleName = $this->normalizeStringValue($rawRole, '');
                if ($roleName === '') {
                    continue;
                }

                if ($this->roles->findByName($roleName, 'device') !== null) {
                    $roleNames[$roleName] = true;
                } else {
                    $errors[] = "Rol '{$roleName}' inexistente para guard 'device'.";
                }
            }
        }

        return [
            'unit_slugs' => array_keys($unitSlugs),
            'roles' => array_keys($roleNames),
            'errors' => $errors,
        ];
    }

    private function normalizeStringValue(mixed $value, string $fallback): string
    {
        $normalized = is_scalar($value) || $value instanceof \Stringable ? (string) $value : $fallback;
        $trimmed = trim($normalized);

        return $trimmed !== '' ? $trimmed : $fallback;
    }
}
