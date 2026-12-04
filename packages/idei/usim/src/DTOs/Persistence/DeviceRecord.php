<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

/**
 * Immutable ORM-agnostic representation of a hardware device, unit scopes, roles, and pairing state.
 */
final readonly class DeviceRecord
{
    /**
     * @param  list<int|string>  $unitIds
     * @param  list<string>  $unitSlugs
     * @param  list<string>  $roles
     * @param  array<string, mixed>|null  $specs
     * @param  array<string, mixed>  $attributes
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
    ) {}

    public function identifier(): int|string
    {
        return $this->id ?? trim($this->name);
    }

    public function isPaired(): bool
    {
        return $this->hasSanctumTokens || ($this->deviceToken !== null && trim($this->deviceToken) !== '');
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
            'specs' => $this->specs,
            'attributes' => $this->attributes,
        ];
    }
}
