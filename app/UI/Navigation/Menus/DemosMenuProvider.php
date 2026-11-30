<?php

namespace App\UI\Navigation\Menus;

use Idei\Usim\Navigation\Contracts\MenuProviderInterface;
use Idei\Usim\Navigation\MenuBuilder;

/**
 * Extends the auto-discovered `demo` folder group with demo-only custom actions.
 *
 * All navigable Screens under `App\UI\Screens\Demo` are discovered automatically
 * by `MenuBuilder::autoDiscover()` according to `config('usim.navigation')` and
 * each Screen's `checkAccess()` / `shouldShowInMenu()` rules.
 */
class DemosMenuProvider implements MenuProviderInterface
{
    public function build(MenuBuilder $menu): void
    {
        $menu->extendGroup('demo', static function (MenuBuilder $submenu): void {
            $submenu->action(t('screens.menu.demos.abort_error'), 'show_error_info', [], '❌');
        });
    }
}
