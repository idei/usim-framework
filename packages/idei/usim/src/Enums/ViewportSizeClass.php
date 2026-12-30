<?php

declare(strict_types=1);

namespace Idei\Usim\Enums;

/**
 * Discrete viewport size class modeled after Material 3 Window Size Classes.
 *
 * Used for both horizontal (`width_class`: compact < 600dp, medium 600-840dp, expanded > 840dp)
 * and vertical (`height_class`: compact < 480dp, medium 480-900dp, expanded > 900dp) axes.
 */
enum ViewportSizeClass: string
{
    case COMPACT = 'compact';
    case MEDIUM = 'medium';
    case EXPANDED = 'expanded';
}
