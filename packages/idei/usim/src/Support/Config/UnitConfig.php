<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Config;

final class UnitConfig
{
    /**
     * @param  array<string, array{display_name: string, description: string}>  $defaultTranslations
     */
    public function __construct(
        public private(set) ?string $parent = null,
        public private(set) ?string $type = null,
        public private(set) array $defaultTranslations = [],
        public private(set) ?string $icon = null,
    ) {}

    /**
     * @param  array<mixed, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $reader = new ConfigReader($data);

        /** @var array<string, array{display_name: string, description: string}> $defaultTranslations */
        $defaultTranslations = $reader->array('default_translations');

        return new self(
            parent: $reader->nullableString('parent'),
            type: $reader->nullableString('type'),
            defaultTranslations: $defaultTranslations,
            icon: $reader->nonEmptyString('icon'),
        );
    }
}
