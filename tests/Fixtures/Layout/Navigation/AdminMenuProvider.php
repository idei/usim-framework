<?php

declare(strict_types=1);

namespace Tests\Fixtures\Layout\Navigation;

use Idei\Usim\Navigation\Contracts\MenuProviderInterface;
use Idei\Usim\Navigation\MenuBuilder;
use Idei\Usim\Screens\Admin\DevicesManager;
use Idei\Usim\Screens\Admin\LanguagesManager;
use Idei\Usim\Screens\Admin\RolesManager;
use Idei\Usim\Screens\Admin\TranslateManager;
use Idei\Usim\Screens\Admin\UnitsManager;
use Idei\Usim\Screens\Admin\UsersManager;

class AdminMenuProvider implements MenuProviderInterface
{
    public function build(MenuBuilder $menu): void
    {
        $menu->link(t('screens.menu.items.home'), '/', '🏠');
        $menu->screenShow(UsersManager::class);
        $menu->screenShow(DevicesManager::class);
        $menu->screenShow(RolesManager::class);
        $menu->screenShow(UnitsManager::class);
        $menu->screenShow(LanguagesManager::class);
        $menu->screenShow(TranslateManager::class);
        $menu->separator();
        $menu->action(t('screens.menu.items.about'), 'show_about_info', [], 'ℹ️');
    }
}
