<?php

declare(strict_types=1);

namespace Tests\Fixtures\Navigation\Screens;

use Idei\Usim\Components\Container;
use Idei\Usim\Screen;

class About extends Screen
{
    public static function getMenuLabel(): string
    {
        return 'About';
    }

    public static function getMenuIcon(): ?string
    {
        return '';
    }

    public static function checkAccess(): array
    {
        return ['allowed' => true];
    }

    protected function buildBaseUI(Container $container, ...$params): void {}
}
