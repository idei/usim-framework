<?php

namespace App\UI\Navigation\Menus;

use App\UI\Screens\Admin\DevicesManager;
use App\UI\Screens\Admin\RolesManager;
use App\UI\Screens\Admin\TranslateManager;
use App\UI\Screens\Admin\UsersManager;
use Idei\Usim\Navigation\Contracts\MenuProviderInterface;
use Idei\Usim\Navigation\MenuBuilder;

class AdminMenuProvider implements MenuProviderInterface
{
    public function build(MenuBuilder $menu): void
    {
        $menu->link(t('screens.menu.items.home'), '/', '🏠');
        $menu->screenShow(UsersManager::class);
        $menu->screenShow(DevicesManager::class);
        $menu->screenShow(RolesManager::class);
        $menu->screenShow(TranslateManager::class);
        $menu->separator();
        $menu->action(t('screens.menu.items.about'), 'show_about_info', [], 'ℹ️');
    }
}
