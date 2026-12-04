<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs\Persistence;

/**
 * Immutable ORM-agnostic Aggregate Root for a translation key and its localized values.
 */
final readonly class TranslationKeyRecord
{
    /**
     * @param  array<string, TranslationValueRecord>  $values  Indexed by language code
     */
    public function __construct(
        public string $key,
        public ?string $group = null,
        public bool $isActive = true,
        public array $values = [],
        public int|string|null $id = null,
    ) {}

    public function valueFor(string $languageCode): ?TranslationValueRecord
    {
        return $this->values[$languageCode] ?? null;
    }

    public static function inferGroup(string $key): ?string
    {
        $segments = array_values(array_filter(
            explode('.', trim($key)),
            static fn (string $segment): bool => $segment !== ''
        ));

        if (count($segments) < 2) {
            return null;
        }

        array_pop($segments);

        return implode('.', $segments);
    }
}
