<?php

declare(strict_types=1);

namespace Idei\Usim\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Domain event dispatched whenever a user's effective roles or permissions change.
 */
final class UserPermissionsChanged
{
    use Dispatchable;

    /**
     * @param  list<string>  $addedRoles
     * @param  list<string>  $removedRoles
     * @param  list<string>  $addedPermissions
     * @param  list<string>  $removedPermissions
     */
    public function __construct(
        public readonly int|string $userId,
        public readonly string $userName,
        public readonly string $userEmail,
        public readonly string $reason,
        public readonly ?string $unitSlug = null,
        public readonly ?string $unitName = null,
        public readonly ?string $roleName = null,
        public readonly array $addedRoles = [],
        public readonly array $removedRoles = [],
        public readonly array $addedPermissions = [],
        public readonly array $removedPermissions = [],
        public readonly ?string $changedByName = null,
        public readonly int|string|null $changedById = null,
    ) {}
}
