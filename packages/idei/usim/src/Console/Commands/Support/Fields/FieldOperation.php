<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Fields;

enum FieldOperation: string
{
    case LIST = 'list';
    case ADD = 'add';
    case REMOVE = 'remove';

    public static function tryFromInput(?string $raw): ?self
    {
        if ($raw === null) {
            return null;
        }

        return match (strtolower(trim($raw))) {
            'list', 'ls', 'show' => self::LIST,
            'add', 'create', 'new' => self::ADD,
            'remove', 'rm', 'delete', 'drop' => self::REMOVE,
            default => null,
        };
    }
}
