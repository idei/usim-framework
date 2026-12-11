<?php

declare(strict_types=1);

namespace Tests\Fixtures\Navigation\Screens\Catalog;

use Idei\Usim\Components\Container;
use Idei\Usim\Screen;

class CategoryManager extends Screen
{
    public static ?int $menuOrder = 30;
    public static ?string $menuIcon = 'folder';

    public static function getMenuLabel(): string
    {
        return 'Categories';
    }

    public static function checkAccess(): array
    {
        return ['allowed' => true];
    }

    protected function buildBaseUI(Container $container, ...$params): void {}
}
