<?php

use App\Models\User;
use Idei\Usim\Screens\Auth\Login;
use App\UI\Screens\Menu;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Screens\Admin\UsersManager;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Idei\Usim\Support\UIIdGenerator;
use Idei\Usim\Support\UIStateManager;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

beforeEach(function () {
    $this->useFullPackageUsimConfig();
    app(RoleAndPermissionSyncService::class)->sync();
});

it('updates user menu on successful SPA login and handles login_failed without redirect', function () {
    /** @var TestCase $this */
    Auth::logout();
    UIStateManager::clearClientCurrentScreen();
    UIStateManager::clearClientActiveModal();

    // Create admin user for testing login
    $mainUnit = UsimUnit::firstOrCreate(['slug' => 'main']);
    /** @var User $admin */
    $admin = User::factory()->create([
        'name' => 'Super Admin Tester',
        'email' => 'admin.spa.'.uniqid().'@example.com',
        'password' => bcrypt('secret1234'),
    ]);
    $admin->usimUnits()->sync([$mainUnit->id]);
    setPermissionsTeamId($mainUnit->id);
    $admin->assignRole('admin');
    setPermissionsTeamId(null);

    // 1. Initial menu load (guest state)
    $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);
    $userMenuId = UIIdGenerator::generateFromName(Menu::class, 'user_menu');
    $btnLoginId = UIIdGenerator::generateFromName(Menu::class, 'btn_login');
    $btnRegisterId = UIIdGenerator::generateFromName(Menu::class, 'btn_register');
    $initialMenu = $ui->component('user_menu')->data();
    $initialBtnLogin = $ui->component('btn_login')->data();
    $initialBtnRegister = $ui->component('btn_register')->data();
    expect($initialMenu['visible'] ?? true)->toBeFalse();
    expect($initialBtnLogin['visible'] ?? true)->toBeTrue();
    expect($initialBtnRegister['visible'] ?? true)->toBeTrue();

    // 2. Open Login modal from btn_login
    $openResponse = $ui->click('btn_login', $initialBtnLogin['parameters'] ?? []);
    $openResponse->assertOk();
    expect(hasModalComponents($openResponse->json()))->toBeTrue();

    // 3. Submit invalid login credentials (login_failed)
    $submitButton = $ui->component('btn_submit_login')->data();
    $baseParameters = is_array($submitButton['parameters'] ?? null)
        ? $submitButton['parameters']
        : [];

    $failedResponse = $ui->click('btn_submit_login', array_merge($baseParameters, [
        'login_email' => $admin->email,
        'login_password' => 'wrong-password-123',
    ]));

    $failedResponse->assertOk();
    $failedPayload = $failedResponse->json();
    expect($failedPayload['redirect'] ?? null)->toBeNull();
    expect($failedPayload['toast']['type'] ?? null)->toBe('error');
    expect(Auth::check())->toBeFalse();

    // 4. Submit valid login credentials (logged_user)
    $successResponse = $ui->click('btn_submit_login', array_merge($baseParameters, [
        'login_email' => $admin->email,
        'login_password' => 'secret1234',
    ]));

    $successResponse->assertOk();
    $payload = $successResponse->json();

    // Verification: 100% SPA, NO redirect()
    expect($payload['redirect'] ?? null)->toBeNull();

    // Verification: Closes modal and shows success toast
    expect($payload['action'] ?? null)->toBe('close_modal');
    expect($payload['toast']['type'] ?? null)->toBe('success');

    // Verification: User is authenticated
    $this->assertAuthenticatedAs($admin);

    // Verification: user_menu is visible and updated in the diff with the user's name
    $updatedUserMenu = $payload[$userMenuId] ?? null;
    expect($updatedUserMenu)->not->toBeNull();
    expect($updatedUserMenu['visible'] ?? true)->toBeTrue();
    expect($updatedUserMenu['trigger']['label'] ?? '')->toContain('Super Admin Tester');
    expect($payload[$btnLoginId]['visible'] ?? true)->toBeFalse();
    expect($payload[$btnRegisterId]['visible'] ?? true)->toBeFalse();

    // Verification: user_menu options now include Logout and Profile, not Login/Register
    $menuItems = $updatedUserMenu['items'] ?? [];
    $itemLabels = array_column($menuItems, 'label');
    $allLabelsText = implode(' ', $itemLabels);
    expect($allLabelsText)->toContain('Profile');
    expect($allLabelsText)->not->toContain('Login');

    // Verification: SPA navigation instructions to target screen (UsersManager)
    expect($payload['navigate'] ?? null)->toBeArray();
    expect($payload['navigate']['url'])->toBe(UsersManager::getRoutePath());

    // Verification: store_token is returned in storage payload
    expect($payload['storage'] ?? null)->toBeArray();
    $storageKey = (string) config('usim.front_store_key', 'usim-framework');
    $rawStorage = $payload['storage'][$storageKey] ?? null;
    expect($rawStorage)->not->toBeNull();
    $decodedStorage = json_decode((string) $rawStorage, true);
    expect($decodedStorage['store_token'] ?? null)->not->toBeEmpty();
});
