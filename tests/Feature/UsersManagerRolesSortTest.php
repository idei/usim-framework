<?php

use App\Services\Role\RoleListingService;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Screens\Admin\RolesManager;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

it('correctly sorts roles by name, home_screen and priority in RoleListingService', function () {
    $adminRole = UsimRole::createWithHome('admin_test', 'admin_home', 10);
    $editorRole = UsimRole::createWithHome('editor_test', 'editor_home', 50);
    $guestRole = UsimRole::createWithHome('guest_test', 'guest_home', 5);

    $service = app(RoleListingService::class);

    // Sort by name ASC
    $sortedByNameAsc = $service->paginate(page: 1, perPage: 10, search: '_test', sortField: 'name', sortDirection: 'asc');
    $namesAsc = array_map(fn (UsimRole $r) => $r->name, $sortedByNameAsc['items']);
    expect($namesAsc)->toBe(['admin_test', 'editor_test', 'guest_test']);

    // Sort by name DESC
    $sortedByNameDesc = $service->paginate(page: 1, perPage: 10, search: '_test', sortField: 'name', sortDirection: 'desc');
    $namesDesc = array_map(fn (UsimRole $r) => $r->name, $sortedByNameDesc['items']);
    expect($namesDesc)->toBe(['guest_test', 'editor_test', 'admin_test']);

    // Sort by home_screen ASC
    $sortedByHomeAsc = $service->paginate(page: 1, perPage: 10, search: '_test', sortField: 'home_screen', sortDirection: 'asc');
    $homesAsc = array_map(fn (UsimRole $r) => $r->home_screen, $sortedByHomeAsc['items']);
    expect($homesAsc)->toBe(['admin_home', 'editor_home', 'guest_home']);

    // Sort by home_screen DESC
    $sortedByHomeDesc = $service->paginate(page: 1, perPage: 10, search: '_test', sortField: 'home_screen', sortDirection: 'desc');
    $homesDesc = array_map(fn (UsimRole $r) => $r->home_screen, $sortedByHomeDesc['items']);
    expect($homesDesc)->toBe(['guest_home', 'editor_home', 'admin_home']);

    // Sort by priority ASC
    $sortedByPriorityAsc = $service->paginate(page: 1, perPage: 10, search: '_test', sortField: 'priority', sortDirection: 'asc');
    $priorityAsc = array_map(fn (UsimRole $r) => $r->priority, $sortedByPriorityAsc['items']);
    expect($priorityAsc)->toBe([5, 10, 50]);

    // Sort by priority DESC
    $sortedByPriorityDesc = $service->paginate(page: 1, perPage: 10, search: '_test', sortField: 'priority', sortDirection: 'desc');
    $priorityDesc = array_map(fn (UsimRole $r) => $r->priority, $sortedByPriorityDesc['items']);
    expect($priorityDesc)->toBe([50, 10, 5]);

    // Sort by guard_name ASC
    $deviceRole = UsimRole::createWithHome('device_test', 'device_home', 1, 'device');
    $sortedByGuardAsc = $service->paginate(page: 1, perPage: 10, search: '_test', sortField: 'guard_name', sortDirection: 'asc');
    $guardsAsc = array_map(fn (UsimRole $r) => $r->guard_name, $sortedByGuardAsc['items']);
    expect($guardsAsc[0])->toBe('device');
});

it('displays roles and multi-select permissions ItemList in RolesManager screen', function () {
    /** @var TestCase $this */
    $this->loginAs('root');

    $role = UsimRole::createWithHome('auditor_test', 'home', 35, 'web');
    $perm = Permission::findOrCreate('auditor.view', 'web');
    $role->givePermissionTo($perm);

    $ui = uiScenario($this, RolesManager::class, ['reset' => true]);

    $ui->component('lst_items')->expect('type')->toBe('item_list');
    expect($ui->component('cnt_empty_state')->data()['visible'] ?? true)->toBeTrue();
    $ui->component('cnt_detail_form')->expect('visible')->toBeFalse();

    // Select role in left panel
    $res = $ui->action('lst_items', 'item_selected', [
        'selected' => [$role->id],
    ]);
    $res->assertOk();

    $ui->component('cnt_empty_state')->expect('visible')->toBeFalse();
    expect($ui->component('cnt_detail_form')->data()['visible'] ?? true)->toBeTrue();
    $ui->component('lst_permissions')->expect('selection_mode')->toBe('multiple');
    $ui->component('lst_permissions')->expect('selected_items')->toContain($perm->id);

    $ui->assertNoIssues();
});
