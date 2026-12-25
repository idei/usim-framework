<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs;

final readonly class ResetPasswordData
{
    public function __construct(
        public string $token,
        public string $email,
        public string $password,
        public string $passwordConfirmation,
        public int $expires = 0,
    ) {}
}
