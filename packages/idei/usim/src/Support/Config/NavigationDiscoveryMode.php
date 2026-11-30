<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Config;

/**
 * Controls how folder-based navigation auto-discovery selects folders.
 */
enum NavigationDiscoveryMode: string
{
    case AUTO = 'auto';
    case ONLY = 'only';

    public static function fromMixed(mixed $value): self
    {
        if (! \is_string($value)) {
            return self::AUTO;
        }

        return self::tryFrom(strtolower(trim($value))) ?? self::AUTO;
    }
}
