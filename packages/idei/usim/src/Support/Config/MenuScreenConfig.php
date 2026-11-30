<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Config;

/**
 * Typed per-Screen override configuration for automatic navigation discovery.
 */
final readonly class MenuScreenConfig
{
    public function __construct(
        public string $screen,
        public ?string $label = null,
        public ?string $icon = null,
        public ?int $order = null,
        public bool $visible = true,
        public bool $modal = false,
        public bool $hasGroupOverride = false,
        public ?string $group = null,
    ) {}

    /**
     * @param  array<mixed, mixed>  $data
     */
    public static function fromArray(string $screen, array $data): self
    {
        $reader = new ConfigReader($data);
        $hasGroupOverride = $reader->hasKey('group');
        $rawGroup = $reader->nonEmptyString('group');

        return new self(
            screen: trim($screen, '\\/'),
            label: $reader->nonEmptyString('label'),
            icon: $reader->nonEmptyString('icon'),
            order: $reader->nullableInt('order'),
            visible: $reader->bool('visible', true),
            modal: $reader->bool('modal', false),
            hasGroupOverride: $hasGroupOverride,
            group: $hasGroupOverride && $rawGroup !== null
                ? NavigationConfig::normalizeFolderPath($rawGroup)
                : null,
        );
    }
}
