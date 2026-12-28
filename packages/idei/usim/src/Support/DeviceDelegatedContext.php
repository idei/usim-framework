<?php

declare(strict_types=1);

namespace Idei\Usim\Support;

use Idei\Usim\Contracts\DelegatedDeviceActorInterface;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Octane-safe request-scoped context holder tracking when a request is executed
 * by a personal device acting on behalf of a human owner with scoped permissions.
 */
final class DeviceDelegatedContext
{
    private static ?DelegatedDeviceActorInterface $activeDevice = null;

    private static ?Authenticatable $actingAsUser = null;

    public static function set(DelegatedDeviceActorInterface $device, Authenticatable $owner): void
    {
        self::$activeDevice = $device;
        self::$actingAsUser = $owner;
    }

    public static function activeDevice(): ?DelegatedDeviceActorInterface
    {
        return self::$activeDevice;
    }

    public static function actingAsUser(): ?Authenticatable
    {
        return self::$actingAsUser;
    }

    public static function isDelegatedPersonalRequest(): bool
    {
        return self::$activeDevice !== null && self::$activeDevice->isPersonalDevice();
    }

    /**
     * Audit metadata identifying both the human user and the delegated device.
     *
     * @return array{
     *     delegated: bool,
     *     device_id: int|string|null,
     *     device_name: ?string,
     *     owner_user_id: int|string|null,
     *     scopes: list<string>
     * }
     */
    public static function auditMetadata(): array
    {
        if (self::$activeDevice === null) {
            return [
                'delegated' => false,
                'device_id' => null,
                'device_name' => null,
                'owner_user_id' => null,
                'scopes' => [],
            ];
        }

        return [
            'delegated' => self::$activeDevice->isPersonalDevice(),
            'device_id' => self::$activeDevice->getDeviceIdentifier(),
            'device_name' => self::$activeDevice->getDeviceName(),
            'owner_user_id' => self::$activeDevice->getOwnerUserId(),
            'scopes' => self::$activeDevice->getDelegatedScopes(),
        ];
    }

    public static function clear(): void
    {
        self::$activeDevice = null;
        self::$actingAsUser = null;
    }
}
