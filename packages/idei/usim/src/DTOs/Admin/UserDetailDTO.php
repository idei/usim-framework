<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Admin;

use Idei\Usim\Attributes\Crud\CrudField;

/**
 * Immutable ORM-agnostic Master-Detail DTO representing an administrable user.
 */
final readonly class UserDetailDTO
{
    /**
     * @param  list<string>  $roles
     * @param  array<string, list<string>>  $unitsWithRoles
     * @param  array<string, array{label: string, value: string, type?: string}>  $profile
     */
    public function __construct(
        public int|string|null $id = null,
        #[CrudField(type: 'image', storage: 'uploads/images', aspect: '1:1')]
        public ?string $profileImage = null,
        public string $name = '',
        public string $email = '',
        public string $password = '',
        public string $passwordConfirmation = '',
        public array $roles = [],
        public bool $isInLobby = false,
        public bool $hasOperationalUnits = false,
        public int|string|null $activeUnitId = null,
        public ?string $activeUnitSlug = null,
        public ?string $activeUnitName = null,
        public array $unitsWithRoles = [],
        public bool $sendResetEmail = false,
        public ?string $username = null,
        public array $profile = [],
        public bool $isRoot = false,
    ) {}
}
