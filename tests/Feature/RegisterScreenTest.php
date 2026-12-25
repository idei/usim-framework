<?php

use App\Models\User;
use Idei\Usim\Screens\Auth\Register;
use Idei\Usim\Mail\EmailVerificationCodeMail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    app(\Idei\Usim\Support\RoleAndPermissionSyncService::class)->sync();
});

it('loads register screen with declarative layout and verifiable email input', function () {
    /** @var \Tests\TestCase $this */
    $uiResponse = getScreenJson($this, Register::class);
    $uiResponse->assertOk();

    $payload = $uiResponse->json();

    $wrapper = findComponentByName($payload, 'register_wrapper');
    $name = findComponentByName($payload, 'name');
    $uploader = findComponentByName($payload, 'uploader_profile');
    $email = findComponentByName($payload, 'email');
    $password = findComponentByName($payload, 'password');
    $passwordConfirmation = findComponentByName($payload, 'password_confirmation');
    $acceptTerms = findComponentByName($payload, 'accept_terms');
    $submitBtn = findComponentByName($payload, 'btn_submit_register');
    $cancelBtn = findComponentByName($payload, 'btn_cancel_register');

    expect($wrapper)->not->toBeNull()
        ->and($wrapper['width'] ?? null)->toBe('min(500px, 92vw)')
        ->and($name)->not->toBeNull()
        ->and($name['type'])->toBe('input')
        ->and($uploader)->not->toBeNull()
        ->and($uploader['type'])->toBe('uploader')
        ->and($uploader['minimized'])->toBeTrue()
        ->and($email)->not->toBeNull()
        ->and($email['type'])->toBe('input')
        ->and($email['verify'])->toBeTrue()
        ->and($password)->not->toBeNull()
        ->and($password['type'])->toBe('input')
        ->and($password['password_rules'] ?? null)->toBeArray()
        ->and($passwordConfirmation)->toBeNull()
        ->and($acceptTerms)->not->toBeNull()
        ->and($acceptTerms['type'])->toBe('checkbox')
        ->and($submitBtn)->not->toBeNull()
        ->and($submitBtn['action'])->toBe('submit_register')
        ->and($submitBtn['requires_verification'])->toBeTrue()
        ->and($cancelBtn)->not->toBeNull()
        ->and($cancelBtn['action'])->toBe('close_register_dialog');
});

it('shows error when terms are not accepted', function () {
    /** @var \Tests\TestCase $this */
    $uiResponse = getScreenJson($this, Register::class);
    $uiResponse->assertOk();
    $componentId = serviceRootComponentId($uiResponse->json());

    $response = $this->postJson('/api/ui-event', [
        'component_id' => $componentId,
        'event' => 'click',
        'action' => 'submit_register',
        'parameters' => [
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
            'accept_terms' => false,
        ],
    ]);

    $response->assertOk();
    expect($response->json('toast'))->toBeArray()
        ->and($response->json('toast.type'))->toBe('error')
        ->and($response->json('redirect'))->toBeNull();
});

it('rejects registration when email has not been verified via OTP', function () {
    /** @var \Tests\TestCase $this */
    $ui = uiScenario($this, Register::class, ['reset' => true]);

    $response = $ui->click('btn_submit_register', [
        'name' => 'Unverified User',
        'email' => 'unverified_' . uniqid() . '@example.com',
        'password' => 'secret1234',
        'password_confirmation' => 'secret1234',
        'accept_terms' => true,
    ]);

    $response->assertOk();
    expect($response->json('toast.type'))->toBe('error')
        ->and(Auth::check())->toBeFalse();
});

it('shows validation error when passwords do not match after OTP verification', function () {
    /** @var \Tests\TestCase $this */
    Mail::fake();
    $ui = uiScenario($this, Register::class, ['reset' => true]);
    $email = 'mismatch_' . uniqid() . '@example.com';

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

    $response = $ui->click('btn_submit_register', [
        'name' => 'John Doe',
        'email' => $email,
        'password' => 'secret1234',
        'password_confirmation' => 'different_password',
        'accept_terms' => true,
    ]);

    $response->assertOk();
    expect($response->json('toast'))->toBeArray()
        ->and($response->json('toast.type'))->toBe('error')
        ->and($response->json('redirect'))->toBeNull();
});

it('registers user successfully with verified email, establishes session and redirects', function () {
    /** @var \Tests\TestCase $this */
    Mail::fake();
    $ui = uiScenario($this, Register::class, ['reset' => true]);
    $email = 'newuser_' . uniqid() . '@example.com';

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

    $username = 'new_user_'.substr(uniqid(), -6);
    $ui->action('username', 'username_verification_requested', ['username' => $username])->assertOk();
    $ui->component('username')->expect('verification_state')->toBe('verified');

    $response = $ui->click('btn_submit_register', [
        'name' => 'New User',
        'username' => $username,
        'email' => $email,
        'password' => 'password123',
        'accept_terms' => true,
    ]);

    $response->assertOk();
    expect($response->json('toast.type'))->toBe('success');

    $user = User::where('email', $email)->first();
    expect($user)->not->toBeNull()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Auth::check())->toBeTrue()
        ->and(Auth::id())->toBe($user->id);
});

it('displays dynamic password policy help_text and enforces configured password format on Register', function () {
    /** @var \Tests\TestCase $this */
    config([
        'usim.identity.password.min_length' => 10,
        'usim.identity.password.require_uppercase' => true,
        'usim.identity.password.require_numbers' => true,
    ]);

    $ui = uiScenario($this, Register::class, ['reset' => true]);

    $passwordData = $ui->component('password')->data();
    expect($passwordData['minlength'] ?? null)->toBe(10)
        ->and((string) ($passwordData['help_text'] ?? ''))->toContain('10')
        ->and($passwordData['password_rules']['min_length'] ?? null)->toBe(10)
        ->and($passwordData['password_rules']['require_uppercase'] ?? false)->toBeTrue()
        ->and($passwordData['password_rules']['require_numbers'] ?? false)->toBeTrue();

    // Username input propagates configured pattern & length from config/usim.php into client-agnostic JSON
    $usernameData = $ui->component('username')->data();
    expect($usernameData['pattern'] ?? null)->toBe('^[a-z0-9][a-z0-9_]*$')
        ->and($usernameData['minlength'] ?? null)->toBe(5);

    // Empty result label stays hidden by default to avoid vertical gap before footer buttons
    expect($ui->component('lbl_register_result')->data()['visible'] ?? true)->toBeFalse();

    // Submitting a weak password fails format validation before registration
    $weakRes = $ui->click('btn_submit_register', [
        'name' => 'Weak Pass User',
        'username' => 'weak_pass_01',
        'email' => 'weak@example.com',
        'password' => 'lowercaseonly',
        'password_confirmation' => 'lowercaseonly',
        'accept_terms' => true,
    ]);
    $weakRes->assertOk();
    expect($weakRes->json('toast.type'))->toBe('error');
});

it('handles cancel by navigating to home when not a modal', function () {
    /** @var \Tests\TestCase $this */
    $uiResponse = getScreenJson($this, Register::class);
    $uiResponse->assertOk();
    $componentId = serviceRootComponentId($uiResponse->json());

    $response = $this->postJson('/api/ui-event', [
        'component_id' => $componentId,
        'event' => 'click',
        'action' => 'close_register_dialog',
        'parameters' => [],
    ]);

    $response->assertOk();
});
