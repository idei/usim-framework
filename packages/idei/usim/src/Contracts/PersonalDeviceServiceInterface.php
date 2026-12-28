<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts;

use Idei\Usim\DTOs\Persistence\DeviceRecord;

/**
 * Service contract for managing personal devices bound to human users
 * with scoped delegated identity (self-pairing and assisted caregiver/admin pairing).
 */
interface PersonalDeviceServiceInterface
{
    /**
     * @return list<DeviceRecord>
     */
    public function listForUser(int|string $ownerUserId): array;

    /**
     * @param  list<string>  $scopes
     * @param  array<string, mixed>|null  $specs
     */
    public function registerPersonalDevice(
        int|string $ownerUserId,
        string $name,
        array $scopes = [],
        string $provisioningMode = 'pairing',
        int|string|null $pairedByUserId = null,
        ?array $specs = null,
    ): DeviceRecord;

    /**
     * @param  list<string>  $scopes
     * @return array{success: bool, message: string, device?: DeviceRecord, assisted?: bool}
     */
    public function pairPersonalDevice(
        int|string $ownerUserId,
        string $pin,
        string $deviceName,
        array $scopes = [],
        int|string|null $actingUserId = null,
    ): array;

    public function revokePersonalDevice(int|string $deviceId, int|string $actingUserId, bool $isAdmin = false): bool;

    /**
     * @param  list<string>  $scopes
     */
    public function updateScopes(int|string $deviceId, array $scopes, int|string $actingUserId, bool $isAdmin = false): ?DeviceRecord;
}
