<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Config;

enum RegistrationMode: string
{
    case LOBBY = 'lobby';
    case DIRECT = 'direct';

    public static function fromMixed(mixed $value, self $default = self::LOBBY): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (! is_string($value)) {
            return $default;
        }

        return self::tryFrom(strtolower(trim($value))) ?? $default;
    }
}
