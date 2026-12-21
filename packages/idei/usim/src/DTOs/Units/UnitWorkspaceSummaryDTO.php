<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Units;

/**
 * Read-model summary of a unit in the authenticated user's workspace.
 */
final readonly class UnitWorkspaceSummaryDTO
{
    /**
     * @param  list<string>  $userRoles
     */
    public function __construct(
        public string $slug,
        public string $name,
        public string $description,
        public string $icon,
        public bool $isBaseline,
        public bool $isAdmin,
        public array $userRoles,
        public int $activeMemberCount,
        public int $pendingInvitationCount,
        public int $minMembers,
    ) {}

    public function isPendingActivation(): bool
    {
        return ! $this->isBaseline && $this->activeMemberCount < $this->minMembers;
    }
}
