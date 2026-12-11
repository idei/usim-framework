<?php

declare(strict_types=1);

namespace Tests\Fixtures\Navigation\Screens\Admin;

use Idei\Usim\Components\Container;
use Idei\Usim\Screen;

class SecretConsole extends Screen
{
    public static bool $allowAccess = false;

    public static function getMenuLabel(): string
    {
        return 'Secret Console';
    }

    public static function checkAccess(): array
    {
        return ['allowed' => self::$allowAccess];
    }

    protected function buildBaseUI(Container $container, ...$params): void {}
}
