<?php

declare(strict_types=1);

use Idei\Usim\Mail\EmailVerificationCodeMail;
use App\Models\User;
use Idei\Usim\Screens\Auth\Login;
use Idei\Usim\Screens\Auth\Profile;
use Idei\Usim\Screens\Auth\Register;
use App\UI\Screens\Home;
use Idei\Usim\Console\Commands\Support\InstallUserPolicyConfigurator;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Models\UsimUsernameReservation;
use Idei\Usim\Screens\Admin\UsersManager;
use Idei\Usim\Screens\SidebarMenu;
use Idei\Usim\Screens\StatusBar;
use Idei\Usim\Screens\Units\CreateUnitDialog;
use Idei\Usim\Screens\Units\MyUnitsManager;
use Idei\Usim\Screens\Units\UnitInvitationsDialog;
use Idei\Usim\Screens\Units\UnitRolesPanel;
use Idei\Usim\Screens\Units\UnitSettingsPanel;
use Idei\Usim\Services\Units\UnitInvitationService;
use Idei\Usim\Services\Units\UnitSwitchCoordinator;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Idei\Usim\Support\UIStateManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

beforeEach(function () {
    $this->useFullPackageUsimConfig();
    config([
        'usim.units.enabled' => true,
        'usim.units.predefined' => false,
        'usim.units.registration_mode' => 'direct',
        'usim.units.default_unit' => 'general',
        'usim.units.default_direct_role' => 'member',
        'usim.units.self_managed.enabled' => true,
        'usim.units.self_managed.membership_policy' => 'invitation',
        'usim.units.self_managed.min_members' => 2,
        'usim.units.self_managed.allow_admin_delegation' => true,
        'usim.units.self_managed.allow_custom_roles' => true,
        'usim.units.self_managed.assignable_permissions' => ['home.access', 'demo.*'],
        'usim.roles.member.permissions' => ['home.access', 'units.my_units_manager.access'],
    ]);
    setPermissionsTeamId(null);
    app(RoleAndPermissionSyncService::class)->sync();
    UsimUnit::firstOrCreate(['slug' => 'main'], ['type' => 'system', 'is_predefined' => true]);
    UsimUnit::firstOrCreate(['slug' => 'general'], ['type' => 'department', 'icon' => 'globe', 'is_predefined' => true]);
    Role::findOrCreate('member', 'web');
    Role::findOrCreate('admin', 'web');
});

