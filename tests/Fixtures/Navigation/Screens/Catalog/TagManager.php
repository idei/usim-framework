<?php

declare(strict_types=1);

namespace Tests\Fixtures\Navigation\Screens\Catalog;

use Idei\Usim\Components\Container;
use Idei\Usim\Screen;

class TagManager extends Screen
{
    public static bool $allowAccess = false;

    public static function getMenuLabel(): string
    {
        return 'Tags';
    }

    public static function getMenuIcon(): ?string
    {
        return 'screens.catalog.tag_manager.icon';
    }

    public static function checkAccess(): array
    {
        return ['allowed' => self::$allowAccess];
    }

    protected function buildBaseUI(Container $container, ...$params): void {}
}
