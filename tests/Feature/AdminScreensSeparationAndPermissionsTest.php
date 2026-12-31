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
    config(['usim.devices_enabled' => true]);

    expect(AdminDevicePairingScreen::shouldShowInMenu())->toBeFalse()
        ->and(UsersManager::shouldShowInMenu())->toBeTrue()
        ->and(DevicesManager::shouldShowInMenu())->toBeTrue()
        ->and(RolesManager::shouldShowInMenu())->toBeTrue();
});

it('configures separate permissions for root and admin roles in package blueprint config', function () {
    /** @var array<string, mixed> $packageConfig */
    $packageConfig = require base_path('packages/idei/usim/config/usim.php');
    $rootPermissions = $packageConfig['roles']['root']['permissions'] ?? [];
    $adminPermissions = $packageConfig['roles']['admin']['permissions'] ?? [];

    expect($rootPermissions)
        ->toContain('admin.users_manager.access')
        ->toContain('admin.roles_manager.access');

    expect($adminPermissions)
        ->toContain('admin.users_manager.access')
        ->not->toContain('admin.roles_manager.access');

    expect(array_keys(config('usim.roles', [])))->toBe(['root', 'admin', 'developer', 'user']);

    expect(config('usim.roles.developer.permissions', []))
        ->toBe(['home.access', 'debug'])
        ->not->toContain('admin.roles_manager.access')
        ->not->toContain('admin.users_manager.access');

    expect(config('usim.roles.root.permissions', []))
        ->toContain('admin.users_manager.access')
        ->toContain('admin.roles_manager.access')
        ->toContain('manage.roles');

    expect(config('usim.roles.admin.permissions', []))
        ->toContain('admin.users_manager.access')
        ->not->toContain('admin.roles_manager.access')
        ->not->toContain('manage.roles');
});

it('denies RolesManager access to admin role while allowing root', function () {
    app(\Idei\Usim\Support\RoleAndPermissionSyncService::class)->sync();

    $root = $this->createRootUser();
    $admin = \App\Models\User::factory()->create(['email' => 'admin.no.roles@example.test']);
    $mainUnit = \Idei\Usim\Models\UsimUnit::firstOrCreate(['slug' => 'main']);
    $admin->usimUnits()->syncWithoutDetaching([$mainUnit->id]);
    setPermissionsTeamId($mainUnit->id);
    $admin->syncRoles(['admin']);
    setPermissionsTeamId(null);

    $this->actingAs($admin->fresh());
    expect(RolesManager::checkAccess()['allowed'])->toBeFalse();

    $this->actingAs($root->fresh());
    expect(RolesManager::checkAccess()['allowed'])->toBeTrue();
});

it('uses separated i18n namespaces for users, devices, and roles managers', function () {
    expect(t('screens.admin.users_manager.menu_label'))->not->toBe('screens.admin.users_manager.menu_label')
        ->and(t('screens.admin.devices_manager.menu_label'))->not->toBe('screens.admin.devices_manager.menu_label')
        ->and(t('screens.admin.roles_manager.menu_label'))->not->toBe('screens.admin.roles_manager.menu_label');
});
