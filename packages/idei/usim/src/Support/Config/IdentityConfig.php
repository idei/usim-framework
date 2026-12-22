<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Config;

final readonly class IdentityConfig
{
    public function __construct(
        public UsernameConfig $username = new UsernameConfig,
        public PasswordPolicyConfig $password = new PasswordPolicyConfig,
    ) {}

    /**
     * @param  array<mixed, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $reader = new ConfigReader($data);

        return new self(
            username: UsernameConfig::fromArray($reader->array('username')),
            password: PasswordPolicyConfig::fromArray($reader->array('password')),
        );
    }
}
