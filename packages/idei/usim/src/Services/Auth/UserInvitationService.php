<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Auth;

use Idei\Usim\Contracts\Repositories\UserInvitationRepositoryInterface;
use Idei\Usim\Contracts\UserInvitationServiceInterface;
use Idei\Usim\DTOs\Persistence\UserInvitationRecord;
use Idei\Usim\Support\UsimConfig;

/**
 * ORM-agnostic domain service for creating, validating, listing, revoking,
 * and consuming single-use user invitation codes.
 */
class UserInvitationService implements UserInvitationServiceInterface
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private readonly UserInvitationRepositoryInterface $repository;

    public function __construct(?UserInvitationRepositoryInterface $repository = null)
    {
        $this->repository = $repository ?? app(UserInvitationRepositoryInterface::class);
    }

    public function create(
        array $roles,
        ?string $unitSlug = null,
        ?string $label = null,
        int|string|null $createdBy = null,
        ?int $expiresHours = null,
    ): UserInvitationRecord {
        if (! UsimConfig::invitationsEnabled()) {
            throw new \RuntimeException('User invitations are disabled in the current application configuration.');
        }

        $cleanRoles = $this->sanitizeRoles($roles);
        $resolvedUnit = is_string($unitSlug) && trim($unitSlug) !== '' ? trim($unitSlug) : 'main';
        $resolvedLabel = is_string($label) && trim($label) !== '' ? mb_substr(trim($label), 0, 150) : null;
        $ttlHours = $expiresHours ?? $this->defaultExpiresHours();

        return $this->repository->create(new UserInvitationRecord(
            code: $this->generateUniqueCode(),
            roles: $cleanRoles,
            unitSlug: $resolvedUnit,
            expiresAt: now()->addHours(max(1, $ttlHours))->toAtomString(),
            label: $resolvedLabel,
            createdBy: $createdBy,
            createdAt: now()->toAtomString(),
        ));
    }

    public function normalizeCode(string $code): string
    {
        return mb_strtoupper(preg_replace('/\s+/', '', trim($code)) ?? '');
    }

    public function findActiveByCode(string $code): ?UserInvitationRecord
    {
        if (! UsimConfig::invitationsEnabled()) {
            return null;
        }

        $normalized = $this->normalizeCode($code);
        if ($normalized === '') {
            return null;
        }

        $record = $this->repository->findByCode($normalized);
        if (! $record instanceof UserInvitationRecord || ! $record->isActive()) {
            return null;
        }

        return $record;
    }

    public function listActive(?string $unitSlug = null): array
    {
        if (! UsimConfig::invitationsEnabled()) {
            return [];
        }

        return $this->repository->listActive($unitSlug);
    }

    public function revokeByCode(string $code): bool
    {
        $normalized = $this->normalizeCode($code);
        if ($normalized === '') {
            return false;
        }

        return $this->repository->deleteUnusedByCode($normalized);
    }

    public function markUsed(UserInvitationRecord $invitation, int|string|null $userId = null): void
    {
        $this->repository->markUsed($invitation->code, $userId);
    }

    public function defaultExpiresHours(): int
    {
        $raw = config('usim.invitations.expires_hours', 48);
        $hours = is_numeric($raw) ? (int) $raw : 48;

        return max(1, min(720, $hours));
    }

    /**
     * @param  list<string>  $roles
     * @return list<string>
     */
    private function sanitizeRoles(array $roles): array
    {
        $clean = array_values(array_unique(array_filter(
            array_map(static fn (string $role): string => trim($role), $roles),
            static fn (string $role): bool => $role !== '',
        )));

        if ($clean !== []) {
            return $clean;
        }

        $defaultRole = config('usim.default_registering_role', 'registered');

        return [is_string($defaultRole) && $defaultRole !== '' ? $defaultRole : 'registered'];
    }

    private function generateUniqueCode(): string
    {
        $alphabet = self::ALPHABET;
        $maxIdx = strlen($alphabet) - 1;

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $part1 = '';
            $part2 = '';
            for ($i = 0; $i < 4; $i++) {
                $part1 .= $alphabet[random_int(0, $maxIdx)];
                $part2 .= $alphabet[random_int(0, $maxIdx)];
            }

            $code = "INV-{$part1}-{$part2}";
            if (! $this->repository->codeExists($code)) {
                return $code;
            }
        }

        return 'INV-'.strtoupper(bin2hex(random_bytes(4)));
    }
}
