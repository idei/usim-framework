<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Config;

final readonly class UsernameConfig
{
    public const string DEFAULT_PATTERN = '/^[a-z0-9](?:[a-z0-9._-]*[a-z0-9])?$/';

    public function __construct(
        public bool $enabled = false,
        public bool $required = true,
        public bool $allowLogin = true,
        public int $minLength = 3,
        public int $maxLength = 30,
        public string $pattern = self::DEFAULT_PATTERN,
    ) {}

    /**
     * @param  array<mixed, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $reader = new ConfigReader($data);
        $minLength = max(2, $reader->int('min_length', 3));
        $maxLength = max($minLength, min(50, $reader->int('max_length', 30)));
        $pattern = trim($reader->string('pattern', self::DEFAULT_PATTERN));

        return new self(
            enabled: $reader->bool('enabled', false),
            required: $reader->bool('required', true),
            allowLogin: $reader->bool('allow_login', true),
            minLength: $minLength,
            maxLength: $maxLength,
            pattern: $pattern !== '' ? $pattern : self::DEFAULT_PATTERN,
        );
    }
}
