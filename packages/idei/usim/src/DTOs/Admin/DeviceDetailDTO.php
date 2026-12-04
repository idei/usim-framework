<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Admin;

/**
 * Immutable ORM-agnostic Master-Detail DTO representing an administrable hardware device.
 */
final readonly class DeviceDetailDTO
{
    /**
     * @param  list<int|string>  $unitIds
     * @param  list<string>  $roles
     */
    public function __construct(
        public int|string|null $id = null,
        public string $name = '',
        public array $unitIds = [],
        public array $roles = [],
        public bool $isPaired = false,
        public ?string $pairingPin = null,
        public string $unitsSummary = '',
    ) {}
}
