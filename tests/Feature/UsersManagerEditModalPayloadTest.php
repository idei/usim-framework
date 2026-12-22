<?php

use App\Models\User;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Screens\Admin\UsersManager;
use Idei\Usim\Support\UIStateManager;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

it('populates read-only identity fields, shows User role checked, and hides other units in single-unit mode', function () {
    /** @var TestCase $this */
    $rootUser = $this->createRootUser();
    Role::findOrCreate('user', 'web');
    $targetUser = $this->createDefaultUser();
    $targetUser->username = 'default_user';
    $targetUser->save();

    $this->actingAs($rootUser);

    $ui = uiScenario($this, UsersManager::class, ['reset' => true]);

    expect($ui->component('cnt_empty_state')->data()['visible'] ?? true)->toBeTrue();
    $ui->component('cnt_detail_form')->expect('visible')->toBeFalse();

    $response = $ui->action('lst_items', 'item_selected', [
        'selected' => [$targetUser->id],
    ]);

    $response->assertOk();

    $ui->component('cnt_empty_state')->expect('visible')->toBeFalse();
    expect($ui->component('cnt_detail_form')->data()['visible'] ?? true)->toBeTrue();
    $ui->component('input_name')->expect('value')->toBe($targetUser->name);
    $ui->component('input_name')->expect('readonly')->toBeTrue();
    $ui->component('input_email')->expect('value')->toBe($targetUser->email);
    $ui->component('input_email')->expect('readonly')->toBeTrue();
    $ui->component('input_username')->expect('value')->toBe('default_user');
    $ui->component('input_username')->expect('readonly')->toBeTrue();
    $ui->component('input_username')->expect('label')->toBe('Username');
    $ui->component('chk_roles')->expect('type')->toBe('checkbox');
    expect($ui->component('chk_roles')->data()['selected_values'] ?? null)->toBe(['user']);
    expect($ui->component('txt_other_units')->data()['visible'] ?? true)->toBeFalse();
    $ui->component('btn_cancel')->expect('action')->toBe('cancel_detail');
    $ui->component('btn_save')->expect('action')->toBe('save_detail');
    expect($ui->component('btn_delete')->data()['visible'] ?? true)->toBeTrue();

    $ui->assertNoIssues();
});

it('displays read-only profile image and preserves personal identity fields when saving roles in UsersManager', function () {
    /** @var TestCase $this */
    $rootUser = $this->createRootUser();
    Role::findOrCreate('user', 'web');
    $targetUser = $this->createDefaultUser();
    $targetUser->profile_image = 'avatar-initial.png';
    $targetUser->username = 'avatar_owner';
    $targetUser->save();

    $this->actingAs($rootUser);

    $ui = uiScenario($this, UsersManager::class, ['reset' => true]);

    $ui->action('lst_items', 'item_selected', [
        'selected' => [$targetUser->id],
    ])->assertOk();

    $imgData = $ui->component('img_profile_image')->data();
    expect($imgData['type'] ?? null)->toBe('image');
    expect($imgData['src'] ?? '')->toContain('uploads/images/avatar-initial.png');

    // Even if client tampers with name/username params, UsersManager preserves user identity
    $ui->action('btn_save', 'save_detail', [
        'input_name' => 'Tampered Name',
        'input_username' => 'tampered_handle',
        'input_email' => 'tampered@example.com',
        'chk_roles' => ['user'],
    ])->assertOk();

    $targetUser->refresh();
    expect($targetUser->name)->toBe('Default User')
        ->and($targetUser->username)->toBe('avatar_owner')
        ->and($targetUser->profile_image)->toBe('avatar-initial.png');

    $ui->assertNoIssues();
});

it('clears chk_roles when switching active unit to one where the user has no membership', function () {
    /** @var TestCase $this */
    $this->useFullPackageUsimConfig();
    $rootUser = $this->createRootUser();

    $idei = UsimUnit::firstOrCreate(
        ['slug' => 'idei'],
        ['type' => 'institute', 'translation_key' => 'units.idei']
    );
    $geology = UsimUnit::firstOrCreate(
        ['slug' => 'geology'],
        ['type' => 'institute', 'translation_key' => 'units.geology']
    );

    $memberRole = Role::firstOrCreate([
        'name' => 'member',
        'guard_name' => 'web',
    ]);

    $ideiUser = User::factory()->create([
        'name' => 'Idei User',
        'email' => 'idei.unit.test@example.com',
    ]);
    $ideiUser->usimUnits()->sync([$idei->id]);
    setPermissionsTeamId($idei->id);
    $ideiUser->syncRoles([$memberRole->name]);
    setPermissionsTeamId(null);

    $this->actingAs($rootUser);

    // 1. Active unit is idei -> Member is checked and other memberships is visible & empty
    UIStateManager::storeKeyValue('active_unit', 'idei');
    $ui = uiScenario($this, UsersManager::class, ['reset' => true]);

    $ui->action('lst_items', 'item_selected', [
        'selected' => [$ideiUser->id],
    ])->assertOk();

    expect($ui->component('chk_roles')->data()['selected_values'] ?? null)->toBe(['member']);
    expect($ui->component('txt_other_units')->data()['visible'] ?? false)->toBeTrue();
    expect($ui->component('txt_other_units')->data()['value'] ?? '')->toBe('');

    // 2. Switch active unit to geology in the same session via unit_changed -> Member MUST be unchecked
    UIStateManager::storeKeyValue('active_unit', 'geology');
    $ui->action('lst_items', 'unit_changed')->assertOk();

    expect($ui->component('chk_roles')->data()['selected_values'] ?? null)->toBe([]);
    expect((string) ($ui->component('txt_other_units')->data()['value'] ?? ''))->not->toBe('');

    // 3. Saving while in geology with chk_roles=[] succeeds, preserves name, and does NOT attach geology
    $ui->action('btn_save', 'save_detail', [
        'chk_roles' => [],
    ])->assertOk();

    $ideiUser->refresh();
    expect($ideiUser->name)->toBe('Idei User');
    expect($ideiUser->usimUnits()->pluck('slug')->all())->toBe(['idei']);
    setPermissionsTeamId($idei->id);
    expect($ideiUser->fresh()->hasRole('member'))->toBeTrue();
    setPermissionsTeamId(null);

    $ui->assertNoIssues();
});
