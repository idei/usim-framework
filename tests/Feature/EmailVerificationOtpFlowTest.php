<?php

use App\Models\User;
use App\UI\Screens\Auth\Profile;
use App\UI\Screens\Auth\Register;
use Idei\Usim\Mail\EmailChangedNoticeMail;
use Idei\Usim\Mail\EmailVerificationCodeMail;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Screens\Admin\UsersManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

beforeEach(function () {
    app(\Idei\Usim\Support\RoleAndPermissionSyncService::class)->sync();
});

it('rejects sending OTP on Register when email is already registered', function () {
    /** @var TestCase $this */
    Mail::fake();
    User::factory()->create(['email' => 'existing@example.com']);

    $ui = uiScenario($this, Register::class, ['reset' => true]);
    $res = $ui->action('email', 'email_verification_requested', ['email' => 'existing@example.com']);
    $res->assertOk();

    expect($res->json('toast.type'))->toBe('error');
    Mail::assertNothingSent();
    $ui->component('email')->expect('verification_state')->toBe('idle');
});

it('enforces cooldown, invalid attempts, verification state, and reset on verifiable email input', function () {
    /** @var TestCase $this */
    Mail::fake();
    config()->set('usim.email_verification.resend_cooldown_seconds', 60);
    config()->set('usim.email_verification.max_attempts', 3);

    $ui = uiScenario($this, Register::class, ['reset' => true]);
    $email = 'otp.lifecycle.' . uniqid() . '@example.com';

    $capturedCode = null;
    $send1 = $ui->action('email', 'email_verification_requested', ['email' => $email]);
    $send1->assertOk();
    expect($send1->json('toast.type'))->toBe('info');
    $ui->component('email')->expect('verification_state')->toBe('code_sent');

    Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$capturedCode): bool {
        $capturedCode = $mail->code;
        return true;
    });

    // Immediate resend must be blocked by cooldown
    $send2 = $ui->action('email', 'email_verification_requested', ['email' => $email]);
    $send2->assertOk();
    expect($send2->json('toast.type'))->toBe('error');
    Mail::assertSentTimes(EmailVerificationCodeMail::class, 1);

    // Wrong code decrements remaining attempts
    $wrong = $ui->action('email', 'email_verification_submitted', [
        'email' => $email,
        'code' => '000000',
    ]);
    $wrong->assertOk();
    expect($wrong->json('toast.type'))->toBe('error');
    $ui->component('email')->expect('verification_state')->toBe('code_sent');

    // Correct code marks email verified & readonly
    $ok = $ui->action('email', 'email_verification_submitted', [
        'email' => $email,
        'code' => (string) $capturedCode,
    ]);
    $ok->assertOk();
    expect($ok->json('toast.type'))->toBe('success');
    $ui->component('email')->expect('verification_state')->toBe('verified');
    $ui->component('email')->expect('readonly')->toBeTrue();

    // Reset unlocks input and returns to idle
    $ui->action('email', 'email_verification_reset', [])->assertOk();
    $ui->component('email')->expect('verification_state')->toBe('idle');
    $ui->component('email')->expect('readonly')->toBeFalse();
});