it('registers users directly into general with member role and supports login by both email and @username while root keeps working', function () {
    /** @var TestCase $this */
    Mail::fake();
    $ui = uiScenario($this, Register::class, ['reset' => true]);
    $email = 'direct.user.'.uniqid().'@example.com';
    $username = 'maria_dir_'.substr(uniqid(), -5);

    // Username input must be visible & verifiable on Register
    $ui->component('username')->expect('verify')->toBeTrue();
    $ui->component('username')->expect('verification_mode')->toBe('username');

    // Invalid username formats are rejected without creating reservations
    $badSpace = $ui->action('username', 'username_verification_requested', ['username' => 'maria directa']);
    $badSpace->assertOk();
    expect($badSpace->json('toast.type'))->toBe('error');

    $badLead = $ui->action('username', 'username_verification_requested', ['username' => '_maria_directa']);
    $badLead->assertOk();
    expect($badLead->json('toast.type'))->toBe('error');

    $badShort = $ui->action('username', 'username_verification_requested', ['username' => 'mari']);
    $badShort->assertOk();
    expect($badShort->json('toast.type'))->toBe('error');

    $badSpecial = $ui->action('username', 'username_verification_requested', ['username' => 'maria.directa']);
    $badSpecial->assertOk();
    expect($badSpecial->json('toast.type'))->toBe('error');

    // Verify email via OTP first
    $capturedCode = null;
    $ui->action('email', 'email_verification_requested', ['email' => $email])->assertOk();
    Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$capturedCode): bool {
        $capturedCode = $mail->code;

        return true;
    });

    $ui->action('email', 'email_verification_submitted', [
        'email' => $email,
        'code' => (string) $capturedCode,
    ])->assertOk();

    // Attempting to submit BEFORE verifying username is rejected server-side
    $blockedSubmit = $ui->click('btn_submit_register', [
        'name' => 'Maria Directa',
        'username' => $username,
        'email' => $email,
        'password' => 'SecretPass123!',
        'password_confirmation' => 'SecretPass123!',
        'accept_terms' => true,
    ]);
    $blockedSubmit->assertOk();
    expect($blockedSubmit->json('toast.type'))->toBe('error');

    // Verify username -> atomically reserved in usim_username_reservations
    $verifyUserRes = $ui->action('username', 'username_verification_requested', ['username' => strtoupper($username)]);
    $verifyUserRes->assertOk();
    expect($verifyUserRes->json('toast.type'))->toBe('success');
    $ui->component('username')->expect('verification_state')->toBe('verified');
    $ui->component('username')->expect('readonly')->toBeTrue();
    expect(UsimUsernameReservation::where('username', strtolower($username))->exists())->toBeTrue();

    // Another concurrent client trying to reserve the exact same username is blocked
    $otherClientService = app(\Idei\Usim\Contracts\UsernameAvailabilityServiceInterface::class);
    expect($otherClientService->checkAndReserve($username, 'other-concurrent-client')['ok'])->toBeFalse();

    // Clicking "Change" (reset) releases the reservation and allows re-verification
    $ui->action('username', 'username_verification_reset', [])->assertOk();
    $ui->component('username')->expect('verification_state')->toBe('idle');
    expect(UsimUsernameReservation::where('username', strtolower($username))->exists())->toBeFalse();

    // Re-verify username and submit registration
    $ui->action('username', 'username_verification_requested', ['username' => $username])->assertOk();
    $ui->component('username')->expect('verification_state')->toBe('verified');

    $registerRes = $ui->click('btn_submit_register', [
        'name' => 'Maria Directa',
        'username' => $username,
        'email' => $email,
        'password' => 'SecretPass123!',
        'password_confirmation' => 'SecretPass123!',
        'accept_terms' => true,
    ]);

    $registerRes->assertOk();
    expect($registerRes->json('toast.type'))->toBe('success');
    // Reservation is consumed/removed once the user is persisted in `users`
    expect(UsimUsernameReservation::where('username', strtolower($username))->exists())->toBeFalse();

    $user = User::where('email', $email)->firstOrFail();
    expect($user->username)->toBe(strtolower($username))
        ->and($user->usimUnits()->pluck('slug')->all())->toBe(['general']);

    $general = UsimUnit::where('slug', 'general')->firstOrFail();
    setPermissionsTeamId($general->id);
    expect($user->fresh()?->hasRole('member'))->toBeTrue();
    setPermissionsTeamId(null);

    // Logout and login via @username
    Auth::logout();
    $loginUi = uiScenario($this, Login::class, ['reset' => true]);
    $loginRes = $loginUi->click('btn_submit_login', [
        'login_email' => "@{$username}",
        'login_password' => 'SecretPass123!',
    ]);
    $loginRes->assertOk();
    expect($loginRes->json('toast.type'))->toBe('success');
    $this->assertAuthenticatedAs($user);

    // Update username in Profile: starts verified with current username, blocks unverified change, succeeds after verify + reservation
    $newUsername = 'maria_upd_'.substr(uniqid(), -5);
    $profileUi = uiScenario($this, Profile::class, ['reset' => true]);
    $profileUi->component('input_username')->expect('verification_state')->toBe('verified');

    // Editing only Full Name with existing username succeeds immediately without re-verification
    $nameOnlySave = $profileUi->click('btn_save_profile', [
        'input_name' => 'Maria Solo Nombre',
        'input_username' => strtolower($username),
    ]);
    $nameOnlySave->assertOk();
    expect($nameOnlySave->json('toast.type'))->toBe('success')
        ->and($user->fresh()?->name)->toBe('Maria Solo Nombre');

    // Changing username WITHOUT verifying is rejected server-side
    $unverifiedChange = $profileUi->click('btn_save_profile', [
        'input_name' => 'Maria Actualizada',
        'input_username' => $newUsername,
    ]);
    $unverifiedChange->assertOk();
    expect($unverifiedChange->json('toast.type'))->toBe('error')
        ->and($user->fresh()?->username)->toBe(strtolower($username));

    // Clicking "Change" (reset), verifying new username -> reserved, then saving consumes reservation
    $profileUi->action('input_username', 'username_verification_reset', [])->assertOk();
    $profileUi->action('input_username', 'username_verification_requested', ['username' => $newUsername])->assertOk();
    $profileUi->component('input_username')->expect('verification_state')->toBe('verified');
    expect(UsimUsernameReservation::where('username', strtolower($newUsername))->exists())->toBeTrue();

    $saveProfile = $profileUi->click('btn_save_profile', [
        'input_name' => 'Maria Actualizada',
        'input_username' => $newUsername,
    ]);
    $saveProfile->assertOk();
    expect($saveProfile->json('toast.type'))->toBe('success')
        ->and($user->fresh()?->username)->toBe(strtolower($newUsername))
        ->and(UsimUsernameReservation::where('username', strtolower($newUsername))->exists())->toBeFalse();

    // Root continues operating normally
    Auth::logout();
    $rootLogin = $this->loginAs('root');
    $rootLogin['response']->assertOk();
    expect($rootLogin['response']->json('toast.type'))->toBe('success');
});

