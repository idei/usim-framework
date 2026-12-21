<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Config;

final readonly class UsernameConfig
{
    public const string DEFAULT_PATTERN = '/^[a-z0-9][a-z0-9_]*$/';

    public function __construct(
        public bool $enabled = false,
        public bool $required = true,
        public bool $allowLogin = true,
        public int $minLength = 8,
        public int $maxLength = 30,
        public string $pattern = self::DEFAULT_PATTERN,
        public int $reservationTtlMinutes = 15,
    ) {}

    /**
     * @param  array<mixed, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $reader = new ConfigReader($data);
        $minLength = max(2, $reader->int('min_length', 8));
        $maxLength = max($minLength, min(50, $reader->int('max_length', 30)));
        $pattern = trim($reader->string('pattern', self::DEFAULT_PATTERN));
        $ttlMinutes = max(1, min(120, $reader->int('reservation_ttl_minutes', 15)));

        return new self(
            enabled: $reader->bool('enabled', false),
            required: $reader->bool('required', true),
            allowLogin: $reader->bool('allow_login', true),
            minLength: $minLength,
            maxLength: $maxLength,
            pattern: $pattern !== '' ? $pattern : self::DEFAULT_PATTERN,
            reservationTtlMinutes: $ttlMinutes,
        );
    }
}
