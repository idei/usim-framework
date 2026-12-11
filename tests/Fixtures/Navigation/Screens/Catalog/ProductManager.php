<?php

declare(strict_types=1);

namespace Tests\Fixtures\Navigation\Screens\Catalog;

use Idei\Usim\Components\Container;
use Idei\Usim\Screen;

class ProductManager extends Screen
{
    public static ?string $menuIcon = '🛍️';

    public static function getMenuLabel(): string
    {
        return 'Products';
    }

    public static function checkAccess(): array
    {
        return ['allowed' => true];
    }

    protected function buildBaseUI(Container $container, ...$params): void {}
}
