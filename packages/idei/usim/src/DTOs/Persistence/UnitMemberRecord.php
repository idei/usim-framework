<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

/**
 * Ordered representation of a user's membership and roles within a specific organizational unit.
 */
final readonly class UnitMemberRecord
{
    /**
     * @param  list<string>  $roles
     */
    public function __construct(
        public UserRecord $user,
        public array $roles = [],
        public ?string $joinedAt = null,
        public int $orderIndex = 0,
    ) {}

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roles, true);
    }
}
