<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Units;

use Idei\Usim\DTOs\Persistence\UnitInvitationRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;

/**
 * Immutable domain result for unit workspace, invitation, and role mutations.
 */
final readonly class UnitOperationResult
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        public bool $ok,
        public string $message,
        public array $errors = [],
        public ?UnitRecord $unit = null,
        public ?UnitInvitationRecord $invitation = null,
        public int|string|null $promotedAdminUserId = null,
        public bool $dissolved = false,
    ) {}

    public static function success(
        string $message,
        ?UnitRecord $unit = null,
        ?UnitInvitationRecord $invitation = null,
        int|string|null $promotedAdminUserId = null,
        bool $dissolved = false,
    ): self {
        return new self(
            ok: true,
            message: $message,
            unit: $unit,
            invitation: $invitation,
            promotedAdminUserId: $promotedAdminUserId,
            dissolved: $dissolved,
        );
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    public static function failed(string $message, array $errors = []): self
    {
        return new self(
            ok: false,
            message: $message,
            errors: $errors,
        );
    }
}
