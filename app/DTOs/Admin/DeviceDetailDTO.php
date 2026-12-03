<?php

declare(strict_types=1);

// @usim: feature="admin", type="dto"

namespace App\DTOs\Admin;

/**
 * Immutable Master-Detail DTO representing an administrable hardware device.
 */
final readonly class DeviceDetailDTO
{
    /**
     * @param  list<int>  $unitIds
     * @param  list<string>  $roles
     */
    public function __construct(
        public ?int $id = null,
        public string $name = '',
        public array $unitIds = [],
        public array $roles = [],
        public bool $isPaired = false,
        public ?string $pairingPin = null,
        public string $unitsSummary = '',
    ) {}
}
