<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Config;

/**
 * Typed declarative password format policy loaded from `config('usim.identity.password')`.
 */
final readonly class PasswordPolicyConfig
{
    public function __construct(
        public int $minLength = 8,
        public int $maxLength = 128,
        public bool $requireUppercase = false,
        public bool $requireLowercase = false,
        public bool $requireNumbers = false,
        public bool $requireSymbols = false,
        public bool $allowSpaces = true,
        public ?string $pattern = null,
    ) {}

    /**
     * @param  array<mixed, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $reader = new ConfigReader($data);
        $minLength = max(4, $reader->int('min_length', 8));
        $maxLength = max($minLength, min(255, $reader->int('max_length', 128)));
        $rawPattern = $reader->nullableString('pattern');
        $pattern = $rawPattern !== null && trim($rawPattern) !== '' ? trim($rawPattern) : null;

        return new self(
            minLength: $minLength,
            maxLength: $maxLength,
            requireUppercase: $reader->bool('require_uppercase', false),
            requireLowercase: $reader->bool('require_lowercase', false),
            requireNumbers: $reader->bool('require_numbers', false),
            requireSymbols: $reader->bool('require_symbols', false),
            allowSpaces: $reader->bool('allow_spaces', true),
            pattern: $pattern,
        );
    }
}
