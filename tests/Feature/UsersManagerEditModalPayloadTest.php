<?php

use App\UI\Screens\Admin\UsersManager;

it('populates the master-detail form when root selects a user in UsersManager', function () {
    /** @var \Tests\TestCase $this */
    $rootUser = $this->createRootUser();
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
    /** @var \Tests\TestCase $this */
    $rootUser = $this->createRootUser();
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
