<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs;

final readonly class UpdateProfileData
{
    public function __construct(
        public string $name,
        public ?string $username = null,
        public bool $hasUsername = false,
        public ?string $profileImage = null,
    ) {}
}
