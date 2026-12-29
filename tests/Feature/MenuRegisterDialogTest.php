<?php

use App\Models\User;
use Idei\Usim\Screens\Auth\Register;
use App\UI\Screens\Home;
use App\UI\Screens\Menu;
use Idei\Usim\Mail\EmailVerificationCodeMail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

it('opens register modal from guest menu', function () {
    $originalLocale = app()->getLocale();

    config(['usim.units.registration_mode' => 'lobby']);

    foreach (['en', 'es'] as $locale) {
        app()->setLocale($locale);
        $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);

        $response = $ui->action('btn_register', 'showScreen', ['screen' => Register::class, 'modal' => true]);
        $response->assertOk();

        $payload = $response->json();

        expect(hasModalComponents($payload))->toBeTrue();
        expect(modalPayloadHasNamedComponent($payload, 'idei_usim_screens_auth_register'))->toBeTrue();

        $ui->component('name')->expect('type')->toBe('input');
        $ui->component('email')->expect('type')->toBe('input');
        $ui->component('email')->expect('verify')->toBeTrue();
        $ui->component('password')->expect('type')->toBe('input');
        $ui->component('btn_submit_register')->expect('action')->toBe('submit_register');
        $ui->component('btn_submit_register')->expect('requires_verification')->toBeTrue();
        $ui->assertNoIssues();
    }

    app()->setLocale($originalLocale);
});

it('verifies email via OTP inside register modal and creates a verified user', function () {
    /** @var \Tests\TestCase $this */
    $originalLocale = app()->getLocale();

    app(\Idei\Usim\Support\RoleAndPermissionSyncService::class)->sync();

    config(['usim.units.registration_mode' => 'lobby']);

    foreach (['en', 'es'] as $locale) {
        Auth::logout();
        \Idei\Usim\Support\UIStateManager::clearClientCurrentScreen();
        \Idei\Usim\Support\UIStateManager::clearClientActiveModal();
        app()->setLocale($locale);
        Mail::fake();

        $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);
        $openResponse = $ui->action('btn_register', 'showScreen', ['screen' => Register::class, 'modal' => true]);
        $openResponse->assertOk();

        $email = "register.modal.{$locale}@example.com";

        $capturedCode = null;
        $ui->action('email', 'email_verification_requested', ['email' => $email])->assertOk();
        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$capturedCode): bool {
            $capturedCode = $mail->code;
            return true;
        });

        expect($capturedCode)->toBeString()->toHaveLength(6);

        $ui->action('email', 'email_verification_submitted', [
            'email' => $email,
            'code' => (string) $capturedCode,
        ])->assertOk();

        $ui->component('email')->expect('verification_state')->toBe('verified');
        $ui->component('email')->expect('readonly')->toBeTrue();

        $username = "reg_modal_{$locale}_01";
        $ui->action('username', 'username_verification_requested', ['username' => $username])->assertOk();
        $ui->component('username')->expect('verification_state')->toBe('verified');
        $ui->component('username')->expect('readonly')->toBeTrue();

        $submitButton = $ui->component('btn_submit_register')->data();
        $baseParameters = is_array($submitButton['parameters'] ?? null)
            ? $submitButton['parameters']
            : [];

        $submitResponse = $ui->click('btn_submit_register', array_merge($baseParameters, [
            'name' => 'Register Modal User',
            'username' => $username,
            'email' => $email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'accept_terms' => true,
        ]));

        $submitResponse->assertOk();
        $expectedRedirect = config('usim.roles.registered.home_screen', Home::class)::getRoutePath();
        $targetRedirect = $submitResponse->json('navigate.url') ?? $submitResponse->json('redirect');
        expect($targetRedirect)->toBe($expectedRedirect);
        expect($submitResponse->json('toast.type'))->toBe('success');

        $user = User::where('email', $email)->firstOrFail();

        expect($user->email_verified_at)->not->toBeNull();
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', ['email' => $email]);

        $ui->assertNoIssues();
    }

    app()->setLocale($originalLocale);
});

it('revokes auth token, emits clear_auth on logout, and allows canceling register modal even if stale token is sent', function () {
    /** @var \Tests\TestCase $this */
    $user = User::factory()->create();
    $authSession = app(\Idei\Usim\Contracts\AuthSessionServiceInterface::class);
    $token = $authSession->issueToken($user);

    expect(\Laravel\Sanctum\PersonalAccessToken::findToken($token))->not->toBeNull();

    $collector = app(\Idei\Usim\UIChangesCollector::class);
    $collector->reset();
    $authSession->logout($user);

    expect(\Laravel\Sanctum\PersonalAccessToken::findToken($token))->toBeNull()
        ->and($collector->get('clear_auth'))->toBeTrue();

    $clientId = 'logout-register-cancel-client';
    $storageHeader = json_encode(['store_token' => $token]);

    $openResponse = $this->withHeaders([
        'X-UI-Client-Id' => $clientId,
        'X-USIM-Storage' => $storageHeader,
    ])->getJson('/api/ui/menu?parent=menu');
    $openResponse->assertOk();

    $registerBtnId = null;
    foreach ($openResponse->json() as $id => $component) {
        if (is_array($component) && ($component['name'] ?? null) === 'btn_register') {
            $registerBtnId = (int) $id;
            break;
        }
    }
    expect($registerBtnId)->not->toBeNull();

    $modalOpen = $this->withHeaders([
        'X-UI-Client-Id' => $clientId,
        'X-USIM-Storage' => $storageHeader,
    ])->postJson('/api/ui-event', [
        'component_id' => $registerBtnId,
        'event' => 'click',
        'action' => 'showScreen',
        'parameters' => ['screen' => Register::class, 'modal' => true],
    ]);
    $modalOpen->assertOk();

    $cancelButtonId = null;
    foreach ($modalOpen->json() as $id => $component) {
        if (is_array($component) && ($component['name'] ?? null) === 'btn_cancel_register') {
            $cancelButtonId = (int) $id;
            break;
        }
    }
    expect($cancelButtonId)->not->toBeNull();

    $cancelResponse = $this->withHeaders([
        'X-UI-Client-Id' => $clientId,
        'X-USIM-Storage' => $storageHeader,
    ])->postJson('/api/ui-event', [
        'component_id' => $cancelButtonId,
        'event' => 'click',
        'action' => 'close_register_dialog',
        'parameters' => [],
    ]);

    $cancelResponse->assertOk();
    expect($cancelResponse->json('action'))->toBe('close_modal')
        ->and($cancelResponse->json('abort'))->toBeNull();
});
