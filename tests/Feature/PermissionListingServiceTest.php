<?php

use App\Services\Permissions\PermissionListingService;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Screens\Admin\RolesManager;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

it('filters permissions by role_id and does not filter when role_id is null', function () {
    $roleA = Role::findOrCreate('role_a_test');
    $roleB = Role::findOrCreate('role_b_test');

    $perm1 = Permission::findOrCreate('perm_1_test');
    $perm2 = Permission::findOrCreate('perm_2_test');
    $perm3 = Permission::findOrCreate('perm_3_test');

    $roleA->syncPermissions([$perm1, $perm2]);
    $roleB->syncPermissions([$perm2, $perm3]);

    $service = app(PermissionListingService::class);

    // Filter by roleA
    $filteredA = $service->filter(['role_id' => $roleA->id]);
    $namesA = array_map(fn (Permission $p) => $p->name, $filteredA);
    sort($namesA);
    expect($namesA)->toBe(['perm_1_test', 'perm_2_test']);

    // Filter by roleB
    $filteredB = $service->filter(['role_id' => $roleB->id]);
    $namesB = array_map(fn (Permission $p) => $p->name, $filteredB);
    sort($namesB);
    expect($namesB)->toBe(['perm_2_test', 'perm_3_test']);

    // When role_id is null, it does not filter anything
    $allWithoutFilter = $service->filter(['role_id' => null]);
    $allNames = array_map(fn (Permission $p) => $p->name, $allWithoutFilter);
    expect($allNames)->toContain('perm_1_test', 'perm_2_test', 'perm_3_test');

    // Paginate with role_id filter
    $paginatedA = $service->paginate(page: 1, perPage: 10, filters: ['role_id' => $roleA->id]);
    expect($paginatedA['total'])->toBe(2);
    $paginatedNamesA = array_map(fn (Permission $p) => $p->name, $paginatedA['items']);
    sort($paginatedNamesA);
    expect($paginatedNamesA)->toBe(['perm_1_test', 'perm_2_test']);

    // Paginate with role_id = null
    $paginatedNull = $service->paginate(page: 1, perPage: 50, filters: ['role_id' => null]);
    $paginatedNullNames = array_map(fn (Permission $p) => $p->name, $paginatedNull['items']);
    expect($paginatedNullNames)->toContain('perm_1_test', 'perm_2_test', 'perm_3_test');

    // Count matching
    expect($service->countMatching(filters: ['role_id' => $roleA->id]))->toBe(2);
    expect($service->countMatching(filters: ['role_id' => null]))->toBeGreaterThanOrEqual(3);
});

it('correctly sorts permissions by name in PermissionListingService', function () {
    Permission::findOrCreate('a_perm_sort_test');
    Permission::findOrCreate('m_perm_sort_test');
    Permission::findOrCreate('z_perm_sort_test');

    $service = app(PermissionListingService::class);

    // ASC
    $ascResult = $service->paginate(page: 1, perPage: 10, search: '_perm_sort_test', sortField: 'name', sortDirection: 'asc');
    $namesAsc = array_map(fn (Permission $p) => $p->name, $ascResult['items']);
    expect($namesAsc)->toBe(['a_perm_sort_test', 'm_perm_sort_test', 'z_perm_sort_test']);

    // DESC
    $descResult = $service->paginate(page: 1, perPage: 10, search: '_perm_sort_test', sortField: 'name', sortDirection: 'desc');
    $namesDesc = array_map(fn (Permission $p) => $p->name, $descResult['items']);
    expect($namesDesc)->toBe(['z_perm_sort_test', 'm_perm_sort_test', 'a_perm_sort_test']);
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
    $permIdsInList = array_column($ui->component('lst_permissions')->data()['items'] ?? [], 'id');
    expect($permIdsInList)->toContain($perm1->id, $perm2->id)
        ->not->toContain($devicePerm->id);

    // 2. Select perm1 and perm2 in multi-select ItemList and save
    $ui->action('lst_permissions', 'permissions_selected', [
        'selected' => [$perm1->id, $perm2->id],
    ])->assertOk();

    $ui->component('lst_permissions')->expect('selected_items')->toContain($perm1->id, $perm2->id);

    $saveRes = $ui->action('btn_save', 'save_detail', [
        'lst_permissions' => [$perm1->id, $perm2->id],
    ]);
    $saveRes->assertOk();

    expect($role->fresh()->hasPermissionTo($perm1))->toBeTrue();
    expect($role->fresh()->hasPermissionTo($perm2))->toBeTrue();

    // 3. Remove perm1, keep only perm2 and save
    $saveRes2 = $ui->action('btn_save', 'save_detail', [
        'lst_permissions' => [$perm2->id],
    ]);
    $saveRes2->assertOk();

    expect($role->fresh()->hasPermissionTo($perm1))->toBeFalse();
    expect($role->fresh()->hasPermissionTo($perm2))->toBeTrue();
    $ui->component('lst_permissions')->expect('selected_items')->not->toContain($perm1->id);
    $ui->component('lst_permissions')->expect('selected_items')->toContain($perm2->id);

    $ui->assertNoIssues();
});
