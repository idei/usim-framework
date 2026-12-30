<?php

declare(strict_types=1);

namespace Idei\Usim\Enums;

/**
 * Device display orientation reported by the client.
 */
enum Orientation: string
{
    case PORTRAIT = 'portrait';
    case LANDSCAPE = 'landscape';
}
