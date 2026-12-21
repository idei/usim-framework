<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Config;

final readonly class SelfManagedUnitsConfig
{
    /**
     * @param  list<string>  $assignablePermissions
     */
    public function __construct(
        public bool $enabled = false,
        public int $minMembers = 2,
        public string $creatorRole = 'admin',
        public string $defaultMemberRole = 'member',
        public UnitMembershipPolicy $membershipPolicy = UnitMembershipPolicy::INVITATION,
        public int $invitationExpiresHours = 168,
        public bool $allowAdminDelegation = true,
        public bool $allowCustomRoles = true,
        public string $defaultIcon = 'users',
        public array $assignablePermissions = [],
    ) {}

    /**
     * @param  array<mixed, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $reader = new ConfigReader($data);
        $creatorRole = trim($reader->string('creator_role', 'admin'));
        $defaultMemberRole = trim($reader->string('default_member_role', 'member'));
        $defaultIcon = trim($reader->string('default_icon', 'users'));

        return new self(
            enabled: $reader->bool('enabled', false),
            minMembers: max(1, $reader->int('min_members', 2)),
            creatorRole: $creatorRole !== '' ? $creatorRole : 'admin',
            defaultMemberRole: $defaultMemberRole !== '' ? $defaultMemberRole : 'member',
            membershipPolicy: UnitMembershipPolicy::fromMixed($reader->raw('membership_policy')),
            invitationExpiresHours: max(1, min(720, $reader->int('invitation_expires_hours', 168))),
            allowAdminDelegation: $reader->bool('allow_admin_delegation', true),
            allowCustomRoles: $reader->bool('allow_custom_roles', true),
            defaultIcon: $defaultIcon !== '' ? $defaultIcon : 'users',
            assignablePermissions: $reader->stringList('assignable_permissions'),
        );
    }
}
