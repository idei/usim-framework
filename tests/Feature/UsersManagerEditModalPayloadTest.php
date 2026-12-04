<?php

use App\Models\User;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Screens\Admin\UsersManager;
use Idei\Usim\Support\UIStateManager;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

it('populates the master-detail form when root selects a user in UsersManager', function () {
    /** @var TestCase $this */
    $rootUser = $this->createRootUser();
    Role::findOrCreate('user', 'web');
    $targetUser = $this->createDefaultUser();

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
    $ui->component('input_email')->expect('value')->toBe($targetUser->email);
    $ui->component('chk_roles')->expect('type')->toBe('checkbox');
    expect($ui->component('chk_send_reset_email')->data()['visible'] ?? true)->toBeTrue();
    $ui->component('btn_cancel')->expect('action')->toBe('cancel_detail');
    $ui->component('btn_save')->expect('action')->toBe('save_detail');
    expect($ui->component('btn_delete')->data()['visible'] ?? true)->toBeTrue();

    $ui->assertNoIssues();
});

it('hydrates, preserves, and clears compact 1:1 profile_image via single Uploader in UsersManager', function () {
    /** @var TestCase $this */
    $rootUser = $this->createRootUser();
    Role::findOrCreate('user', 'web');
    $targetUser = $this->createDefaultUser();
    $targetUser->profile_image = 'avatar-initial.png';
    $targetUser->save();

    $this->actingAs($rootUser);

    $ui = uiScenario($this, UsersManager::class, ['reset' => true]);

    $ui->action('lst_items', 'item_selected', [
        'selected' => [$targetUser->id],
    ])->assertOk();

    $uplData = $ui->component('upl_profile_image')->data();
    expect($uplData['existing_file'] ?? null)->toContain('uploads/images/avatar-initial.png');
    expect($uplData['aspect_ratio'] ?? null)->toBe('1:1');
    expect($uplData['size_level'] ?? null)->toBe(2);
    expect($uplData['minimized'] ?? null)->toBeTrue();
    expect($uplData['remove_action'] ?? null)->toBe('clear_media');

    // Saving without a new upload preserves the existing profile_image
    $ui->action('btn_save', 'save_detail', [
        'input_name' => 'Updated Name',
        'input_email' => $targetUser->email,
        'chk_roles' => ['user'],
    ])->assertOk();

    $targetUser->refresh();
    expect($targetUser->name)->toBe('Updated Name');
    expect($targetUser->profile_image)->toBe('avatar-initial.png');

    // Clearing via remove_action + cancel restores preview without mutating DB
    $ui->action('upl_profile_image', 'clear_media', [
        'component' => 'upl_profile_image',
    ])->assertOk();

    expect($ui->component('upl_profile_image')->data()['existing_file'] ?? null)->toBeNull();

    $ui->action('btn_cancel', 'cancel_detail')->assertOk();
    expect($ui->component('upl_profile_image')->data()['existing_file'] ?? null)
        ->toContain('uploads/images/avatar-initial.png');
    expect($targetUser->fresh()->profile_image)->toBe('avatar-initial.png');

    // Clearing via remove_action + save persists null profile_image
    $ui->action('upl_profile_image', 'clear_media', [
        'component' => 'upl_profile_image',
    ])->assertOk();

    $ui->action('btn_save', 'save_detail', [
        'input_name' => 'Updated Name',
        'input_email' => $targetUser->email,
        'chk_roles' => ['user'],
    ])->assertOk();

    expect($targetUser->fresh()->profile_image)->toBeNull();
    expect($ui->component('upl_profile_image')->data()['existing_file'] ?? null)->toBeNull();

    $ui->assertNoIssues();
});

it('clears chk_roles when switching active unit to one where the user has no membership', function () {
    /** @var TestCase $this */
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

    // 1. Active unit is idei -> Member is checked and other memberships is empty
    UIStateManager::storeKeyValue('active_unit', 'idei');
    $ui = uiScenario($this, UsersManager::class, ['reset' => true]);

    $ui->action('lst_items', 'item_selected', [
        'selected' => [$ideiUser->id],
    ])->assertOk();

    expect($ui->component('chk_roles')->data()['selected_values'] ?? null)->toBe(['member']);
    expect($ui->component('txt_other_units')->data()['value'] ?? '')->toBe('');

    // 2. Switch active unit to geology in the same session via unit_changed -> Member MUST be unchecked
    UIStateManager::storeKeyValue('active_unit', 'geology');
    $ui->action('lst_items', 'unit_changed')->assertOk();

    expect($ui->component('chk_roles')->data()['selected_values'] ?? null)->toBe([]);
    expect((string) ($ui->component('txt_other_units')->data()['value'] ?? ''))->not->toBe('');

    // 3. Saving profile edits while in geology with chk_roles=[] succeeds and does NOT attach geology
    $ui->action('btn_save', 'save_detail', [
        'input_name' => 'Idei User Renamed',
        'input_email' => $ideiUser->email,
        'chk_roles' => [],
    ])->assertOk();

    $ideiUser->refresh();
    expect($ideiUser->name)->toBe('Idei User Renamed');
    expect($ideiUser->usimUnits()->pluck('slug')->all())->toBe(['idei']);
    setPermissionsTeamId($idei->id);
    expect($ideiUser->fresh()->hasRole('member'))->toBeTrue();
    setPermissionsTeamId(null);

    $ui->assertNoIssues();
});
