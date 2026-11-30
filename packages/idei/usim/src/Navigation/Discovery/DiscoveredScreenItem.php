<?php

declare(strict_types=1);

namespace Idei\Usim\Navigation\Discovery;

use Idei\Usim\Screen;

/**
 * Resolved navigation metadata for a single discovered Screen.
 */
final readonly class DiscoveredScreenItem
{
    /**
     * @param  class-string<Screen>  $screenClass
     */
    public function __construct(
        public string $screenClass,
        public string $label,
        public string $icon,
        public int $order,
        public bool $modal,
        public ?string $groupPath,
    ) {}
}
