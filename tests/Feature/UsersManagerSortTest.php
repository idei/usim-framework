<?php

use App\Models\User;
use Idei\Usim\Screens\Admin\UsersManager;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

it('completes Master-Detail create, update, reset, and delete workflow in UsersManager', function () {
    /** @var TestCase $this */
    $this->loginAs('root');
    Role::findOrCreate('member', 'web');

    $ui = uiScenario($this, UsersManager::class, ['reset' => true]);

    // 1. Start create mode
    $startRes = $ui->action('btn_new', 'start_create', []);
    $startRes->assertOk();
    expect($ui->component('cnt_detail_form')->data()['visible'] ?? true)->toBeTrue();
    expect($ui->component('input_password')->data()['visible'] ?? true)->toBeTrue();

    // 2. Create user
    $createRes = $ui->action('btn_save', 'save_detail', [
        'input_name' => 'Elena Morales',
        'input_email' => 'elena.morales@example.com',
        'input_password' => 'secret1234',
        'input_password_confirmation' => 'secret1234',
        'chk_roles' => ['member'],
        'chk_send_verification_email' => false,
    ]);
    $createRes->assertOk();

    $created = User::where('email', 'elena.morales@example.com')->first();
    expect($created)->not->toBeNull();
    $ui->component('input_name')->expect('value')->toBe('Elena Morales');
    $ui->component('input_password')->expect('visible')->toBeFalse();

    // 3. Update user
    $updateRes = $ui->action('btn_save', 'save_detail', [
        'input_name' => 'Elena M. Actualizada',
        'input_email' => 'elena.morales@example.com',
        'chk_roles' => ['member'],
    ]);
    $updateRes->assertOk();
    expect($created->fresh()->name)->toBe('Elena M. Actualizada');

    // 4. Reset / cancel reloads persisted values
    $cancelRes = $ui->action('btn_cancel', 'cancel_detail', []);
    $cancelRes->assertOk();
    $ui->component('input_name')->expect('value')->toBe('Elena M. Actualizada');

    // 5. Request delete & confirm
    $reqDel = $ui->action('btn_delete', 'request_delete', []);
    $reqDel->assertOk();

    $confirmDel = $ui->action('btn_confirm', 'confirm_delete', []);
    $confirmDel->assertOk();

    expect(User::find($created->id))->toBeNull();
    expect($ui->component('cnt_empty_state')->data()['visible'] ?? true)->toBeTrue();
    $ui->assertNoIssues();
});
