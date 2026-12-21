<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

use Illuminate\Support\Carbon;

/**
 * Immutable ORM-agnostic persistence record representing a directed unit membership invitation.
 */
final readonly class UnitInvitationRecord
{
    public const string STATUS_PENDING = 'pending';

    public const string STATUS_ACCEPTED = 'accepted';

    public const string STATUS_REJECTED = 'rejected';

    public const string STATUS_REVOKED = 'revoked';

    /**
     * @param  list<string>  $roles
     */
    public function __construct(
        public string $unitSlug,
        public int|string $inviteeUserId,
        public array $roles,
        public string $expiresAt,
        public int|string|null $inviterUserId = null,
        public string $status = self::STATUS_PENDING,
        public ?string $respondedAt = null,
        public ?string $createdAt = null,
        public int|string|null $id = null,
    ) {}

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isExpired(): bool
    {
        return Carbon::parse($this->expiresAt)->isPast();
    }

    public function isActive(): bool
    {
        return $this->isPending() && ! $this->isExpired();
    }

    public function formattedExpiresAt(string $format = 'Y-m-d H:i'): string
    {
        return Carbon::parse($this->expiresAt)->format($format);
    }

    /**
     * @return array{
     *     id: int|string|null,
     *     unit_slug: string,
     *     invitee_user_id: int|string,
     *     inviter_user_id: int|string|null,
     *     roles: list<string>,
     *     status: string,
     *     expires_at: string,
     *     responded_at: ?string,
     *     created_at: ?string
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'unit_slug' => $this->unitSlug,
            'invitee_user_id' => $this->inviteeUserId,
            'inviter_user_id' => $this->inviterUserId,
            'roles' => $this->roles,
            'status' => $this->status,
            'expires_at' => $this->expiresAt,
            'responded_at' => $this->respondedAt,
            'created_at' => $this->createdAt,
        ];
    }
}
