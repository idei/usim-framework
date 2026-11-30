<?php

declare(strict_types=1);

namespace Idei\Usim\Navigation\Discovery;

/**
 * Unified sortable entry representing either a Screen item or a folder menu group.
 */
final readonly class DiscoveredNavigationEntry
{
    private function __construct(
        public int $order,
        public string $sortLabel,
        public ?DiscoveredScreenItem $item = null,
        public ?DiscoveredMenuGroup $group = null,
    ) {}

    public static function forItem(DiscoveredScreenItem $item, ?int $orderOverride = null): self
    {
        return new self(
            order: $orderOverride ?? $item->order,
            sortLabel: $item->label,
            item: $item,
        );
    }

    public static function forGroup(DiscoveredMenuGroup $group): self
    {
        return new self(
            order: $group->order,
            sortLabel: $group->label,
            group: $group,
        );
    }
}
