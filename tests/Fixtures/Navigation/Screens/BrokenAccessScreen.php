<?php

declare(strict_types=1);

namespace Tests\Fixtures\Navigation\Screens;

use Idei\Usim\Components\Container;
use Idei\Usim\Screen;

class BrokenAccessScreen extends Screen
{
    public static function checkAccess(): array
    {
        throw new \RuntimeException('Auth service unavailable');
    }

    protected function buildBaseUI(Container $container, ...$params): void {}
}
