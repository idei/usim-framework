<?php

use Idei\Usim\Contracts\Repositories\PermissionRepositoryInterface;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Screens\Admin\RolesManager;
use Idei\Usim\Services\Admin\PermissionItemListService;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

it('lists and searches permissions scoped by guard in PermissionRepositoryInterface and PermissionItemListService', function () {
    Permission::findOrCreate('z_perm_sort_test', 'web');
    Permission::findOrCreate('a_perm_sort_test', 'web');
    Permission::findOrCreate('m_perm_sort_test', 'web');
    Permission::findOrCreate('device_only_perm_test', 'device');

    $repo = app(PermissionRepositoryInterface::class);
    $webNames = array_values(array_map(
        static fn ($p) => $p->name,
        array_filter($repo->all('web'), static fn ($p): bool => str_ends_with($p->name, '_perm_sort_test')),
    ));
    expect($webNames)->toBe(['a_perm_sort_test', 'm_perm_sort_test', 'z_perm_sort_test']);

    $listService = app(PermissionItemListService::class);
    $webItems = $listService->list('_test', ['guard_name' => 'web']);
    $badges = $webItems->pluck('badge')->all();

    expect($badges)->toContain('a_perm_sort_test', 'm_perm_sort_test', 'z_perm_sort_test');
    expect($badges)->not->toContain('device_only_perm_test');
});

it('syncs multi-selected permissions for a role in RolesManager screen', function () {
    UsimRole::findOrCreate('root');
    $role = UsimRole::createWithHome('custom_test_role', 'custom_home', 25, 'web');
    $perm1 = Permission::findOrCreate('custom_perm_test_1', 'web');
    $perm2 = Permission::findOrCreate('custom_perm_test_2', 'web');
    $devicePerm = Permission::findOrCreate('custom_device_perm_test', 'device');

    /** @var TestCase $this */
    $this->loginAs('root');

    $ui = uiScenario($this, RolesManager::class, ['reset' => true]);

    // 1. Select role in master list
    $resRole = $ui->action('lst_items', 'item_selected', [
        'selected' => [$role->id],
    ]);
    $resRole->assertOk();

    // Permissions list is scoped to the role's guard ('web')
    $rawItems = $ui->component('lst_permissions')->data()['items'] ?? [];
    $permIdsInList = is_array($rawItems) ? array_column($rawItems, 'id') : [];
    expect($permIdsInList)->toContain($perm1->id, $perm2->id);
    expect($permIdsInList)->not->toContain($devicePerm->id);

    // 2. Select perm1 and perm2 in multi-select ItemList and save
    $ui->action('lst_permissions', 'permissions_selected', [
        'selected' => [$perm1->id, $perm2->id],
    ])->assertOk();

    $ui->component('lst_permissions')->expect('selected_items')->toContain($perm1->id, $perm2->id);

    $saveRes = $ui->action('btn_save', 'save_detail', [
        'lst_permissions' => [$perm1->id, $perm2->id],
    ]);
    $saveRes->assertOk();

    $role->refresh();
    expect($role->hasPermissionTo($perm1))->toBeTrue();
    expect($role->hasPermissionTo($perm2))->toBeTrue();

    // 3. Remove perm1, keep only perm2 and save
    $saveRes2 = $ui->action('btn_save', 'save_detail', [
        'lst_permissions' => [$perm2->id],
    ]);
    $saveRes2->assertOk();

    $role->refresh();
    expect($role->hasPermissionTo($perm1))->toBeFalse();
    expect($role->hasPermissionTo($perm2))->toBeTrue();
    $ui->component('lst_permissions')->expect('selected_items')->not->toContain($perm1->id);
    $ui->component('lst_permissions')->expect('selected_items')->toContain($perm2->id);

    $ui->assertNoIssues();
});
