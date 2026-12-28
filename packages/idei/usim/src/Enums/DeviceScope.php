<?php

declare(strict_types=1);

namespace Idei\Usim\Enums;

/**
 * Ownership and identity scope of a registered device.
 */
enum DeviceScope: string
{
    case INSTITUTIONAL = 'institutional';
    case PERSONAL = 'personal';

    public static function fromMixed(mixed $raw): self
    {
        if ($raw instanceof self) {
            return $raw;
        }

        if (! is_string($raw)) {
            return self::INSTITUTIONAL;
        }

        return match (strtolower(trim($raw))) {
            'personal', 'user', 'human' => self::PERSONAL,
            default => self::INSTITUTIONAL,
        };
    }
}
