<?php

declare(strict_types=1);

namespace Idei\Usim\Navigation\Discovery;

/**
 * Resolved folder-based menu group containing one or more visible navigation entries.
 */
final readonly class DiscoveredMenuGroup
{
    /**
     * @param  list<DiscoveredNavigationEntry>  $children
     */
    public function __construct(
        public string $key,
        public string $folderPath,
        public string $label,
        public string $icon,
        public int $order,
        public array $children,
    ) {}
}
