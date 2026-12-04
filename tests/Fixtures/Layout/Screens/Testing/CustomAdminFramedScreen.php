<?php

declare(strict_types=1);

namespace Tests\Fixtures\Layout\Screens\Testing;

use Idei\Usim\Components\Container;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Screen;
use Idei\Usim\UI;
use Tests\Fixtures\Layout\Screens\Admin\AdminMenu;

class CustomAdminFramedScreen extends Screen
{
    public static Visibility $visibility = Visibility::PUBLIC;

    public static ?string $menuScreen = AdminMenu::class;

    protected function buildBaseUI(Container $container, mixed ...$params): void
    {
        $container->add(UI::label('admin_screen_title')->text('Admin Screen Content'));
    }
}
