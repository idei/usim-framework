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
