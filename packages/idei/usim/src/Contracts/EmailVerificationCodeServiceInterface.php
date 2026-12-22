<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts;

/**
 * Contract for short-lived OTP email verification codes used by verifiable USIM inputs.
 */
interface EmailVerificationCodeServiceInterface
{
    /**
     * Send a verification code to the given email address within a scope.
     *
     * @return array{
     *     ok: bool,
     *     error?: string,
     *     resend_available_at?: int,
     *     retry_after?: int,
     *     expires_minutes?: int,
     *     debug_code?: string
     * }
     */
    public function send(string $email, string $scopeKey): array;

    /**
     * Verify a user-submitted code for the given email and scope.
     *
     * @return array{
     *     ok: bool,
     *     error?: string,
     *     remaining_attempts?: int
     * }
     */
    public function verify(string $email, string $code, string $scopeKey): array;

    public function isVerified(string $email, string $scopeKey): bool;

    public function consumeVerification(string $email, string $scopeKey): bool;

    public function clear(string $email, string $scopeKey): void;

    public function codeLength(): int;

    public function expiresMinutes(): int;

    public function resendCooldownSeconds(): int;

    public function maxAttempts(): int;

    public function normalizeEmail(string $email): string;
}
