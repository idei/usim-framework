<?php

declare(strict_types=1);

// @usim: feature="admin", type="dto"

namespace App\DTOs\Admin;

/**
 * Immutable Master-Detail DTO representing a role and its assigned permissions.
 */
final readonly class RoleDetailDTO
{
    /**
     * @param  list<int>  $permissionIds
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $displayName,
        public string $description,
        public string $guardName,
        public string $homeScreen,
        public int $priority,
        public array $permissionIds = [],
    ) {}
}
