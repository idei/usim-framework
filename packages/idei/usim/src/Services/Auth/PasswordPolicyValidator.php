<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Auth;

use Closure;
use Idei\Usim\Support\Config\PasswordPolicyConfig;
use Idei\Usim\Support\UsimConfig;

/**
 * Centralized password policy validator and dynamic help-text generator
 * driven by `config('usim.identity.password')`.
 */
final class PasswordPolicyValidator
{
    public static function validate(string $password, ?PasswordPolicyConfig $config = null): ?string
    {
        $policy = $config ?? UsimConfig::identity()->password;
        $length = mb_strlen($password);

        if ($length < $policy->minLength) {
            return self::translateOrFallback(
                'usim::auth.password.min_length',
                "The password must be at least {$policy->minLength} characters.",
                ['min' => $policy->minLength],
            );
        }

        if ($length > $policy->maxLength) {
            return self::translateOrFallback(
                'usim::auth.password.max_length',
                "The password may not exceed {$policy->maxLength} characters.",
                ['max' => $policy->maxLength],
            );
        }

        if (! $policy->allowSpaces && preg_match('/\s/u', $password) === 1) {
            return self::translateOrFallback(
                'usim::auth.password.no_spaces',
                'The password cannot contain spaces.',
            );
        }

        if ($policy->requireUppercase && preg_match('/\p{Lu}/u', $password) !== 1) {
            return self::translateOrFallback(
                'usim::auth.password.require_uppercase',
                'The password must contain at least one uppercase letter.',
            );
        }

        if ($policy->requireLowercase && preg_match('/\p{Ll}/u', $password) !== 1) {
            return self::translateOrFallback(
                'usim::auth.password.require_lowercase',
                'The password must contain at least one lowercase letter.',
            );
        }

        if ($policy->requireNumbers && preg_match('/\d/', $password) !== 1) {
            return self::translateOrFallback(
                'usim::auth.password.require_numbers',
                'The password must contain at least one number.',
            );
        }

        if ($policy->requireSymbols && preg_match('/[^\p{L}\p{N}\s]/u', $password) !== 1) {
            return self::translateOrFallback(
                'usim::auth.password.require_symbols',
                'The password must contain at least one symbol.',
            );
        }

        if ($policy->pattern !== null && @preg_match($policy->pattern, $password) !== 1) {
            return self::translateOrFallback(
                'usim::auth.password.invalid_format',
                'The password format does not meet the configured security requirements.',
            );
        }

        return null;
    }

    /**
     * Build a concise, human-readable help text describing the active minimum password requirements.
     */
    public static function helpText(?PasswordPolicyConfig $config = null): string
    {
        $policy = $config ?? UsimConfig::identity()->password;
        $parts = [
            self::translateOrFallback(
                'usim::auth.password.help.min_length',
                "At least {$policy->minLength} characters",
                ['min' => $policy->minLength],
            ),
        ];

        if ($policy->requireUppercase) {
            $parts[] = self::translateOrFallback('usim::auth.password.help.uppercase', 'an uppercase letter');
        }
        if ($policy->requireLowercase) {
            $parts[] = self::translateOrFallback('usim::auth.password.help.lowercase', 'a lowercase letter');
        }
        if ($policy->requireNumbers) {
            $parts[] = self::translateOrFallback('usim::auth.password.help.numbers', 'a number');
        }
        if ($policy->requireSymbols) {
            $parts[] = self::translateOrFallback('usim::auth.password.help.symbols', 'a symbol');
        }
        if (! $policy->allowSpaces) {
            $parts[] = self::translateOrFallback('usim::auth.password.help.no_spaces', 'no spaces');
        }

        return implode(' · ', $parts).'.';
    }

    /**
     * Build structured client-side live validation rules + localized labels for `Input::passwordPolicy()`.
     *
     * @return array{
     *     min_length: int,
     *     max_length: int,
     *     require_uppercase: bool,
     *     require_lowercase: bool,
     *     require_numbers: bool,
     *     require_symbols: bool,
     *     allow_spaces: bool,
     *     pattern: ?string,
     *     labels: array{
     *         min_length: string,
     *         max_length: string,
     *         uppercase: string,
     *         lowercase: string,
     *         numbers: string,
     *         symbols: string,
     *         no_spaces: string,
     *         pattern: string
     *     }
     * }
     */
    public static function clientRules(?PasswordPolicyConfig $config = null): array
    {
        $policy = $config ?? UsimConfig::identity()->password;

        return [
            'min_length' => $policy->minLength,
            'max_length' => $policy->maxLength,
            'require_uppercase' => $policy->requireUppercase,
            'require_lowercase' => $policy->requireLowercase,
            'require_numbers' => $policy->requireNumbers,
            'require_symbols' => $policy->requireSymbols,
            'allow_spaces' => $policy->allowSpaces,
            'pattern' => self::stripPhpRegexDelimiters($policy->pattern),
            'labels' => [
                'min_length' => self::translateOrFallback(
                    'usim::auth.password.help.min_length',
                    "At least {$policy->minLength} characters",
                    ['min' => $policy->minLength],
                ),
                'max_length' => self::translateOrFallback(
                    'usim::auth.password.max_length',
                    "Max {$policy->maxLength} characters",
                    ['max' => $policy->maxLength],
                ),
                'uppercase' => self::translateOrFallback('usim::auth.password.help.uppercase', 'At least one uppercase letter'),
                'lowercase' => self::translateOrFallback('usim::auth.password.help.lowercase', 'At least one lowercase letter'),
                'numbers' => self::translateOrFallback('usim::auth.password.help.numbers', 'At least one number'),
                'symbols' => self::translateOrFallback('usim::auth.password.help.symbols', 'At least one symbol'),
                'no_spaces' => self::translateOrFallback('usim::auth.password.help.no_spaces', 'No spaces'),
                'pattern' => self::translateOrFallback('usim::auth.password.invalid_format', 'Required format'),
            ],
        ];
    }

    public static function stripPhpRegexDelimiters(?string $pattern): ?string
    {
        if ($pattern === null || trim($pattern) === '') {
            return null;
        }

        $trimmed = trim($pattern);
        $delimiter = $trimmed[0];
        $lastPos = strrpos($trimmed, $delimiter);

        if ($lastPos !== false && $lastPos > 0) {
            return substr($trimmed, 1, $lastPos - 1);
        }

        return $trimmed;
    }

    /**
     * Build Laravel Validator rules for a password field honoring the configured policy.
     *
     * @return list<mixed>
     */
    public static function laravelRules(bool $confirmed = true, ?PasswordPolicyConfig $config = null): array
    {
        $policy = $config ?? UsimConfig::identity()->password;
        $rules = [
            'required',
            'string',
            static function (string $attribute, mixed $value, Closure $fail) use ($policy): void {
                if (! is_string($value)) {
                    $fail(self::translateOrFallback('usim::auth.password.invalid_format', 'Invalid password.'));

                    return;
                }

                $error = self::validate($value, $policy);
                if ($error !== null) {
                    $fail($error);
                }
            },
        ];

        if ($confirmed) {
            $rules[] = 'confirmed';
        }

        return $rules;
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
