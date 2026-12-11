<?php

declare(strict_types=1);

namespace Tests\Fixtures\Navigation\Screens\Catalog\Pricing;

use Idei\Usim\Components\Container;
use Idei\Usim\Screen;

class DiscountManager extends Screen
{
    public static function getMenuLabel(): string
    {
        return 'Discounts';
    }

    public static function getMenuIcon(): ?string
    {
        return '🏷️';
    }

    public static function checkAccess(): array
    {
        return ['allowed' => true];
    }

    protected function buildBaseUI(Container $container, ...$params): void {}
}
