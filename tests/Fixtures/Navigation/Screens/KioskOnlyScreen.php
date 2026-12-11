<?php

declare(strict_types=1);

namespace Tests\Fixtures\Navigation\Screens;

use Idei\Usim\Components\Container;
use Idei\Usim\Screen;

class KioskOnlyScreen extends Screen
{
    public static ?string $layout = null;

    public static function checkAccess(): array
    {
        return ['allowed' => true];
    }

    protected function buildBaseUI(Container $container, ...$params): void {}
}
