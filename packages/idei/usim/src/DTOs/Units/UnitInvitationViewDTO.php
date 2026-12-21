<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Units;

use Idei\Usim\Services\Auth\UsernameNormalizer;

/**
 * Enriched presentation DTO for incoming and outgoing unit invitations (never exposes email addresses).
 */
final readonly class UnitInvitationViewDTO
{
    /**
     * @param  list<string>  $roles
     */
    public function __construct(
        public int|string $id,
        public string $unitSlug,
        public string $unitName,
        public string $unitIcon,
        public int|string $inviteeId,
        public string $inviteeName,
        public ?string $inviteeUsername,
        public int|string|null $inviterId,
        public string $inviterName,
        public ?string $inviterUsername,
        public array $roles,
        public string $expiresAtFormatted,
    ) {}

    public function inviteeDisplay(): string
    {
        $handle = UsernameNormalizer::formatHandle($this->inviteeUsername);

        return $handle !== null ? "{$this->inviteeName} ({$handle})" : $this->inviteeName;
    }

    public function inviterDisplay(): string
    {
        $handle = UsernameNormalizer::formatHandle($this->inviterUsername);

        return $handle !== null ? "{$this->inviterName} ({$handle})" : $this->inviterName;
    }
}
