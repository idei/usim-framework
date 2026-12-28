<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Device;

use Idei\Usim\Contracts\PersonalDeviceServiceInterface;
use Idei\Usim\Contracts\Repositories\DeviceRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\DeviceRecord;
use Idei\Usim\Enums\DeviceProvisioningMode;
use Idei\Usim\Enums\DeviceScope;
use Idei\Usim\Support\DevicePairingManager;
use Idei\Usim\Support\UsimConfig;
use InvalidArgumentException;
use RuntimeException;

/**
 * Manages personal devices bound to human users (VR headsets, assistive hardware,
 * elder-care terminals) supporting both self-pairing and caregiver/admin assisted pairing
 * with strictly filtered delegated scopes.
 */
final class PersonalDeviceService implements PersonalDeviceServiceInterface
{
    public function __construct(
        private readonly DeviceRepositoryInterface $devices,
        private readonly UserRepositoryInterface $users,
        private readonly DevicePairingManager $pairingManager,
    ) {}

    /**
     * @return list<DeviceRecord>
     */
    public function listForUser(int|string $ownerUserId): array
    {
        return array_values(array_filter(
            $this->devices->findByOwnerUser($ownerUserId),
            static fn (DeviceRecord $device): bool => $device->isPersonal()
        ));
    }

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
    ): DeviceRecord {
        $policy = UsimConfig::devicesPolicy();
        if (! $policy->isPersonalDevicesAvailable()) {
            throw new RuntimeException('Personal devices are disabled in the current application configuration.');
        }

        $cleanName = trim($name);
        if ($cleanName === '') {
            throw new InvalidArgumentException('Personal device name cannot be empty.');
        }

        $owner = $this->users->find($ownerUserId);
        if ($owner === null) {
            throw new InvalidArgumentException("Owner user [{$ownerUserId}] was not found.");
        }

        $existingCount = count($this->listForUser($owner->identifier()));
        if ($existingCount >= $policy->maxPersonalDevicesPerUser) {
            throw new RuntimeException("Maximum number of personal devices ({$policy->maxPersonalDevicesPerUser}) reached for this user.");
        }

        $rawScopes = $scopes !== [] ? $scopes : $policy->defaultPersonalScopes;
        $allowedScopes = $policy->filterAllowedPersonalScopes($rawScopes);
        $unitSlugs = array_keys($owner->unitRoles);
        if ($unitSlugs === []) {
            $unitSlugs = ['main'];
        }

        $mode = DeviceProvisioningMode::fromMixed($provisioningMode)->value;

        return $this->devices->upsert(new DeviceRecord(
            name: $cleanName,
            unitSlugs: $unitSlugs,
            roles: [],
            specs: $specs,
            provisioningMode: $mode,
            scope: DeviceScope::PERSONAL->value,
            ownerUserId: $owner->identifier(),
            delegatedScopes: $allowedScopes,
            pairedByUserId: $pairedByUserId ?? $owner->identifier(),
        ));
    }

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
    ): array {
        $policy = UsimConfig::devicesPolicy();
        if (! $policy->isPersonalDevicesAvailable()) {
            return [
                'success' => false,
                'message' => t('screens.auth.personal_devices_dialog.messages.disabled'),
            ];
        }

        $assisted = $actingUserId !== null && (string) $actingUserId !== (string) $ownerUserId;
        if ($assisted && ! $policy->allowAssistedPairing) {
            return [
                'success' => false,
                'message' => t('screens.auth.personal_devices_dialog.messages.assisted_disabled'),
            ];
        }
        if (! $assisted && ! $policy->allowSelfPairing) {
            return [
                'success' => false,
                'message' => t('screens.auth.personal_devices_dialog.messages.self_disabled'),
            ];
        }

        $cleanPin = trim($pin);
        if (strlen($cleanPin) !== 4) {
            return [
                'success' => false,
                'message' => t('screens.admin.devices_manager.messages.pin_length_error'),
            ];
        }

        // Validate PIN BEFORE creating a device record so invalid PINs leave no orphans.
        if (! $this->pairingManager->isValidPin($cleanPin)) {
            return [
                'success' => false,
                'message' => t('screens.admin.devices_manager.messages.invalid_pin'),
            ];
        }

        $cleanName = trim($deviceName);
        if ($cleanName === '') {
            return [
                'success' => false,
                'message' => t('screens.auth.personal_devices_dialog.messages.name_required'),
            ];
        }

        $record = $this->registerPersonalDevice(
            ownerUserId: $ownerUserId,
            name: $cleanName,
            scopes: $scopes,
            provisioningMode: DeviceProvisioningMode::PAIRING->value,
            pairedByUserId: $actingUserId ?? $ownerUserId,
        );

        $actor = $this->devices->findAuthenticatable($record->identifier());
        $token = $this->pairingManager->approveAndIssueToken($cleanPin, $actor ?? $record);

        if ($token === null) {
            $this->devices->delete($record->identifier());

            return [
                'success' => false,
                'message' => t('screens.admin.devices_manager.messages.invalid_pin'),
            ];
        }

        $pairedRecord = $this->devices->savePairingCredentials($record->identifier(), $cleanPin, $token) ?? $record;

        return [
            'success' => true,
            'message' => t('screens.auth.personal_devices_dialog.messages.paired_success'),
            'device' => $pairedRecord,
            'assisted' => $assisted,
        ];
    }

    public function revokePersonalDevice(int|string $deviceId, int|string $actingUserId, bool $isAdmin = false): bool
    {
        $record = $this->devices->find($deviceId);
        if ($record === null || ! $record->isPersonal()) {
            return false;
        }

        if (! $isAdmin && (string) $record->ownerUserId !== (string) $actingUserId) {
            return false;
        }

        $this->devices->clearPairingCredentials($record->identifier());

        return $this->devices->delete($record->identifier());
    }

    /**
     * @param  list<string>  $scopes
     */
    public function updateScopes(int|string $deviceId, array $scopes, int|string $actingUserId, bool $isAdmin = false): ?DeviceRecord
    {
        $record = $this->devices->find($deviceId);
        if ($record === null || ! $record->isPersonal()) {
            return null;
        }

        if (! $isAdmin && (string) $record->ownerUserId !== (string) $actingUserId) {
            return null;
        }

        $filteredScopes = UsimConfig::devicesPolicy()->filterAllowedPersonalScopes($scopes);

        return $this->devices->upsert(new DeviceRecord(
            name: $record->name,
            unitIds: $record->unitIds,
            unitSlugs: $record->unitSlugs,
            roles: $record->roles,
            pairingPin: $record->pairingPin,
            deviceToken: $record->deviceToken,
            hasSanctumTokens: $record->hasSanctumTokens,
            specs: $record->specs,
            attributes: $record->attributes,
            id: $record->id,
            provisioningMode: $record->provisioningMode,
            scope: $record->scope,
            ownerUserId: $record->ownerUserId,
            apiKeyPrefix: $record->apiKeyPrefix,
            apiKeyHash: $record->apiKeyHash,
            apiKeyExpiresAt: $record->apiKeyExpiresAt,
            apiKeyLastUsedAt: $record->apiKeyLastUsedAt,
            delegatedScopes: $filteredScopes,
            pairedByUserId: $record->pairedByUserId,
        ));
    }
}
