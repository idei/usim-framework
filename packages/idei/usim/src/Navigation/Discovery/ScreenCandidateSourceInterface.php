<?php

declare(strict_types=1);

namespace Idei\Usim\Navigation\Discovery;

use Idei\Usim\Screen;
use Idei\Usim\Support\UsimConfig;

/**
 * Provides candidate Screen classes for navigation auto-discovery.
 */
interface ScreenCandidateSourceInterface
{
    /**
     * @return list<class-string<Screen>>
     */
    public function discover(UsimConfig $usimConfig): array;
}
