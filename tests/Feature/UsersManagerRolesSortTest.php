<?php

use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Screens\Admin\RolesManager;
use Idei\Usim\Services\Admin\RoleMasterDetailService;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

it('orders roles by priority ascending then name in RoleRepositoryInterface and RoleMasterDetailService', function () {
    UsimRole::createWithHome('admin_test', 'admin_home', 10);
    UsimRole::createWithHome('editor_test', 'editor_home', 50);
    UsimRole::createWithHome('guest_test', 'guest_home', 5);
    UsimRole::createWithHome('alpha_test', 'alpha_home', 10);

    $repo = app(RoleRepositoryInterface::class);
    $matching = array_values(array_filter(
        $repo->all('web'),
        static fn ($r): bool => str_ends_with($r->name, '_test'),
    ));

    expect(array_map(static fn ($r) => $r->name, $matching))
        ->toBe(['guest_test', 'admin_test', 'alpha_test', 'editor_test']);

    $service = app(RoleMasterDetailService::class);
    $listLabels = $service->list('_test')->pluck('badge')->all();
    expect($listLabels)->toHaveCount(4);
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
    $ui->component('lst_permissions')->expect('selected_first')->toBeTrue();
    $ui->component('lst_permissions')->expect('selected_items')->toContain($perm->id);
    $ui->component('lst_items')->expect('selected_first')->toBeFalse();

    $ui->assertNoIssues();
});
