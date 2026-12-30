<?php

declare(strict_types=1);

namespace Idei\Usim\Enums;

/**
 * Primary pointer/input modality reported by the client.
 */
enum InputMode: string
{
    case POINTER = 'pointer';
    case TOUCH = 'touch';
    case GAMEPAD = 'gamepad';
    case XR_CONTROLLER = 'xr_controller';
}
