<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Auth;

use Idei\Usim\Contracts\Repositories\UsernameReservationRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Contracts\UsernameAvailabilityServiceInterface;
use Idei\Usim\Support\UsimConfig;

/**
 * Atomic availability checker and temporary reservation manager for `@username` handles.
 */
final class UsernameAvailabilityService implements UsernameAvailabilityServiceInterface
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly UsernameReservationRepositoryInterface $reservations,
    ) {}

    public function checkAndReserve(
        string $rawUsername,
        string $ownerKey,
        int|string|null $ignoreUserId = null,
        bool $allowReserved = false,
    ): array {
        $config = UsimConfig::identity()->username;
        $formatError = UsernameNormalizer::validate($rawUsername, $config, allowReserved: $allowReserved);
        if ($formatError !== null) {
            return [
                'ok' => false,
                'error' => $formatError,
            ];
        }

        $normalized = UsernameNormalizer::normalize($rawUsername);
        if ($normalized === null) {
            return [
                'ok' => false,
                'error' => $this->translateOrFallback(
                    'usim.component.input.username_verification.errors.required',
                    'The username field is required.',
                ),
            ];
        }

        $expiresAt = now()->addMinutes($config->reservationTtlMinutes);
        $reserved = $this->reservations->reserve($normalized, $ownerKey, $expiresAt);
        if (! $reserved) {
            return [
                'ok' => false,
                'error' => $this->translateOrFallback(
                    'usim.component.input.username_verification.errors.reserved_by_other',
                    'This username is currently being registered by another user. Please choose another one.',
                ),
            ];
        }

        // Check persisted users while holding the atomic lock to prevent check-then-insert races.
        if ($this->users->usernameExists($normalized, $ignoreUserId)) {
            $this->reservations->releaseForOwner($ownerKey, $normalized);

            return [
                'ok' => false,
                'error' => $this->translateOrFallback(
                    'usim.component.input.username_verification.errors.taken',
                    'This username is already taken.',
                ),
            ];
        }

        return [
            'ok' => true,
            'username' => $normalized,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    public function isReservedByOwner(string $rawUsername, string $ownerKey): bool
    {
        $normalized = UsernameNormalizer::normalize($rawUsername);
        if ($normalized === null) {
            return false;
        }

        return $this->reservations->isReservedByOwner($normalized, $ownerKey);
    }

    public function release(string $ownerKey, ?string $rawUsername = null): void
    {
        $normalized = $rawUsername !== null ? UsernameNormalizer::normalize($rawUsername) : null;
        $this->reservations->releaseForOwner($ownerKey, $normalized);
    }

    public function consume(string $rawUsername, string $ownerKey): bool
    {
        $normalized = UsernameNormalizer::normalize($rawUsername);
        if ($normalized === null) {
            return false;
        }

        return $this->reservations->consume($normalized, $ownerKey);
    }

    private function translateOrFallback(string $key, string $fallback): string
    {
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? $translated : $fallback;
    }
}
