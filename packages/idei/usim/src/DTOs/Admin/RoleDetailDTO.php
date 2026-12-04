<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Admin;

/**
 * Immutable ORM-agnostic Master-Detail DTO representing a role and its assigned permissions.
 */
final readonly class RoleDetailDTO
{
    /**
     * @param  list<int|string>  $permissionIds
     */
    public function __construct(
        public int|string|null $id,
        public string $name,
        public string $displayName,
        public string $description = '',
        public string $guardName = 'web',
        public string $homeScreen = 'home',
        public int $priority = 100,
        public array $permissionIds = [],
    ) {}
}
