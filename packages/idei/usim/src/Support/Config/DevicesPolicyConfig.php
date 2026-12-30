<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Config;

/**
 * Typed, Octane-safe policy configuration for Devices v2:
 * PIN pairing, headless IoT API keys, and personal delegated devices.
 */
final readonly class DevicesPolicyConfig
{
    /** @var list<string> */
    public const DEFAULT_PERSONAL_SCOPES = [
        'home.access',
        'device.personal.activity',
        'device.personal.request',
    ];

    /** @var list<string> */
    public const DEFAULT_FORBIDDEN_PERSONAL_SCOPES = [
        'manage.roles',
        'debug',
        'admin.*',
        'auth.change_email',
        'auth.change_password',
        'auth.delete_account',
    ];

    /**
     * @param  list<string>  $defaultPersonalScopes
     * @param  list<string>  $forbiddenPersonalScopes
     */
    public function __construct(
        public bool $enabled = true,
        public bool $pairingEnabled = true,
        public bool $apiKeysEnabled = true,
        public bool $personalDevicesEnabled = true,
        public bool $allowSelfPairing = true,
        public bool $allowAssistedPairing = true,
        public string $apiKeyPrefix = 'usim_iot_',
        public int $maxPersonalDevicesPerUser = 10,
        public array $defaultPersonalScopes = self::DEFAULT_PERSONAL_SCOPES,
        public array $forbiddenPersonalScopes = self::DEFAULT_FORBIDDEN_PERSONAL_SCOPES,
    ) {}

    /**
     * @param  array<mixed, mixed>  $policyData
     */
    public static function fromConfig(bool $devicesEnabled, array $policyData = []): self
    {
        $reader = new ConfigReader($policyData);

        $prefix = trim($reader->string('api_key_prefix', 'usim_iot_'));
        $maxPersonal = $reader->int('max_personal_devices_per_user', 10);

        $defaultScopes = self::normalizeScopeList(
            $reader->raw('default_personal_scopes'),
            self::DEFAULT_PERSONAL_SCOPES
        );
        $forbiddenScopes = self::normalizeScopeList(
            $reader->raw('forbidden_personal_scopes'),
            self::DEFAULT_FORBIDDEN_PERSONAL_SCOPES
        );

        return new self(
            enabled: $devicesEnabled,
            pairingEnabled: $reader->bool('pairing_enabled', true),
            apiKeysEnabled: $reader->bool('api_keys_enabled', true),
            personalDevicesEnabled: $reader->bool('personal_devices_enabled', true),
            allowSelfPairing: $reader->bool('allow_self_pairing', true),
            allowAssistedPairing: $reader->bool('allow_assisted_pairing', true),
            apiKeyPrefix: $prefix !== '' ? $prefix : 'usim_iot_',
            maxPersonalDevicesPerUser: max(1, $maxPersonal),
            defaultPersonalScopes: $defaultScopes,
            forbiddenPersonalScopes: $forbiddenScopes,
        );
    }

    public function isPairingAvailable(): bool
    {
        return $this->enabled && $this->pairingEnabled;
    }

    public function isApiKeysAvailable(): bool
    {
        return $this->enabled && $this->apiKeysEnabled;
    }

    public function isPersonalDevicesAvailable(): bool
    {
        return $this->enabled && $this->personalDevicesEnabled;
    }

    public function isScopeForbiddenForPersonalDevice(string $permission): bool
    {
        $needle = strtolower(trim($permission));
        if ($needle === '') {
            return true;
        }

        foreach ($this->forbiddenPersonalScopes as $pattern) {
            $cleanPattern = strtolower(trim($pattern));
            if ($cleanPattern === '') {
                continue;
            }

            if ($cleanPattern === $needle) {
                return true;
            }

            if (str_ends_with($cleanPattern, '.*')) {
                $prefix = substr($cleanPattern, 0, -1);
                if (str_starts_with($needle, $prefix)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Normalize, deduplicate, and strip any forbidden scope from a personal device scope list.
     *
     * @param  array<int, string>  $scopes
     * @return list<string>
     */
    public function filterAllowedPersonalScopes(array $scopes): array
    {
        $allowed = [];
        foreach ($scopes as $scope) {
            $clean = trim($scope);
            if ($clean === '' || $this->isScopeForbiddenForPersonalDevice($clean)) {
                continue;
            }
            $allowed[$clean] = true;
        }

        return array_keys($allowed);
    }

    /**
     * @param  list<string>  $fallback
     * @return list<string>
     */
    private static function normalizeScopeList(mixed $raw, array $fallback): array
    {
        if (! is_array($raw)) {
            return $fallback;
        }

        $result = [];
        foreach ($raw as $item) {
            if (is_string($item) && trim($item) !== '') {
                $result[trim($item)] = true;
            }
        }

        return array_keys($result);
    }
}
