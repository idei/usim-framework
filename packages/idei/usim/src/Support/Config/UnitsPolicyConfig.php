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
    ) {}

    /**
     * @param  array<mixed, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $reader = new ConfigReader($data);
        $defaultUnit = trim($reader->string('default_unit', 'general'));
        $defaultDirectRole = trim($reader->string('default_direct_role', 'member'));

        return new self(
            predefined: $reader->bool('predefined', true),
            registrationMode: RegistrationMode::fromMixed($reader->raw('registration_mode')),
            defaultUnit: $defaultUnit !== '' ? $defaultUnit : 'general',
            defaultDirectRole: $defaultDirectRole !== '' ? $defaultDirectRole : 'member',
            selfManaged: SelfManagedUnitsConfig::fromArray($reader->array('self_managed')),
        );
    }

    public function usesLobby(): bool
    {
        return $this->registrationMode === RegistrationMode::LOBBY;
    }
}
