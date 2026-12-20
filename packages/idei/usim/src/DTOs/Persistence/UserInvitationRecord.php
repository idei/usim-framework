<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

use Illuminate\Support\Carbon;

/**
 * Immutable ORM-agnostic persistence record representing a single-use user invitation.
 */
final readonly class UserInvitationRecord
{
    /**
     * @param  list<string>  $roles
     */
    public function __construct(
        public string $code,
        public array $roles,
        public string $unitSlug,
        public string $expiresAt,
        public ?string $label = null,
        public int|string|null $createdBy = null,
        public ?string $usedAt = null,
        public int|string|null $usedBy = null,
        public ?string $createdAt = null,
        public int|string|null $id = null,
    ) {}

    public function isUsed(): bool
    {
        return $this->usedAt !== null && trim($this->usedAt) !== '';
    }

    public function isExpired(): bool
    {
        return Carbon::parse($this->expiresAt)->isPast();
    }

    public function isActive(): bool
    {
        return ! $this->isUsed() && ! $this->isExpired();
    }

    public function formattedExpiresAt(string $format = 'Y-m-d H:i'): string
    {
        return Carbon::parse($this->expiresAt)->format($format);
    }

    /**
     * @return array{
     *     id: int|string|null,
     *     code: string,
     *     label: ?string,
     *     roles: list<string>,
     *     unit_slug: string,
     *     created_by: int|string|null,
     *     expires_at: string,
     *     used_at: ?string,
     *     used_by: int|string|null,
     *     created_at: ?string
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'label' => $this->label,
            'roles' => $this->roles,
            'unit_slug' => $this->unitSlug,
            'created_by' => $this->createdBy,
            'expires_at' => $this->expiresAt,
            'used_at' => $this->usedAt,
            'used_by' => $this->usedBy,
            'created_at' => $this->createdAt,
        ];
    }
}
