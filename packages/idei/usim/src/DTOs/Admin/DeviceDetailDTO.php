<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Admin;

/**
 * Immutable ORM-agnostic Master-Detail DTO representing an administrable hardware,
 * IoT API-key, or user-bound personal device.
 */
final readonly class DeviceDetailDTO
{
    /**
     * @param  list<int|string>  $unitIds
     * @param  list<string>  $roles
     * @param  list<string>  $delegatedScopes
     */
    public function __construct(
        public int|string|null $id = null,
        public string $name = '',
        public array $unitIds = [],
        public array $roles = [],
        public bool $isPaired = false,
        public ?string $pairingPin = null,
        public string $unitsSummary = '',
        public string $scope = 'institutional',
        public string $provisioningMode = 'pairing',
        public int|string|null $ownerUserId = null,
        public string $ownerLabel = '',
        public ?string $apiKeyPrefix = null,
        public ?string $apiKeyExpiresAt = null,
        public ?string $apiKeyLastUsedAt = null,
        public bool $hasActiveApiKey = false,
        public array $delegatedScopes = [],
    ) {}
}
