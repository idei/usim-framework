<?php

declare(strict_types=1);

// @usim: feature="admin", type="dto"

namespace App\DTOs\Admin;

use Idei\Usim\Attributes\Crud\CrudField;

/**
 * Immutable Master-Detail DTO representing an administrable user.
 */
final readonly class UserDetailDTO
{
    /**
     * @param  list<string>  $roles
     * @param  array<string, list<string>>  $unitsWithRoles
     */
    public function __construct(
        public ?int $id = null,
        #[CrudField(type: 'image', storage: 'uploads/images', aspect: '1:1')]
        public ?string $profileImage = null,
        public string $name = '',
        public string $email = '',
        public string $password = '',
        public string $passwordConfirmation = '',
        public array $roles = [],
        public bool $emailVerified = false,
        public bool $isInLobby = false,
        public bool $hasOperationalUnits = false,
        public ?int $activeUnitId = null,
        public ?string $activeUnitSlug = null,
        public ?string $activeUnitName = null,
        public array $unitsWithRoles = [],
        public bool $sendResetEmail = false,
        public bool $sendVerificationEmail = false,
    ) {}
}
