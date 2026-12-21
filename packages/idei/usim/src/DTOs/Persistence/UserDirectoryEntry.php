<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

use Idei\Usim\Services\Auth\UsernameNormalizer;

/**
 * Privacy-safe public directory projection of a user (never exposes email addresses).
 */
final readonly class UserDirectoryEntry
{
    public function __construct(
        public int|string $id,
        public string $name,
        public ?string $username = null,
        public ?string $profileImage = null,
    ) {}

    public static function fromUserRecord(UserRecord $user): self
    {
        return new self(
            id: $user->identifier(),
            name: $user->name,
            username: $user->username,
            profileImage: $user->profileImage,
        );
    }

    public function displayHandle(): ?string
    {
        return UsernameNormalizer::formatHandle($this->username);
    }

    public function displayLabel(): string
    {
        $handle = $this->displayHandle();

        return $handle !== null ? "{$this->name} ({$handle})" : $this->name;
    }
}
