<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

use Idei\Usim\Services\Auth\UsernameNormalizer;

/**
 * Immutable ORM-agnostic representation of a system user, unit memberships, roles, and extensible attributes.
 */
final readonly class UserRecord
{
    /**
     * @param  array<string, list<string>>  $unitRoles
     * @param  list<string>  $globalRoles
     * @param  array<string, mixed>  $attributes
     * @param  array<string, string>  $unitJoinedAt
     */
    public function __construct(
        public string $name,
        public string $email,
        public ?string $passwordHash = null,
        public ?string $profileImage = null,
        public ?string $emailVerifiedAt = null,
        public ?string $termsAcceptedAt = null,
        public array $unitRoles = [],
        public array $globalRoles = [],
        public array $attributes = [],
        public int|string|null $id = null,
        public ?string $username = null,
        public array $unitJoinedAt = [],
    ) {}

    public function formattedUsername(): ?string
    {
        return UsernameNormalizer::formatHandle($this->username);
    }

    public function identifier(): int|string
    {
        return $this->id ?? mb_strtolower(trim($this->email));
    }

    public function isEmailVerified(): bool
    {
        return $this->emailVerifiedAt !== null && trim($this->emailVerifiedAt) !== '';
    }

    public function isInLobby(): bool
    {
        return array_key_exists('lobby', $this->unitRoles);
    }

    public function isRoot(): bool
    {
        return in_array('root', $this->allRoleNames(), true);
    }

    /**
     * @return list<string>
     */
    public function allRoleNames(): array
    {
        $unique = [];
        foreach ($this->globalRoles as $role) {
            if (trim($role) !== '') {
                $unique[trim($role)] = true;
            }
        }

        foreach ($this->unitRoles as $roles) {
            foreach ($roles as $role) {
                if (trim($role) !== '') {
                    $unique[trim($role)] = true;
                }
            }
        }

        return array_keys($unique);
    }

    /**
     * @return list<string>
     */
    public function rolesForUnit(?string $unitSlug): array
    {
        if ($unitSlug === null || trim($unitSlug) === '') {
            return $this->globalRoles;
        }

        return $this->unitRoles[trim($unitSlug)] ?? [];
    }

    /**
     * @return array{
     *     id: int|string|null,
     *     name: string,
     *     username: ?string,
     *     email: string,
     *     password_hash: ?string,
     *     profile_image: ?string,
     *     email_verified_at: ?string,
     *     terms_accepted_at: ?string,
     *     unit_roles: array<string, list<string>>,
     *     unit_joined_at: array<string, string>,
     *     global_roles: list<string>,
     *     attributes: array<string, mixed>
     * }
     */
    public function toDatasetItem(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'password_hash' => $this->passwordHash,
            'profile_image' => $this->profileImage,
            'email_verified_at' => $this->emailVerifiedAt,
            'terms_accepted_at' => $this->termsAcceptedAt,
            'unit_roles' => $this->unitRoles,
            'unit_joined_at' => $this->unitJoinedAt,
            'global_roles' => $this->globalRoles,
            'attributes' => $this->attributes,
        ];
    }
}
