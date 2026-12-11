<?php

declare(strict_types=1);

namespace Tests\Fixtures\Navigation\Screens;

use Idei\Usim\Components\Container;
use Idei\Usim\Layout\AbstractLayout;

class DummyLayout extends AbstractLayout
{
    public static function checkAccess(): array
    {
        return ['allowed' => true];
    }

    protected function buildBaseUI(Container $container, ...$params): void {}
}
