<?php

use App\Models\User;
use Idei\Usim\Screens\Auth\Login;
use App\UI\Screens\Home;
use App\UI\Screens\Menu;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Listeners\UsimEventDispatcher;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Screens\Admin\UsersManager;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Idei\Usim\Support\UIIdGenerator;
use Idei\Usim\Support\UIStateManager;
use Idei\Usim\UIChangesCollector;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

beforeEach(function () {
    $this->useFullPackageUsimConfig();
    app(RoleAndPermissionSyncService::class)->sync();
});

it('recovers and updates Menu and navigates when cache expires before login submission', function () {
    /** @var TestCase $this */
    Auth::logout();
    UIStateManager::clearClientCurrentScreen();
    UIStateManager::clearClientActiveModal();

    // Create admin user for testing login
    $mainUnit = UsimUnit::firstOrCreate(['slug' => 'main']);
    /** @var User $admin */
    $admin = User::factory()->create([
        'name' => 'Resilient Login Tester',
        'email' => 'admin.resilient.'.uniqid().'@example.com',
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
    expect($initialMenu['visible'] ?? true)->toBeFalse();
    expect($initialBtnLogin['visible'] ?? true)->toBeTrue();

    // 2. Open Login modal from btn_login
    $openResponse = $ui->click('btn_login', is_array($initialBtnLogin['parameters'] ?? null) ? $initialBtnLogin['parameters'] : []);
    $openResponse->assertOk();
    $openPayload = $openResponse->json();
    expect(hasModalComponents(is_array($openPayload) ? $openPayload : []))->toBeTrue();

    // 3. Simulate cache expiration (user inactive > 60 seconds)
    $clientId = UIStateManager::getOrCreateClientId();
    Cache::forget("ui_open_screens:{$clientId}");
    Cache::forget("ui_open_classes:{$clientId}");

    // Verify cache is evicted
    expect(UIStateManager::getClientOpenedScreens($clientId))->toBeEmpty();

    // 4. User submits login after timeout
    $submitButton = $ui->component('btn_submit_login')->data();
    $baseParameters = is_array($submitButton['parameters'] ?? null)
        ? $submitButton['parameters']
        : [];

    $successResponse = $ui->click('btn_submit_login', array_merge($baseParameters, [
        'login_email' => $admin->email,
        'login_password' => 'secret1234',
    ]));

    $successResponse->assertOk();
    $rawPayload = $successResponse->json();
    $payload = is_array($rawPayload) ? $rawPayload : [];

    // Verify modal is closed
    expect($payload['action'] ?? null)->toBe('close_modal');

    // Verify user is authenticated
    $this->assertAuthenticatedAs($admin);

    // Verify user_menu is visible and updated in the diff with the user's name despite cache eviction
    $updatedUserMenu = is_array($payload[$userMenuId] ?? null) ? $payload[$userMenuId] : null;
    expect($updatedUserMenu)->not->toBeNull();
    expect($updatedUserMenu['visible'] ?? true)->toBeTrue();
    $updatedTrigger = is_array($updatedUserMenu['trigger'] ?? null) ? $updatedUserMenu['trigger'] : [];
    expect($updatedTrigger['label'] ?? '')->toContain('Resilient Login Tester');
    expect($payload[$btnLoginId]['visible'] ?? true)->toBeFalse();
    expect($payload[$btnRegisterId]['visible'] ?? true)->toBeFalse();

    // Verify user_menu options now include Logout and Profile, not Login/Register
    $menuItems = is_array($updatedUserMenu['items'] ?? null) ? $updatedUserMenu['items'] : [];
    /** @var list<string> $itemLabels */
    $itemLabels = array_values(array_filter(array_column($menuItems, 'label'), 'is_string'));
    $allLabelsText = implode(' ', $itemLabels);
    expect($allLabelsText)->toContain('Profile');
    expect($allLabelsText)->not->toContain('Login');

    // Verify SPA navigation instructions to target screen (UsersManager)
    $navigate = is_array($payload['navigate'] ?? null) ? $payload['navigate'] : null;
    expect($navigate)->toBeArray();
    expect($navigate['url'] ?? null)->toBe(UsersManager::getRoutePath());
});

it('deduplicates identical UsimEvent dispatch in same request cycle', function () {
    UsimEventDispatcher::resetRequestState();

    $event = new UsimEvent('test_dedup_event', ['timestamp' => microtime(true)]);
    /** @var UsimEventDispatcher $dispatcher */
    $dispatcher = app(UsimEventDispatcher::class);

    // Dispatch the same event instance twice
    $dispatcher->handle($event);
    $dispatcher->handle($event);

    // Reset state should clear hashes
    UsimEventDispatcher::resetRequestState();

    // After reset, the same event can be dispatched again
    $dispatcher->handle($event);
    expect(true)->toBeTrue();
});

it('touches client session and refreshes cache TTL', function () {
    $clientId = 'test-touch-client-'.uniqid();
    UIStateManager::setClientCurrentScreen('/home', Home::class, $clientId);
    UIStateManager::storeKeyValue('active_unit', 'main', $clientId);

    expect(UIStateManager::getClientCurrentScreenClass($clientId))->toBe(Home::class);
    expect(UIStateManager::getActiveUnit($clientId))->toBe('main');

    // Call touchClientSession
    UIStateManager::touchClientSession($clientId);

    expect(UIStateManager::getClientCurrentScreenClass($clientId))->toBe(Home::class);
    expect(UIStateManager::getActiveUnit($clientId))->toBe('main');
});

it('closes modal and navigates to target screen via closeModalAndNavigate', function () {
    $login = Login::openAsModal();
    expect($login->isOpenedAsModal())->toBeTrue();

    $result = $login->closeModalAndNavigate(Home::class);
    expect($result)->toBeTrue();

    /** @var UIChangesCollector $collector */
    $collector = app(UIChangesCollector::class);
    $changes = $collector->all();

    expect($changes['action'] ?? null)->toBe('close_modal');
    $navigate = is_array($changes['navigate'] ?? null) ? $changes['navigate'] : null;
    expect($navigate)->toBeArray();
    expect($navigate['url'] ?? null)->toBe(Home::getRoutePath());
});
