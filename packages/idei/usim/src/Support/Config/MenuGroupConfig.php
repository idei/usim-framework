<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Config;

/**
 * Typed configuration for a folder-based navigation group (dropdown / left_panel submenu).
 */
final readonly class MenuGroupConfig
{
    /**
     * @param  list<string>  $itemsOrder
     */
    public function __construct(
        public string $folder,
        public ?string $label = null,
        public ?string $icon = null,
        public int $order = NavigationConfig::DEFAULT_ORDER,
        public bool $enabled = true,
        public bool $flatten = false,
        public ?bool $collapseSingle = null,
        public array $itemsOrder = [],
    ) {}

    /**
     * @param  array<mixed, mixed>  $data
     */
    public static function fromArray(string $folder, array $data): self
    {
        $reader = new ConfigReader($data);

        return new self(
            folder: NavigationConfig::normalizeFolderPath($folder),
            label: $reader->nonEmptyString('label'),
            icon: $reader->nonEmptyString('icon'),
            order: $reader->int('order', NavigationConfig::DEFAULT_ORDER),
            enabled: $reader->bool('enabled', true),
            flatten: $reader->bool('flatten', false),
            collapseSingle: $reader->nullableBool('collapse_single'),
            itemsOrder: $reader->stringList('items_order'),
        );
    }
}
