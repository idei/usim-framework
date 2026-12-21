<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Config;

enum UnitMembershipPolicy: string
{
    case DIRECT = 'direct';
    case INVITATION = 'invitation';

    public static function fromMixed(mixed $value, self $default = self::INVITATION): self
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