it('completes full admin invitation onboarding from UsersManager through Register with OTP', function () {
    /** @var TestCase $this */
    Mail::fake();
    Role::findOrCreate('editor', 'web');
    $ideiUnit = UsimUnit::firstOrCreate(['slug' => 'idei'], ['type' => 'institute']);

    // 1. Admin logs in and creates an invitation for role=editor
    $this->loginAs('root');
    $adminUi = uiScenario($this, UsersManager::class, ['reset' => true]);
    $adminUi->action('btn_new', 'start_create', [])->assertOk();
    $adminUi->action('btn_save', 'save_detail', [
        'input_invitation_label' => 'Nuevo Editor',
        'chk_roles' => ['editor'],
    ])->assertOk();

    $invitationCode = (string) ($adminUi->component('input_invitation_code')->data()['value'] ?? '');
    expect($invitationCode)->toStartWith('INV-');

    // 2. Guest opens Register, applies invitation, verifies email via OTP, and submits
    Auth::logout();
    \Idei\Usim\Support\UIStateManager::clearClientCurrentScreen();
    \Idei\Usim\Support\UIStateManager::clearClientActiveModal();

    $regUi = uiScenario($this, Register::class, ['reset' => true]);
    $regUi->click('btn_toggle_invitation', [])->assertOk();
    $applyRes = $regUi->click('btn_apply_invitation', [
        'input_invitation_code' => $invitationCode,
    ]);
    $applyRes->assertOk();
    expect($applyRes->json('toast.type'))->toBe('success');

    $newEmail = 'invited.editor.' . uniqid() . '@example.com';
    $capturedCode = null;
    $regUi->action('email', 'email_verification_requested', ['email' => $newEmail])->assertOk();
    Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$capturedCode): bool {
        $capturedCode = $mail->code;
        return true;
    });

    $regUi->action('email', 'email_verification_submitted', [
        'email' => $newEmail,
        'code' => (string) $capturedCode,
    ])->assertOk();

    $invitedUsername = 'invited_ed_'.substr(uniqid(), -6);
    $regUi->action('username', 'username_verification_requested', ['username' => $invitedUsername])->assertOk();
    $regUi->component('username')->expect('verification_state')->toBe('verified');

    $submitRes = $regUi->click('btn_submit_register', [
        'name' => 'Invited Editor',
        'username' => $invitedUsername,
        'email' => $newEmail,
        'password' => 'secret1234',
        'password_confirmation' => 'secret1234',
        'input_invitation_code' => $invitationCode,
        'accept_terms' => true,
    ]);
    $submitRes->assertOk();
    expect($submitRes->json('toast.type'))->toBe('success');

    $user = User::where('email', $newEmail)->firstOrFail();
    expect($user->email_verified_at)->not->toBeNull()
        ->and($user->globalRoles()->where('name', 'editor')->exists())->toBeTrue();

    // Invitation cannot be reused
    Auth::logout();
    $regUi2 = uiScenario($this, Register::class, ['reset' => true]);
    $reuseRes = $regUi2->click('btn_apply_invitation', [
        'input_invitation_code' => $invitationCode,
    ]);
    $reuseRes->assertOk();
    expect($reuseRes->json('toast.type'))->toBe('error');
});

it('changes email in Profile requiring current password + OTP to new email and sends security notice to old email', function () {
    /** @var TestCase $this */
    Mail::fake();
    $oldEmail = 'profile.old.' . uniqid() . '@example.com';
    $newEmail = 'profile.new.' . uniqid() . '@example.com';

    $user = User::factory()->create([
        'name' => 'Profile Owner',
        'email' => $oldEmail,
        'password' => Hash::make('MySecretPass123!'),
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user);

    $ui = uiScenario($this, Profile::class, ['reset' => true]);
    $ui->component('uploader_profile')->expect('minimized')->toBeTrue();
    $ui->component('input_email')->expect('value')->toBe($oldEmail);
    $ui->component('input_new_email')->expect('verify')->toBeTrue();
    $ui->component('btn_confirm_email_change')->expect('requires_verification')->toBeTrue();

    // Initially hidden
    expect($ui->component('cnt_change_email')->data()['visible'] ?? true)->toBeFalse();

    // Open change email section
    $ui->click('btn_toggle_change_email', [])->assertOk();
    expect($ui->component('cnt_change_email')->data()['visible'] ?? true)->toBeTrue();

    // Request OTP for new email
    $capturedCode = null;
    $ui->action('input_new_email', 'email_verification_requested', ['email' => $newEmail])->assertOk();
    Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$capturedCode): bool {
        $capturedCode = $mail->code;
        return true;
    });

    // Confirm OTP
    $ui->action('input_new_email', 'email_verification_submitted', [
        'email' => $newEmail,
        'code' => (string) $capturedCode,
    ])->assertOk();

    // Wrong current password must be rejected
    $wrongPassRes = $ui->click('btn_confirm_email_change', [
        'input_current_password' => 'WrongPassword!',
        'input_new_email' => $newEmail,
    ]);
    $wrongPassRes->assertOk();
    expect($wrongPassRes->json('toast.type'))->toBe('error');
    expect($user->fresh()->email)->toBe($oldEmail);

    // Correct current password + verified new email updates email and notifies old address
    $okRes = $ui->click('btn_confirm_email_change', [
        'input_current_password' => 'MySecretPass123!',
        'input_new_email' => $newEmail,
    ]);
    $okRes->assertOk();
    expect($okRes->json('toast.type'))->toBe('success');

    $user->refresh();
    expect($user->email)->toBe($newEmail)
        ->and($user->email_verified_at)->not->toBeNull();

    Mail::assertSent(EmailChangedNoticeMail::class, function (EmailChangedNoticeMail $mail) use ($oldEmail, $newEmail): bool {
        return $mail->hasTo($oldEmail) && $mail->newEmail === $newEmail;
    });

    $ui->component('input_email')->expect('value')->toBe($newEmail);
    $ui->component('cnt_change_email')->expect('visible')->toBeFalse();
});

