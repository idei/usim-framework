<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Device;

use Idei\Usim\Contracts\DeviceApiKeyServiceInterface;
use Idei\Usim\Contracts\PairableActorInterface;
use Idei\Usim\Contracts\Repositories\DeviceRepositoryInterface;
use Idei\Usim\DTOs\Persistence\DeviceRecord;
use Idei\Usim\Enums\DeviceProvisioningMode;
use Idei\Usim\Support\UsimConfig;
use InvalidArgumentException;
use RuntimeException;

/**
 * ORM-agnostic service issuing, rotating, revoking, and authenticating
 * SHA-256-hashed API keys for headless IoT and non-interactive devices.
 */
final class DeviceApiKeyService implements DeviceApiKeyServiceInterface
{
    public function __construct(
        private readonly DeviceRepositoryInterface $devices,
    ) {}

    /**
     * @return array{plain_text_key: string, prefix: string, expires_at: ?string, device: DeviceRecord}
     */
    public function issue(int|string $deviceId, ?int $expiresInDays = null): array
    {
        $policy = UsimConfig::devicesPolicy();
        if (! $policy->isApiKeysAvailable()) {
            throw new RuntimeException('Device API keys are disabled in the current application configuration.');
        }

        $existing = $this->devices->find($deviceId);
        if ($existing === null) {
            throw new InvalidArgumentException("Device [{$deviceId}] was not found.");
        }

        $configuredPrefix = $policy->apiKeyPrefix;
        $secret = bin2hex(random_bytes(24));
        $plainTextKey = $configuredPrefix.$secret;
        $displayPrefix = substr($plainTextKey, 0, strlen($configuredPrefix) + 8);
        $hash = hash('sha256', $plainTextKey);

        $expiresAt = ($expiresInDays !== null && $expiresInDays > 0)
            ? now()->addDays($expiresInDays)->toIso8601String()
            : null;

        if ($existing->provisioningMode !== DeviceProvisioningMode::API_KEY->value) {
            $this->devices->upsert(new DeviceRecord(
                name: $existing->name,
                unitIds: $existing->unitIds,
                unitSlugs: $existing->unitSlugs,
                roles: $existing->roles,
                pairingPin: $existing->pairingPin,
                deviceToken: $existing->deviceToken,
                hasSanctumTokens: $existing->hasSanctumTokens,
                specs: $existing->specs,
                attributes: $existing->attributes,
                id: $existing->id,
                provisioningMode: DeviceProvisioningMode::API_KEY->value,
                scope: $existing->scope,
                ownerUserId: $existing->ownerUserId,
                apiKeyPrefix: $existing->apiKeyPrefix,
                apiKeyHash: $existing->apiKeyHash,
                apiKeyExpiresAt: $existing->apiKeyExpiresAt,
                apiKeyLastUsedAt: $existing->apiKeyLastUsedAt,
                delegatedScopes: $existing->delegatedScopes,
                pairedByUserId: $existing->pairedByUserId,
            ));
        }

        $updated = $this->devices->saveApiKeyCredentials(
            $existing->identifier(),
            $displayPrefix,
            $hash,
            $expiresAt,
        );

        if ($updated === null) {
            throw new RuntimeException("Failed to persist API key credentials for device [{$deviceId}].");
        }

        return [
            'plain_text_key' => $plainTextKey,
            'prefix' => $displayPrefix,
            'expires_at' => $expiresAt,
            'device' => $updated,
        ];
    }

    /**
     * @return array{plain_text_key: string, prefix: string, expires_at: ?string, device: DeviceRecord}
     */
    public function rotate(int|string $deviceId, ?int $expiresInDays = null): array
    {
        return $this->issue($deviceId, $expiresInDays);
    }

    public function revoke(int|string $deviceId): bool
    {
        return $this->devices->revokeApiKey($deviceId);
    }

    public function authenticate(string $plainTextKey): ?PairableActorInterface
    {
        if (! UsimConfig::devicesPolicy()->isApiKeysAvailable()) {
            return null;
        }

        $needle = trim($plainTextKey);
        if ($needle === '') {
            return null;
        }

        $hash = hash('sha256', $needle);
        $record = $this->devices->findByApiKeyHash($hash);
        if ($record === null || $record->isApiKeyExpired()) {
            return null;
        }

        $this->devices->touchApiKeyLastUsed($record->identifier());

        return $this->devices->findAuthenticatable($record->identifier());
    }
}
