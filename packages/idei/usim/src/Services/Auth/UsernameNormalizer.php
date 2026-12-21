<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Auth;

use Idei\Usim\Support\Config\UsernameConfig;
use Idei\Usim\Support\UsimConfig;

/**
 * Pure domain normalizer and validator for lowercase `@username` handles.
 */
final class UsernameNormalizer
{
    /** @var list<string> */
    private const array RESERVED_HANDLES = [
        'admin',
        'administrator',
        'api',
        'auth',
        'guest',
        'lobby',
        'main',
        'null',
        'root',
        'system',
        'undefined',
        'usim',
    ];

    public static function normalize(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $cleaned = mb_strtolower(ltrim(trim($raw), '@'));

        return $cleaned !== '' ? $cleaned : null;
    }

    public static function formatHandle(?string $username): ?string
    {
        $normalized = self::normalize($username);

        return $normalized !== null ? '@'.$normalized : null;
    }

    public static function validate(
        ?string $raw,
        ?UsernameConfig $config = null,
        bool $allowReserved = false,
    ): ?string {
        $effective = $config ?? UsimConfig::identity()->username;
        if (! $effective->enabled) {
            return null;
        }

        if ($raw !== null && preg_match('/\s/u', $raw) === 1) {
            return self::translateOrFallback(
                'usim::auth.username.no_spaces',
                'The username cannot contain spaces.',
            );
        }

        $normalized = self::normalize($raw);
        if ($normalized === null) {
            return $effective->required
                ? self::translateOrFallback('usim::auth.username.required', 'The username field is required.')
                : null;
        }

        // Reserved system root account is always permitted when allowReserved=true even if shorter than minLength.
        if ($allowReserved && $normalized === 'root') {
            return null;
        }

        if (str_starts_with($normalized, '_')) {
            return self::translateOrFallback(
                'usim::auth.username.no_leading_underscore',
                'The username cannot start with an underscore (_).',
            );
        }

        $length = mb_strlen($normalized);
        if ($length < $effective->minLength || $length > $effective->maxLength) {
            return self::translateOrFallback(
                'usim::auth.username.length',
                "The username must be between {$effective->minLength} and {$effective->maxLength} characters.",
                ['min' => $effective->minLength, 'max' => $effective->maxLength],
            );
        }

        if (@preg_match($effective->pattern, $normalized) !== 1) {
            return self::translateOrFallback(
                'usim::auth.username.invalid_format',
                'The username may only contain lowercase letters, numbers, and underscores (_), without special characters or spaces.',
            );
        }

        if (! $allowReserved && in_array($normalized, self::RESERVED_HANDLES, true)) {
            return self::translateOrFallback(
                'usim::auth.username.reserved',
                'This username is reserved.',
            );
        }

        return null;
    }

    /**
     * @param  array<string, int|string>  $replace
     */
    private static function translateOrFallback(string $key, string $fallback, array $replace = []): string
    {
        $translated = __($key, $replace);

        return is_string($translated) && $translated !== '' && $translated !== $key
            ? $translated
            : $fallback;
    }
}
