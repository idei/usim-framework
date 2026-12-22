<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Config;

final readonly class UnitsPolicyConfig
{
    public function __construct(
        public bool $predefined = true,
        public RegistrationMode $registrationMode = RegistrationMode::LOBBY,
        public string $defaultUnit = 'general',
        public string $defaultDirectRole = 'member',
        public SelfManagedUnitsConfig $selfManaged = new SelfManagedUnitsConfig,
        public bool $enabled = true,
        public bool $allowAdminManagement = true,
    ) {}

    public static function disabled(): self
    {
        return new self(
            predefined: false,
            registrationMode: RegistrationMode::DIRECT,
            defaultUnit: 'main',
            defaultDirectRole: 'user',
            selfManaged: new SelfManagedUnitsConfig(enabled: false),
            enabled: false,
            allowAdminManagement: false,
        );
    }

    /**
     * @param  array<mixed, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $reader = new ConfigReader($data);
        $enabled = $reader->bool('enabled', true);

        if (! $enabled) {
            return self::disabled();
        }

        $defaultUnit = trim($reader->string('default_unit', 'general'));
        $defaultDirectRole = trim($reader->string('default_direct_role', 'member'));

        return new self(
            predefined: $reader->bool('predefined', true),
            registrationMode: RegistrationMode::fromMixed($reader->raw('registration_mode')),
            defaultUnit: $defaultUnit !== '' ? $defaultUnit : 'general',
            defaultDirectRole: $defaultDirectRole !== '' ? $defaultDirectRole : 'member',
            selfManaged: SelfManagedUnitsConfig::fromArray($reader->array('self_managed')),
            enabled: true,
            allowAdminManagement: $reader->bool('allow_admin_management', true),
        );
    }

    public function usesLobby(): bool
    {
        return $this->enabled && $this->registrationMode === RegistrationMode::LOBBY;
    }

    public function allowsAdminManagement(): bool
    {
        return $this->enabled && $this->allowAdminManagement;
    }

    public function isSelfManagedEnabled(): bool
    {
        return $this->enabled && $this->selfManaged->enabled;
    }
}
