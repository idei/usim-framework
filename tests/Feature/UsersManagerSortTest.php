<?php

use App\Models\User;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Models\UsimUserInvitation;
use Idei\Usim\Screens\Admin\UsersManager;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

it('completes Master-Detail invitation generation, user update, reset, and delete workflow in UsersManager', function () {
    /** @var TestCase $this */
    config(['usim.invitations.enabled' => true]);
    $this->loginAs('root');
    Role::findOrCreate('member', 'web');

    $mainUnit = UsimUnit::firstOrCreate(['slug' => 'main'], ['type' => 'system']);
    $targetUser = User::factory()->create([
        'name' => 'Elena Morales',
        'email' => 'elena.morales@example.com',
        'email_verified_at' => now(),
    ]);
    $targetUser->usimUnits()->sync([$mainUnit->id]);
    setPermissionsTeamId($mainUnit->id);
    $targetUser->assignRole('member');

    $ui = uiScenario($this, UsersManager::class, ['reset' => true]);

    // 1. Start invitation mode
    $startRes = $ui->action('btn_new', 'start_create', []);
    $startRes->assertOk();
    expect($ui->component('cnt_detail_form')->data()['visible'] ?? true)->toBeTrue();
    expect($ui->component('input_invitation_label')->data()['visible'] ?? false)->toBeTrue();
    expect($ui->component('input_email')->data()['visible'] ?? true)->toBeFalse();

    // 2. Generate invitation code
    $createRes = $ui->action('btn_save', 'save_detail', [
        'input_invitation_label' => 'Para Elena Nueva',
        'chk_roles' => ['member'],
    ]);
    $createRes->assertOk();

    $code = (string) ($ui->component('input_invitation_code')->data()['value'] ?? '');
    expect($code)->toStartWith('INV-');
    expect(UsimUserInvitation::where('code', $code)->exists())->toBeTrue();

    // Revoke invitation
    $ui->action('btn_revoke_invitation', 'revoke_invitation', ['code' => $code])->assertOk();
    expect(UsimUserInvitation::where('code', $code)->exists())->toBeFalse();

    // 3. Select existing user & update roles (identity fields remain read-only)
    Role::findOrCreate('editor', 'web');
    $ui->action('lst_items', 'item_selected', ['selected' => [$targetUser->id]])->assertOk();
    $ui->component('input_name')->expect('value')->toBe('Elena Morales');
    $ui->component('input_name')->expect('readonly')->toBeTrue();
    $ui->component('input_email')->expect('readonly')->toBeTrue();

    $updateRes = $ui->action('btn_save', 'save_detail', [
        'chk_roles' => ['editor'],
    ]);
    $updateRes->assertOk();
    expect($targetUser->fresh()->name)->toBe('Elena Morales');
    setPermissionsTeamId($mainUnit->id);
    expect($targetUser->fresh()->hasRole('editor'))->toBeTrue();

    // 4. Reset / cancel reloads persisted values
    $cancelRes = $ui->action('btn_cancel', 'cancel_detail', []);
    $cancelRes->assertOk();
    $ui->component('input_name')->expect('value')->toBe('Elena Morales');

    // 5. Request delete & confirm
    $ui->action('btn_delete', 'request_delete', [])->assertOk();
    $ui->action('btn_confirm', 'confirm_delete', [])->assertOk();

    expect(User::find($targetUser->id))->toBeNull();
    expect($ui->component('cnt_empty_state')->data()['visible'] ?? true)->toBeTrue();
    $ui->assertNoIssues();
});
