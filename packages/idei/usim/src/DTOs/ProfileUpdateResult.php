<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs;

use Illuminate\Contracts\Auth\Authenticatable;

final readonly class ProfileUpdateResult
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        public bool $success,
        public string $message = '',
        public ?Authenticatable $user = null,
        public bool $usernameChanged = false,
        public ?string $normalizedUsername = null,
        public array $errors = [],
    ) {}

    public function isSuccess(): bool
    {
        return $this->success;
    }

    public static function success(
        string $message,
        Authenticatable $user,
        bool $usernameChanged = false,
        ?string $normalizedUsername = null,
    ): self {
        return new self(
            success: true,
            message: $message,
            user: $user,
            usernameChanged: $usernameChanged,
            normalizedUsername: $normalizedUsername,
        );
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    public static function failed(string $message, array $errors = []): self
    {
        return new self(
            success: false,
            message: $message,
            errors: $errors,
        );
    }
}
