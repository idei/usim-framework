<?php

use Idei\Usim\Screens\Admin\AdminDevicePairingScreen;
use Idei\Usim\Screens\Admin\DevicesManager;
use Idei\Usim\Screens\Admin\RolesManager;
use Idei\Usim\Screens\Admin\UsersManager;

it('assigns distinct access permissions to UsersManager, DevicesManager, and RolesManager', function () {
    expect(array_keys(UsersManager::resolvedPermissions()))->toBe(['admin.users_manager.access'])
        ->and(array_keys(DevicesManager::resolvedPermissions()))->toBe(['admin.devices_manager.access'])
        ->and(array_keys(RolesManager::resolvedPermissions()))->toBe(['admin.roles_manager.access']);
});

it('hides AdminDevicePairingScreen from auto-discovered navigation menus', function () {
    expect(AdminDevicePairingScreen::shouldShowInMenu())->toBeFalse()
        ->and(UsersManager::shouldShowInMenu())->toBeTrue()
        ->and(DevicesManager::shouldShowInMenu())->toBeTrue()
        ->and(RolesManager::shouldShowInMenu())->toBeTrue();
});

it('configures separate permissions for root and admin roles in config/usim.php', function () {
    $rootPermissions = config('usim.roles.root.permissions', []);
    $adminPermissions = config('usim.roles.admin.permissions', []);

    expect($rootPermissions)
        ->toContain('admin.users_manager.access')
        ->toContain('admin.devices_manager.access')
        ->toContain('admin.roles_manager.access');

    expect($adminPermissions)
        ->toContain('admin.users_manager.access')
        ->toContain('admin.devices_manager.access')
        ->not->toContain('admin.roles_manager.access');
});

it('uses separated i18n namespaces for users, devices, and roles managers', function () {
    expect(t('screens.admin.users_manager.menu_label'))->not->toBe('screens.admin.users_manager.menu_label')
        ->and(t('screens.admin.devices_manager.menu_label'))->not->toBe('screens.admin.devices_manager.menu_label')
        ->and(t('screens.admin.roles_manager.menu_label'))->not->toBe('screens.admin.roles_manager.menu_label');
});
