<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts;

/**
 * Optional contract for surfacing and searching decoupled user profile attributes
 * (e.g. `UserProfile`) inside Vendor-First `Admin/UsersManager` without overriding
 * the core Screen or dirtying the lean `users` table.
 */
interface UserDetailExtensionInterface
{
    /**
     * Return read-only display metadata for extended fields of the given user.
     *
     * @return array<string, array{label: string, value: string, type?: string}>
     */
    public function detailFieldsFor(int|string $userId): array;

    /**
     * Return user IDs whose extended profile attributes match the given search term.
     *
     * @return list<int|string>
     */
    public function searchUserIds(string $search): array;
}
