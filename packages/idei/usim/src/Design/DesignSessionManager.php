<?php

declare(strict_types=1);

namespace Idei\Usim\Design;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;

/**
 * Manages ephemeral local-only authentication tokens for USIM Layout Studio (`usim:design`).
 */
final class DesignSessionManager
{
    public const COOKIE_NAME = 'usim_design_token';

    public const HEADER_NAME = 'X-USIM-Design-Token';

    private const DEFAULT_TTL_SECONDS = 14400; // 4 hours

    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem,
        private readonly ?string $sessionFilePath = null,
    ) {}

    /**
     * Create (or refresh) an ephemeral local session token.
     */
    public function createToken(int $ttlSeconds = self::DEFAULT_TTL_SECONDS): string
    {
        $token = bin2hex(random_bytes(24));
        $expiresAt = time() + max(60, $ttlSeconds);
        $path = $this->resolveSessionFilePath();

        $this->filesystem->ensureDirectoryExists(dirname($path));
        $payload = json_encode([
            'token_hash' => hash('sha256', $token),
            'created_at' => time(),
            'expires_at' => $expiresAt,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if (is_string($payload)) {
            $this->filesystem->put($path, $payload);
            @chmod($path, 0600);
        }

        return $token;
    }

    /**
     * Validate a raw token against the stored local session file.
     */
    public function isValidToken(?string $token): bool
    {
        if (! is_string($token) || trim($token) === '') {
            return false;
        }

        $session = $this->readSession();
        if ($session === null) {
            return false;
        }

        if ($session['expires_at'] < time()) {
            return false;
        }

        return hash_equals($session['token_hash'], hash('sha256', trim($token)));
    }

    /**
     * Extract candidate token from query parameter, request header, or HttpOnly cookie.
     */
    public function extractTokenFromRequest(Request $request): ?string
    {
        $queryToken = $request->query('token');
        if (is_string($queryToken) && trim($queryToken) !== '') {
            return trim($queryToken);
        }

        $headerToken = $request->header(self::HEADER_NAME);
        if (is_string($headerToken) && trim($headerToken) !== '') {
            return trim($headerToken);
        }

        $cookieToken = $request->cookie(self::COOKIE_NAME);
        if (is_string($cookieToken) && trim($cookieToken) !== '') {
            return trim($cookieToken);
        }

        return null;
    }

    /**
     * Check whether the HTTP request comes from loopback localhost (or unit testing harness).
     */
    public function isLoopbackRequest(Request $request): bool
    {
        if (app()->environment('testing')) {
            return true;
        }

        $ip = $request->ip();
        if (! is_string($ip) || $ip === '') {
            return false;
        }

        return in_array($ip, ['127.0.0.1', '::1', 'localhost'], true)
            || str_starts_with($ip, '172.')
            || str_starts_with($ip, '192.168.')
            || str_starts_with($ip, '10.');
    }

    /**
     * Revoke the active local session token.
     */
    public function revoke(): void
    {
        $path = $this->resolveSessionFilePath();
        if ($this->filesystem->exists($path)) {
            $this->filesystem->delete($path);
        }
    }

    /**
     * @return array{token_hash: string, created_at: int, expires_at: int}|null
     */
    private function readSession(): ?array
    {
        $path = $this->resolveSessionFilePath();
        if (! $this->filesystem->exists($path)) {
            return null;
        }

        $raw = $this->filesystem->get($path);
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return null;
        }

        $hash = $decoded['token_hash'] ?? null;
        $createdAt = $decoded['created_at'] ?? null;
        $expiresAt = $decoded['expires_at'] ?? null;

        if (! is_string($hash) || ! is_int($createdAt) || ! is_int($expiresAt)) {
            return null;
        }

        return [
            'token_hash' => $hash,
            'created_at' => $createdAt,
            'expires_at' => $expiresAt,
        ];
    }

    private function resolveSessionFilePath(): string
    {
        if ($this->sessionFilePath !== null) {
            return $this->sessionFilePath;
        }

        return storage_path('framework/usim-design-session.json');
    }
}