it('runs full self-managed units workflow across MyUnitsManager, CreateUnitDialog, UnitInvitationsDialog, UnitRolesPanel, UnitSettingsPanel, and Hybrid Switcher', function () {
    /** @var TestCase $this */
    setPermissionsTeamId(null);
    Permission::findOrCreate('demo.intake', 'web');
    $general = UsimUnit::where('slug', 'general')->firstOrFail();

    $alice = User::factory()->create(['name' => 'Alice Creator', 'username' => 'alice_c']);
    $bob = User::factory()->create(['name' => 'Bob Invitee', 'username' => 'bob_inv']);

    foreach ([$alice, $bob] as $member) {
        $member->usimUnits()->sync([$general->id]);
        setPermissionsTeamId($general->id);
        $member->syncRoles(['member']);
    }
    setPermissionsTeamId(null);

    // Menu visibility respects Auth::check() and self_managed.enabled
    expect(MyUnitsManager::shouldShowInMenu())->toBeFalse();
    $this->actingAs($alice);
    UIStateManager::setActiveUnit('general');

    config(['usim.units.self_managed.enabled' => false]);
    expect(MyUnitsManager::shouldShowInMenu())->toBeFalse();
    config(['usim.units.self_managed.enabled' => true]);
    expect(MyUnitsManager::shouldShowInMenu())->toBeTrue();

    // 1. Alice creates a unit via CreateUnitDialog

    $myUnitsUi = uiScenario($this, MyUnitsManager::class, ['reset' => true]);
    $myUnitsUi->assertNoIssues();

    $createUi = uiScenario($this, CreateUnitDialog::class, ['reset' => true]);
    $createUi->click('btn_search_users', ['input_member_search' => 'bob_inv'])->assertOk();
    $createUi->click('btn_stage_member', [
        'lst_candidate_users' => [$bob->id],
        'chk_initial_roles' => ['member'],
    ])->assertOk();

    $submitCreate = $createUi->click('btn_submit_create', [
        'input_name' => 'Mesa de Entradas',
        'sel_icon' => 'inbox',
        'input_description' => 'Recepción de expedientes',
    ]);
    $submitCreate->assertOk();
    expect($submitCreate->json('toast.type'))->toBe('success');

    $createdUnit = UsimUnit::where('name', 'Mesa de Entradas')->first();
    expect($createdUnit)->not->toBeNull()
        ->and($createdUnit?->icon)->toBe('inbox')
        ->and($createdUnit?->is_predefined)->toBeFalse();

    $unitSlug = (string) $createdUnit?->slug;

    // 2. Alice defines a custom unit-scoped role in UnitRolesPanel
    $rolesUi = uiScenario($this, UnitRolesPanel::class, ['reset' => true, 'unit_slug' => $unitSlug]);
    $saveRoleRes = $rolesUi->click('btn_save_role', [
        'input_role_name' => 'derivador',
        'chk_role_permissions' => ['demo.intake'],
    ]);
    $saveRoleRes->assertOk();
    expect($saveRoleRes->json('toast.type'))->toBe('success');

    // 3. Alice updates icon/description in UnitSettingsPanel
    $settingsUi = uiScenario($this, UnitSettingsPanel::class, ['reset' => true, 'unit_slug' => $unitSlug]);
    $saveSettings = $settingsUi->click('btn_save_settings', [
        'input_unit_name' => 'Mesa de Entradas Central',
        'sel_unit_icon' => 'briefcase',
        'input_unit_description' => 'Circuito administrativo',
    ]);
    $saveSettings->assertOk();
    expect($createdUnit?->fresh()?->icon)->toBe('briefcase');

    // 4. Bob sees incoming invitation in StatusBar/SidebarMenu and accepts via UnitInvitationsDialog
    $this->actingAs($bob);
    UIStateManager::setActiveUnit('general');

    $invService = app(UnitInvitationService::class);
    $incoming = $invService->listIncomingForUser($bob->id);
    expect($incoming)->toHaveCount(1);

    $invDialogUi = uiScenario($this, UnitInvitationsDialog::class, ['reset' => true]);
    $acceptRes = $invDialogUi->click('btn_accept_invitation', [
        'lst_incoming_invitations' => [$incoming[0]->id],
    ]);
    $acceptRes->assertOk();
    expect($acceptRes->json('toast.type'))->toBe('success');

    // 5. Hybrid switcher in SidebarMenu & StatusBar displays Bob's units with custom icon
    UIStateManager::setActiveUnit($unitSlug);
    $sidebarUi = uiScenario($this, SidebarMenu::class, ['reset' => true]);
    $sidebarTrigger = $sidebarUi->component('sidebar_unit_menu')->data()['trigger'] ?? [];
    expect($sidebarTrigger['icon'] ?? null)->toBe('briefcase');

    $statusUi = uiScenario($this, StatusBar::class, ['reset' => true]);
    $statusTrigger = $statusUi->component('unit_menu')->data()['trigger'] ?? [];
    expect($statusTrigger['icon'] ?? null)->toBe('briefcase')
        ->and((string) ($statusTrigger['label'] ?? ''))->toContain('Mesa de Entradas Central');

    // 6. Smart navigation coordinator: stays on MyUnitsManager (AUTHENTICATED + authorized), leaves Home (PUBLIC)
    UIStateManager::setClientCurrentScreen(MyUnitsManager::getRoutePath(), MyUnitsManager::class);
    expect(UnitSwitchCoordinator::shouldStayOnCurrentScreen($unitSlug))->toBeTrue();

    UIStateManager::setClientCurrentScreen(Home::getRoutePath(), Home::class);
    expect(UnitSwitchCoordinator::shouldStayOnCurrentScreen($unitSlug))->toBeFalse();

    // UsersManager requires admin.users.access -> Bob is NOT authorized so switching units must NOT stay on UsersManager
    UIStateManager::setClientCurrentScreen(UsersManager::getRoutePath(), UsersManager::class);
    expect(UnitSwitchCoordinator::shouldStayOnCurrentScreen($unitSlug))->toBeFalse();
});

