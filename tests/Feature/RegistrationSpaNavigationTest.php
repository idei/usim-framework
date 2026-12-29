<?php

use App\Models\User;
use Idei\Usim\Screens\Auth\Profile;
use Idei\Usim\Screens\Auth\Register;
use App\UI\Screens\Home;
use App\UI\Screens\Menu;
use Idei\Usim\Screens\Registered;
use Idei\Usim\Mail\EmailVerificationCodeMail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

beforeEach(function () {
    $this->useFullPackageUsimConfig();
    app(\Idei\Usim\Support\RoleAndPermissionSyncService::class)->sync();
});

it('executes full SPA registration sequence with OTP verification and opens Profile modal with minimized uploader', function () {
    Auth::logout();
    \Idei\Usim\Support\UIStateManager::clearClientCurrentScreen();
    \Idei\Usim\Support\UIStateManager::clearClientActiveModal();
    Mail::fake();

    // 1. Initial menu load (as in Home landing)
    $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);

    // 2. Open Register modal from btn_register
    $openResponse = $ui->action('btn_register', 'showScreen', [
        'screen' => Register::class,
        'modal' => true,
    ]);
    $openResponse->assertOk();
    expect(hasModalComponents($openResponse->json()))->toBeTrue();

    // 3. Open LegalTerms modal
    $termsResponse = $ui->click('btn_terms', []);
    $termsResponse->assertOk();

    config(['usim.units.registration_mode' => 'lobby']);

    // 4. Verify email via OTP
    $email = 'spa.register.' . uniqid() . '@example.com';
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

    // 4b. Verify username availability
    $username = 'juan_spa_'.substr(uniqid(), -6);
    $ui->action('username', 'username_verification_requested', ['username' => $username])->assertOk();
    $ui->component('username')->expect('verification_state')->toBe('verified');

    // 5. Submit registration
    $submitButton = $ui->component('btn_submit_register')->data();
    $baseParameters = is_array($submitButton['parameters'] ?? null)
        ? $submitButton['parameters']
        : [];

    $submitResponse = $ui->click('btn_submit_register', array_merge($baseParameters, [
        'name' => 'Juan Diego Olivares',
        'username' => $username,
        'email' => $email,
        'password' => 'secret1234',
        'password_confirmation' => 'secret1234',
        'accept_terms' => true,
    ]));

    $submitResponse->assertOk();
    $payload = $submitResponse->json();

    // Verification: Must be 100% SPA, NO redirect()
    expect($payload['redirect'] ?? null)->toBeNull();

    // Verification: Closes modal and shows toast
    expect($payload['action'] ?? null)->toBe('close_modal');
    expect($payload['toast']['type'] ?? null)->toBe('success');

    // Verification: SPA Navigation instructions
    expect($payload['navigate'] ?? null)->toBeArray();
    expect($payload['navigate']['url'])->toBe(Registered::getRoutePath());
    expect($payload['clear_container'] ?? null)->not->toBeNull();

    $slotContainerId = $payload['navigate']['slot_container_id'] ?? $payload['clear_container'];
    $expectedLayout = (string) Registered::getLayoutClass();
    $expectedSlotId = \Idei\Usim\Support\UIIdGenerator::generateFromName($expectedLayout, 'content_container');
    expect($slotContainerId)->toBe($expectedSlotId);

    // Verification: Contains Registered screen root container and child components
    $registeredContainer = null;
    $registeredChildren = [];

    foreach ($payload as $key => $comp) {
        if (!is_array($comp) || !isset($comp['type'])) {
            continue;
        }

        if ($comp['type'] === 'container' && ($comp['parent'] ?? null) == $slotContainerId) {
            $registeredContainer = $comp;
            $registeredContainer['_key'] = $key;
        } elseif (($comp['parent'] ?? null) != $slotContainerId && isset($comp['name'])) {
            if (
                str_starts_with($comp['name'], 'lbl_registered_')
                || str_starts_with($comp['name'], 'cnt_registered_')
                || str_starts_with($comp['name'], 'btn_registered_')
            ) {
                $registeredChildren[] = $comp;
            }
        }
    }

    expect($registeredContainer)->not->toBeNull();
    expect($registeredChildren)->toHaveCount(9);

    /** @var TestCase $this */
    $user = User::where('email', $email)->firstOrFail();
    expect($user->email_verified_at)->not->toBeNull();
    $this->assertAuthenticatedAs($user);

    $userMenuId = \Idei\Usim\Support\UIIdGenerator::generateFromName(Menu::class, 'user_menu');
    $userMenu = $payload[$userMenuId] ?? null;
    expect($userMenu)->not->toBeNull();
    expect($userMenu['trigger']['label'] ?? '')->toContain('Juan Diego Olivares');

    // 6. Open Profile modal from updated user_menu
    $profileResponse = $ui->action('user_menu', 'showScreen', [
        'screen' => Profile::class,
        'modal' => true,
    ]);
    $profileResponse->assertOk();
    $profilePayload = $profileResponse->json();
    expect(hasModalComponents($profilePayload))->toBeTrue();

    $inputEmail = findComponentByName($profilePayload, 'input_email');
    $inputName = findComponentByName($profilePayload, 'input_name');
    $uploader = findComponentByName($profilePayload, 'uploader_profile');

    expect($inputEmail)->not->toBeNull()
        ->and($inputEmail['value'])->toBe($email)
        ->and($inputName)->not->toBeNull()
        ->and($inputName['value'])->toBe('Juan Diego Olivares')
        ->and($uploader)->not->toBeNull()
        ->and($uploader['minimized'])->toBeTrue();

    // 7. Confirm logout from user_menu via SPA without redirect
    $logoutResponse = $ui->action('user_menu', 'confirm_logout', []);
    $logoutResponse->assertOk();
    $logoutPayload = $logoutResponse->json();
    expect($logoutPayload['redirect'] ?? null)->toBeNull();
    expect($logoutPayload['toast']['type'] ?? null)->toBe('success');
    expect($logoutPayload['navigate'] ?? null)->toBeArray();
    expect($logoutPayload['navigate']['url'])->toBe(Home::getRoutePath());
    expect(Auth::check())->toBeFalse();

    $loggedOutUserMenu = $logoutPayload[$userMenuId] ?? null;
    expect($loggedOutUserMenu)->not->toBeNull();
    expect($loggedOutUserMenu['visible'] ?? true)->toBeFalse();
    $btnLoginId = \Idei\Usim\Support\UIIdGenerator::generateFromName(Menu::class, 'btn_login');
    $btnRegisterId = \Idei\Usim\Support\UIIdGenerator::generateFromName(Menu::class, 'btn_register');
    expect($logoutPayload[$btnLoginId]['visible'] ?? true)->toBeTrue();
    expect($logoutPayload[$btnRegisterId]['visible'] ?? true)->toBeTrue();
});
