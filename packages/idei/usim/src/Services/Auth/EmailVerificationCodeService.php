<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Auth;

use Idei\Usim\Contracts\EmailVerificationCodeServiceInterface;
use Idei\Usim\Mail\EmailVerificationCodeMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Cache-backed implementation of EmailVerificationCodeServiceInterface.
 *
 * Stores hashed OTP challenges, resend cooldowns, attempt counts, and single-use
 * verification proofs in Laravel's Cache store with automatic expiration.
 */
class EmailVerificationCodeService implements EmailVerificationCodeServiceInterface
{
    private const OTP_PREFIX = 'usim:email_verification:otp:';

    private const COOLDOWN_PREFIX = 'usim:email_verification:cooldown:';

    private const VERIFIED_PREFIX = 'usim:email_verification:verified:';

    public function send(string $email, string $scopeKey): array
    {
        $normalized = $this->normalizeEmail($email);
        if (! $this->isValidEmail($normalized)) {
            return $this->errorResult(t('usim.component.input.verification.errors.invalid_email'));
        }

        $hash = $this->keyHash($scopeKey, $normalized);
        $cooldownError = $this->checkActiveCooldown($hash);
        if ($cooldownError !== null) {
            return $cooldownError;
        }

        $code = $this->generateNumericCode($this->codeLength());
        $expiresMinutes = $this->expiresMinutes();
        $resendAvailableAt = $this->storeChallenge($hash, $normalized, $code, $expiresMinutes);

        if (! $this->deliverCodeMail($normalized, $code, $expiresMinutes)) {
            Cache::forget(self::OTP_PREFIX.$hash);
            Cache::forget(self::COOLDOWN_PREFIX.$hash);

            return $this->errorResult(t('usim.component.input.verification.errors.send_failed'));
        }

        $this->logLocalDebugCode($normalized, $code, $expiresMinutes);

        $response = [
            'ok' => true,
            'resend_available_at' => $resendAvailableAt,
            'expires_minutes' => $expiresMinutes,
        ];

        if (! app()->isProduction()) {
            $response['debug_code'] = $code;
        }

        return $response;
    }

    public function verify(string $email, string $code, string $scopeKey): array
    {
        $normalized = $this->normalizeEmail($email);
        $cleanCode = preg_replace('/\s+/', '', trim($code)) ?? '';

        if (! $this->isValidEmail($normalized)) {
            return $this->errorResult(t('usim.component.input.verification.errors.invalid_email'));
        }

        if ($cleanCode === '') {
            return $this->errorResult(t('usim.component.input.verification.errors.code_required'));
        }

        $hash = $this->keyHash($scopeKey, $normalized);
        $record = $this->readActiveChallenge($hash);
        if ($record === null) {
            return $this->errorResult(t('usim.component.input.verification.errors.code_expired'));
        }

        if ($record['attempts'] >= $this->maxAttempts()) {
            Cache::forget(self::OTP_PREFIX.$hash);

            return [
                'ok' => false,
                'error' => t('usim.component.input.verification.errors.too_many_attempts'),
                'remaining_attempts' => 0,
            ];
        }

        if (! Hash::check($cleanCode, $record['code_hash'])) {
            return $this->recordFailedAttempt($hash, $record);
        }

        $this->storeVerifiedProof($hash, $normalized);

        return ['ok' => true];
    }

    public function isVerified(string $email, string $scopeKey): bool
    {
        $normalized = $this->normalizeEmail($email);
        if ($normalized === '') {
            return false;
        }

        $record = Cache::get(self::VERIFIED_PREFIX.$this->keyHash($scopeKey, $normalized));

        return is_array($record) && ($record['email'] ?? null) === $normalized;
    }

    public function consumeVerification(string $email, string $scopeKey): bool
    {
        $normalized = $this->normalizeEmail($email);
        if ($normalized === '') {
            return false;
        }

        $key = self::VERIFIED_PREFIX.$this->keyHash($scopeKey, $normalized);
        $record = Cache::get($key);

        if (! is_array($record) || ($record['email'] ?? null) !== $normalized) {
            return false;
        }

        Cache::forget($key);

        return true;
    }

    public function clear(string $email, string $scopeKey): void
    {
        $normalized = $this->normalizeEmail($email);
        if ($normalized === '') {
            return;
        }

        $hash = $this->keyHash($scopeKey, $normalized);
        Cache::forget(self::OTP_PREFIX.$hash);
        Cache::forget(self::VERIFIED_PREFIX.$hash);
    }

    public function codeLength(): int
    {
        return $this->boundedIntConfig('usim.email_verification.code_length', 6, 4, 10);
    }

    public function expiresMinutes(): int
    {
        return $this->boundedIntConfig('usim.email_verification.expires_minutes', 10, 1, 120);
    }

    public function resendCooldownSeconds(): int
    {
        return $this->boundedIntConfig('usim.email_verification.resend_cooldown_seconds', 60, 5, 600);
    }

    public function maxAttempts(): int
    {
        return $this->boundedIntConfig('usim.email_verification.max_attempts', 5, 1, 20);
    }

    public function verifiedTtlMinutes(): int
    {
        return $this->boundedIntConfig('usim.email_verification.verified_ttl_minutes', 30, 5, 180);
    }