it('resolves non-interactive installer defaults retrocompatibly and persists collaborative preset flags cleanly', function () {
    $tempDir = sys_get_temp_dir().'/usim_installer_policy_'.uniqid();
    File::ensureDirectoryExists($tempDir);

    try {
        $configurator = new InstallUserPolicyConfigurator;

        // 1. Non-interactive with no explicit flags returns null (preserves existing institutional defaults)
        $noFlagsCmd = Mockery::mock(Command::class);
        $noFlagsCmd->shouldReceive('option')->with('user-mode')->andReturn(null);
        $noFlagsCmd->shouldReceive('option')->with('with-username')->andReturn(false);
        $noFlagsCmd->shouldReceive('option')->with('without-username')->andReturn(false);
        $noFlagsCmd->shouldReceive('option')->with('membership-policy')->andReturn(null);
        $noFlagsCmd->shouldReceive('option')->with('no-interaction')->andReturn(true);

        expect($configurator->resolveFromCommand($noFlagsCmd, inputInteractive: false))->toBeNull();

        // 2. Explicit collaborative + username + invitation flags resolve and write .env cleanly
        $flagsCmd = Mockery::mock(Command::class);
        $flagsCmd->shouldReceive('option')->with('user-mode')->andReturn('collaborative');
        $flagsCmd->shouldReceive('option')->with('with-username')->andReturn(true);
        $flagsCmd->shouldReceive('option')->with('without-username')->andReturn(false);
        $flagsCmd->shouldReceive('option')->with('membership-policy')->andReturn('invitation');
        $flagsCmd->shouldReceive('option')->with('no-interaction')->andReturn(true);

        $selection = $configurator->resolveFromCommand($flagsCmd, inputInteractive: false);
        expect($selection)->toBe([
            'user_mode' => 'collaborative',
            'username_enabled' => true,
            'membership_policy' => 'invitation',
        ]);

        $envFile = $tempDir.'/.env';
        File::put($envFile, "APP_NAME=Test\n");
        $configurator->apply($selection, $envFile);

        $envContent = File::get($envFile);
        expect($envContent)->toContain('USIM_UNITS_PREDEFINED=false')
            ->and($envContent)->toContain('USIM_REGISTRATION_MODE=direct')
            ->and($envContent)->toContain('USIM_SELF_MANAGED_UNITS_ENABLED=true')
            ->and($envContent)->toContain('USIM_UNIT_MEMBERSHIP_POLICY=invitation')
            ->and($envContent)->toContain('USIM_USERNAME_ENABLED=true');
    } finally {
        File::deleteDirectory($tempDir);
    }
});