it('changes password inline in Profile using current, new, and repeat password', function () {
    /** @var TestCase $this */
    $user = User::factory()->create([
        'name' => 'Password Owner',
        'email' => 'pwd.owner.' . uniqid() . '@example.com',
        'password' => Hash::make('OldSecret123!'),
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user);

    $ui = uiScenario($this, Profile::class, ['reset' => true]);
    expect($ui->component('cnt_change_password')->data()['visible'] ?? true)->toBeFalse();

    // Open change password section
    $ui->click('btn_change_password', [])->assertOk();
    expect($ui->component('cnt_change_password')->data()['visible'] ?? true)->toBeTrue();

    // Wrong current password
    $wrongCur = $ui->click('btn_confirm_password_change', [
        'input_pwd_current' => 'WrongCurrent!',
        'input_pwd_new' => 'NewSecret456!',
        'input_pwd_confirmation' => 'NewSecret456!',
    ]);
    $wrongCur->assertOk();
    expect($wrongCur->json('toast.type'))->toBe('error');

    // Mismatched confirmation
    $mismatch = $ui->click('btn_confirm_password_change', [
        'input_pwd_current' => 'OldSecret123!',
        'input_pwd_new' => 'NewSecret456!',
        'input_pwd_confirmation' => 'Different789!',
    ]);
    $mismatch->assertOk();
    expect($mismatch->json('toast.type'))->toBe('error');

    // Valid password change
    $ok = $ui->click('btn_confirm_password_change', [
        'input_pwd_current' => 'OldSecret123!',
        'input_pwd_new' => 'NewSecret456!',
        'input_pwd_confirmation' => 'NewSecret456!',
    ]);
    $ok->assertOk();
    expect($ok->json('toast.type'))->toBe('success');

    $user->refresh();
    expect(Hash::check('NewSecret456!', (string) $user->password))->toBeTrue()
        ->and(Hash::check('OldSecret123!', (string) $user->password))->toBeFalse();
    expect($ui->component('cnt_change_password')->data()['visible'] ?? true)->toBeFalse();
});

it('closes Login modal and navigates cleanly to ForgotPassword via SPA', function () {
    /** @var TestCase $this */
    Auth::logout();
    \Idei\Usim\Support\UIStateManager::clearClientCurrentScreen();
    \Idei\Usim\Support\UIStateManager::clearClientActiveModal();

    $ui = uiScenario($this, \App\UI\Screens\Menu::class, ['parent' => 'menu']);
    $ui->action('user_menu', 'showScreen', [
        'screen' => \App\UI\Screens\Auth\Login::class,
        'modal' => true,
    ])->assertOk();

    $navRes = $ui->click('btn_forgot_password', []);
    $navRes->assertOk();

    expect($navRes->json('action'))->toBe('close_modal')
        ->and($navRes->json('navigate.url'))->toBe(\App\UI\Screens\Auth\ForgotPassword::getRoutePath());
});