    public function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private function isValidEmail(string $normalizedEmail): bool
    {
        return $normalizedEmail !== '' && filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * @return array{ok: false, error: string, retry_after: int, resend_available_at: int}|null
     */
    private function checkActiveCooldown(string $hash): ?array
    {
        $now = now()->getTimestamp();
        $cooldownUntil = Cache::get(self::COOLDOWN_PREFIX.$hash);

        if (! is_int($cooldownUntil) || $cooldownUntil <= $now) {
            return null;
        }

        $retryAfter = $cooldownUntil - $now;

        return [
            'ok' => false,
            'error' => t('usim.component.input.verification.errors.cooldown', ['seconds' => $retryAfter]),
            'retry_after' => $retryAfter,
            'resend_available_at' => $cooldownUntil,
        ];
    }

    private function storeChallenge(string $hash, string $normalizedEmail, string $code, int $expiresMinutes): int
    {
        $now = now()->getTimestamp();
        $cooldownSeconds = $this->resendCooldownSeconds();
        $expiresAt = now()->addMinutes($expiresMinutes);
        $resendAvailableAt = $now + $cooldownSeconds;

        Cache::put(
            self::OTP_PREFIX.$hash,
            [
                'email' => $normalizedEmail,
                'code_hash' => Hash::make($code),
                'attempts' => 0,
                'expires_at' => $expiresAt->getTimestamp(),
            ],
            $expiresAt
        );

        Cache::put(
            self::COOLDOWN_PREFIX.$hash,
            $resendAvailableAt,
            now()->addSeconds($cooldownSeconds)
        );

        Cache::forget(self::VERIFIED_PREFIX.$hash);

        return $resendAvailableAt;
    }

    private function deliverCodeMail(string $normalizedEmail, string $code, int $expiresMinutes): bool
    {
        try {
            Mail::to($normalizedEmail)->send(new EmailVerificationCodeMail($code, $expiresMinutes));

            return true;
        } catch (\Throwable $e) {
            Log::error('Failed to send email verification code', [
                'email' => $normalizedEmail,
                'exception' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function logLocalDebugCode(string $normalizedEmail, string $code, int $expiresMinutes): void
    {
        if (config('app.env') !== 'local') {
            return;
        }

        Log::info('[USIM Email Verification] Code generated for local development', [
            'email' => $normalizedEmail,
            'code' => $code,
            'expires_minutes' => $expiresMinutes,
        ]);
    }

    /**
     * @return array{email: string, code_hash: string, attempts: int, expires_at: int}|null
     */
    private function readActiveChallenge(string $hash): ?array
    {
        $record = Cache::get(self::OTP_PREFIX.$hash);
        if (! is_array($record) || ! isset($record['code_hash']) || ! is_string($record['code_hash'])) {
            return null;
        }

        $expiresAtTs = isset($record['expires_at']) && is_int($record['expires_at'])
            ? $record['expires_at']
            : 0;

        if ($expiresAtTs > 0 && $expiresAtTs < now()->getTimestamp()) {
            Cache::forget(self::OTP_PREFIX.$hash);

            return null;
        }

        return [
            'email' => isset($record['email']) && is_string($record['email']) ? $record['email'] : '',
            'code_hash' => $record['code_hash'],
            'attempts' => isset($record['attempts']) && is_int($record['attempts']) ? $record['attempts'] : 0,
            'expires_at' => $expiresAtTs,
        ];
    }

    /**
     * @param  array{email: string, code_hash: string, attempts: int, expires_at: int}  $record
     * @return array{ok: false, error: string, remaining_attempts: int}
     */
    private function recordFailedAttempt(string $hash, array $record): array
    {
        $attempts = $record['attempts'] + 1;
        $remaining = max(0, $this->maxAttempts() - $attempts);

        if ($remaining <= 0) {
            Cache::forget(self::OTP_PREFIX.$hash);

            return [
                'ok' => false,
                'error' => t('usim.component.input.verification.errors.too_many_attempts'),
                'remaining_attempts' => 0,
            ];
        }

        $record['attempts'] = $attempts;
        $ttlSeconds = max(60, $record['expires_at'] - now()->getTimestamp());
        Cache::put(self::OTP_PREFIX.$hash, $record, now()->addSeconds($ttlSeconds));

        return [
            'ok' => false,
            'error' => t('usim.component.input.verification.errors.code_invalid', ['remaining' => $remaining]),
            'remaining_attempts' => $remaining,
        ];
    }

    private function storeVerifiedProof(string $hash, string $normalizedEmail): void
    {
        Cache::forget(self::OTP_PREFIX.$hash);
        Cache::forget(self::COOLDOWN_PREFIX.$hash);

        Cache::put(
            self::VERIFIED_PREFIX.$hash,
            [
                'email' => $normalizedEmail,
                'verified_at' => now()->getTimestamp(),
            ],
            now()->addMinutes($this->verifiedTtlMinutes())
        );
    }

    /**
     * @return array{ok: false, error: string}
     */
    private function errorResult(string $message): array
    {
        return [
            'ok' => false,
            'error' => $message,
        ];
    }

    private function boundedIntConfig(string $key, int $default, int $min, int $max): int
    {
        $raw = config($key, $default);
        $value = is_numeric($raw) ? (int) $raw : $default;

        return max($min, min($max, $value));
    }

    private function generateNumericCode(int $length): string
    {
        $max = (10 ** $length) - 1;

        return str_pad((string) random_int(0, $max), $length, '0', STR_PAD_LEFT);
    }

    private function keyHash(string $scopeKey, string $normalizedEmail): string
    {
        return hash('sha256', $scopeKey.'|'.$normalizedEmail);
    }
}
