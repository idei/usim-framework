<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

use Idei\Usim\Enums\DeviceProvisioningMode;
use Idei\Usim\Enums\DeviceScope;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Support\Carbon;

/**
 * Immutable ORM-agnostic representation of a hardware, IoT API-key, or user-bound personal device.
 */
final readonly class DeviceRecord
{
    /**
     * @param  list<int|string>  $unitIds
     * @param  list<string>  $unitSlugs
     * @param  list<string>  $roles
     * @param  array<string, mixed>|null  $specs
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $delegatedScopes
     */
    public function __construct(
        public string $name,
        public array $unitIds = [],
        public array $unitSlugs = [],
        public array $roles = [],
        public ?string $pairingPin = null,
        public ?string $deviceToken = null,
        public bool $hasSanctumTokens = false,
        public ?array $specs = null,
        public array $attributes = [],
        public int|string|null $id = null,
        public string $provisioningMode = 'pairing',
        public string $scope = 'institutional',
        public int|string|null $ownerUserId = null,
        public ?string $apiKeyPrefix = null,
        public ?string $apiKeyHash = null,
        public ?string $apiKeyExpiresAt = null,
        public ?string $apiKeyLastUsedAt = null,
        public array $delegatedScopes = [],
        public int|string|null $pairedByUserId = null,
    ) {}

    public function identifier(): int|string
    {
        return $this->id ?? trim($this->name);
    }

    public function isPersonal(): bool
    {
        return DeviceScope::fromMixed($this->scope) === DeviceScope::PERSONAL
            && $this->ownerUserId !== null
            && trim((string) $this->ownerUserId) !== '';
    }

    public function isApiKeyMode(): bool
    {
        return DeviceProvisioningMode::fromMixed($this->provisioningMode) === DeviceProvisioningMode::API_KEY;
    }

    public function isApiKeyExpired(): bool
    {
        if ($this->apiKeyExpiresAt === null || trim($this->apiKeyExpiresAt) === '') {
            return false;
        }

        try {
            return Carbon::parse($this->apiKeyExpiresAt)->isPast();
        } catch (\Throwable) {
            return true;
        }
    }

    public function hasActiveApiKey(): bool
    {
        return $this->apiKeyHash !== null
            && trim($this->apiKeyHash) !== ''
            && ! $this->isApiKeyExpired();
    }

    public function isPaired(): bool
    {
        return $this->hasActiveApiKey()
            || $this->hasSanctumTokens
            || ($this->deviceToken !== null && trim($this->deviceToken) !== '');
    }

    public function allowsDelegatedScope(string $permission): bool
    {
        $needle = strtolower(trim($permission));
        if ($needle === '') {
            return false;
        }

        if (UsimConfig::devicesPolicy()->isScopeForbiddenForPersonalDevice($needle)) {
            return false;
        }

        foreach ($this->delegatedScopes as $scope) {
            $cleanScope = strtolower(trim($scope));
            if ($cleanScope === $needle) {
                return true;
            }
            if (str_ends_with($cleanScope, '.*') && str_starts_with($needle, substr($cleanScope, 0, -1))) {
                return true;
            }
        }

        return false;
    }

    public function isPublic(): bool
    {
        return $this->unitSlugs === [] || in_array('main', $this->unitSlugs, true);
    }

    public function isVisibleInUnit(int|string|null $unitIdOrSlug): bool
    {
        $needle = trim((string) $unitIdOrSlug);
        if ($unitIdOrSlug === null || $needle === '') {
            return true;
        }

        if ($this->isPublic()) {
            return true;
        }

        $unitIdStrings = array_map(static fn (int|string $id): string => (string) $id, $this->unitIds);

        return in_array($needle, $unitIdStrings, true) || in_array($needle, $this->unitSlugs, true);
    }

    /**
     * @return array{
     *     id: int|string|null,
     *     name: string,
     *     unit_slugs: list<string>,
     *     roles: list<string>,
     *     pairing_pin: ?string,
     *     device_token: ?string,
     *     provisioning_mode: string,
     *     scope: string,
     *     owner_user_id: int|string|null,
     *     api_key_prefix: ?string,
     *     api_key_hash: ?string,
     *     api_key_expires_at: ?string,
     *     api_key_last_used_at: ?string,
     *     delegated_scopes: list<string>,
     *     paired_by_user_id: int|string|null,
     *     specs: array<string, mixed>|null,
     *     attributes: array<string, mixed>
     * }
     */
    public function toDatasetItem(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'unit_slugs' => $this->unitSlugs,
            'roles' => $this->roles,
            'pairing_pin' => $this->pairingPin,
            'device_token' => $this->deviceToken,
            'provisioning_mode' => $this->provisioningMode,
            'scope' => $this->scope,
            'owner_user_id' => $this->ownerUserId,
            'api_key_prefix' => $this->apiKeyPrefix,
            'api_key_hash' => $this->apiKeyHash,
            'api_key_expires_at' => $this->apiKeyExpiresAt,
            'api_key_last_used_at' => $this->apiKeyLastUsedAt,
            'delegated_scopes' => $this->delegatedScopes,
            'paired_by_user_id' => $this->pairedByUserId,
            'specs' => $this->specs,
            'attributes' => $this->attributes,
        ];
    }
}
