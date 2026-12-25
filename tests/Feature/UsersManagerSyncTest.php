<?php

declare(strict_types=1);

use App\Models\User;
use Idei\Usim\Screens\Auth\Profile;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Screens\Admin\UsersManager;
use Idei\Usim\Services\Admin\UserMasterDetailService;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

it('wires declarative live-refresh, topic sync, dirty-form protection, and status without verified email in UsersManager', function () {
    /** @var TestCase $this */
    $login = $this->loginAs('root');
    /** @var User $rootUser */
    $rootUser = $login['user'];

    $mainUnit = UsimUnit::firstOrCreate(['slug' => 'main'], ['type' => 'system']);
    Role::findOrCreate('member', 'web');

    $target = User::factory()->create([
        'name' => 'Carlos Original',
        'email' => 'carlos.sync@example.com',
        'email_verified_at' => now(),
    ]);
    $target->usimUnits()->sync([$mainUnit->id]);
    setPermissionsTeamId($mainUnit->id);
    $target->assignRole('member');

    $ui = uiScenario($this, UsersManager::class, ['reset' => true]);

    // 1. Declarative refresh timer & manual refresh button mounted
    $timer = $ui->component('tmr_auto_refresh')->data();
    expect($timer['type'] ?? null)->toBe('timer')
        ->and($timer['interval'] ?? null)->toBe(0)
        ->and($timer['on_focus'] ?? false)->toBeTrue()
        ->and($timer['topics'] ?? [])->toContain(UserMasterDetailService::TOPIC);

    $ui->component('btn_refresh')->expect('action')->toBe('refresh');

    // 2. Selecting user shows name + email in status summary (no verified/unverified text)
    $ui->action('lst_items', 'item_selected', ['selected' => [$target->id]])->assertOk();
    $statusText = (string) ($ui->component('lbl_status_summary')->data()['text'] ?? '');
    expect($statusText)->toContain('Carlos Original')
        ->and($statusText)->toContain('carlos.sync@example.com');

    // 3. External name update + automatic push refresh protects unsaved form & emits warning toast
    $target->name = 'Carlos Renombrado';
    $target->save();

    $pushRes = $ui->action('tmr_auto_refresh', 'refresh', [
        'source' => 'push',
        'topic' => UserMasterDetailService::TOPIC,
    ]);
    $pushRes->assertOk();
    expect($pushRes->json('toast.type'))->toBe('warning');
    // Unsaved detail input was NOT overwritten automatically
    $ui->component('input_name')->expect('value')->toBe('Carlos Original');

    // 4. Manual refresh button hydrates the fresh name
    $manualRes = $ui->click('btn_refresh', []);
    $manualRes->assertOk();
    $ui->component('input_name')->expect('value')->toBe('Carlos Renombrado');

    // 5. Updating profile emits broadcast_topics: ['admin.users'] for cross-tab/multi-user push
    $this->actingAs($rootUser);
    $profileUi = uiScenario($this, Profile::class, ['reset' => true]);
    $saveRes = $profileUi->click('btn_save_profile', [
        'input_name' => 'Root Actualizado',
    ]);
    $saveRes->assertOk();
    expect($saveRes->json('broadcast_topics') ?? [])->toContain(UserMasterDetailService::TOPIC);

    // 6. Updating user in UsersManager also emits broadcast_topics: ['admin.users']
    $updateRes = $ui->action('btn_save', 'save_detail', [
        'input_name' => 'Carlos Final',
        'input_email' => 'carlos.sync@example.com',
        'chk_roles' => ['member'],
    ]);
    $updateRes->assertOk();
    expect($updateRes->json('broadcast_topics') ?? [])->toContain(UserMasterDetailService::TOPIC);
});
