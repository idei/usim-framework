<?php

declare(strict_types=1);

use App\Models\User;
use Idei\Usim\Console\Commands\Support\Install\InstallConfigPatcher;
use Idei\Usim\Console\Commands\Support\Install\InstallPlan;
use Idei\Usim\Console\Commands\Support\InstallUserPolicyConfigurator;
use Idei\Usim\Contracts\DeviceApiKeyServiceInterface;
use Idei\Usim\Contracts\PersonalDeviceServiceInterface;
use Idei\Usim\Contracts\Repositories\DeviceRepositoryInterface;
use Idei\Usim\Contracts\ScreenAuthorizerInterface;
use Idei\Usim\DTOs\Persistence\DeviceRecord;
use Idei\Usim\Screens\Admin\DevicesManager;
use Idei\Usim\Screens\Auth\PersonalDevicesDialog;
use Idei\Usim\Screens\Auth\Profile;
use Idei\Usim\Screens\Device\DevicePairingScreen;
use Idei\Usim\Support\DeviceDelegatedContext;
use Idei\Usim\Support\DevicePairingManager;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

beforeEach(function () {
    $this->useFullPackageUsimConfig();
    DeviceDelegatedContext::clear();
    config([
        'usim.devices_enabled' => true,
        'usim.devices_policy.pairing_enabled' => true,
        'usim.devices_policy.api_keys_enabled' => true,
        'usim.devices_policy.personal_devices_enabled' => true,
        'usim.devices_policy.allow_self_pairing' => true,
        'usim.devices_policy.allow_assisted_pairing' => true,
    ]);
    \Idei\Usim\Models\UsimUnit::firstOrCreate(['slug' => 'main'], ['type' => 'system']);
    app(RoleAndPermissionSyncService::class)->sync();
});

afterEach(function () {
    DeviceDelegatedContext::clear();
});

it('authenticates headless IoT API keys via usim.device middleware and enforces role/feature gating', function (): void {
    Route::middleware('usim.device:sensor')->get('/api/_test/iot/telemetry', static function () {
        return response()->json([
            'ok' => true,
            'device' => Auth::guard('device')->user()?->getAttribute('name'),
        ]);
    });

    $devices = app(DeviceRepositoryInterface::class);
    $apiKeys = app(DeviceApiKeyServiceInterface::class);

    $sensor = $devices->upsert(new DeviceRecord(
        name: 'Roof Sensor 01',
        unitSlugs: ['main'],
        roles: ['sensor'],
        provisioningMode: 'api_key',
    ));
    $kiosk = $devices->upsert(new DeviceRecord(
        name: 'Lobby TV',
        unitSlugs: ['main'],
        roles: ['smart_tv'],
        provisioningMode: 'api_key',
    ));

    $sensorKey = $apiKeys->issue($sensor->identifier())['plain_text_key'];
    $kioskKey = $apiKeys->issue($kiosk->identifier())['plain_text_key'];

    // Missing credentials -> 401
    $this->getJson('/api/_test/iot/telemetry')->assertStatus(401);

    // Valid X-API-Key with required role -> 200
    $this->withHeader('X-API-Key', $sensorKey)
        ->getJson('/api/_test/iot/telemetry')
        ->assertOk()
        ->assertJson(['ok' => true, 'device' => 'Roof Sensor 01']);

    // Valid Bearer header also works -> 200
    $this->withHeader('Authorization', 'Bearer '.$sensorKey)
        ->getJson('/api/_test/iot/telemetry')
        ->assertOk();

    // Wrong role (smart_tv lacks sensor) -> 403
    $this->withHeader('X-API-Key', $kioskKey)
        ->getJson('/api/_test/iot/telemetry')
        ->assertStatus(403);

    // Revoked key -> 401
    $apiKeys->revoke($sensor->identifier());
    $this->withHeader('X-API-Key', $sensorKey)
        ->getJson('/api/_test/iot/telemetry')
        ->assertStatus(401);

    // Disabled devices module -> 404
    config(['usim.devices_enabled' => false]);
    $this->withHeader('X-API-Key', $kioskKey)
        ->getJson('/api/_test/iot/telemetry')
        ->assertStatus(404);
});

it('enforces scoped delegated identity for personal devices even when owned by root', function (): void {
    /** @var TestCase $this */
    $root = $this->createRootUser();
    $pairing = app(DevicePairingManager::class);
    $personalService = app(PersonalDeviceServiceInterface::class);

    $pin = $pairing->initiate()['pin'];
    $paired = $personalService->pairPersonalDevice(
        ownerUserId: $root->id,
        pin: $pin,
        deviceName: 'Root VR Headset',
        scopes: ['home.access', 'device.personal.activity'],
        actingUserId: $root->id,
    );

    expect($paired['success'])->toBeTrue();
    $deviceToken = (string) $paired['device']?->deviceToken;
    expect($deviceToken)->not->toBe('');

    Route::middleware('usim.device')->get('/api/_test/personal/whoami', static function () {
        $authorizer = app(ScreenAuthorizerInterface::class);
        $user = Auth::user();

        return response()->json([
            'user_id' => Auth::id(),
            'audit' => DeviceDelegatedContext::auditMetadata(),
            'can_home' => $authorizer->can($user, 'home.access'),
            'can_admin_users' => $authorizer->can($user, 'admin.users_manager.access'),
            'can_manage_roles' => $authorizer->can($user, 'manage.roles'),
            'can_change_email' => $authorizer->can($user, 'auth.change_email'),
        ]);
    });

    $resp = $this->withHeader('Authorization', 'Bearer '.$deviceToken)
        ->getJson('/api/_test/personal/whoami')
        ->assertOk();

    expect($resp->json('user_id'))->toBe($root->id)
        ->and($resp->json('audit.delegated'))->toBeTrue()
        ->and($resp->json('audit.device_name'))->toBe('Root VR Headset')
        ->and($resp->json('audit.owner_user_id'))->toBe($root->id)
        ->and($resp->json('can_home'))->toBeTrue()
        ->and($resp->json('can_admin_users'))->toBeFalse()
        ->and($resp->json('can_manage_roles'))->toBeFalse()
        ->and($resp->json('can_change_email'))->toBeFalse();
});

it('supports creating api_key devices and generating/revoking keys in DevicesManager', function (): void {
    /** @var TestCase $this */
    $root = $this->createRootUser();
    $this->actingAs($root);

    $ui = uiScenario($this, DevicesManager::class, ['reset' => true]);

    $ui->click('btn_new');
    $ui->click('btn_save', [
        'input_name' => 'Greenhouse Moisture Node',
        'sel_scope' => 'institutional',
        'sel_provisioning_mode' => 'api_key',
        'chk_roles' => ['sensor'],
    ])->assertOk();

    expect($ui->component('cnt_api_key_section')->data()['visible'] ?? true)->toBeTrue();

    $genResp = $ui->click('btn_generate_api_key')->assertOk();
    $generatedLabel = (string) ($ui->component('lbl_generated_api_key')->data()['text'] ?? '');
    expect($generatedLabel)->toContain('usim_iot_');
    expect($genResp->json('toast.type'))->toBe('success');

    $revokeResp = $ui->click('btn_revoke_api_key')->assertOk();
    expect($revokeResp->json('toast.type'))->toBe('success');
});

it('shows PersonalDevicesDialog from Profile when enabled and supports self-pairing and revocation', function (): void {
    /** @var TestCase $this */
    $user = User::factory()->create(['name' => 'VR User']);
    $this->actingAs($user);

    // Visible in Profile when enabled
    $profileUi = uiScenario($this, Profile::class, ['reset' => true]);
    expect($profileUi->component('btn_personal_devices')->data()['visible'] ?? true)->toBeTrue();

    $openResp = $profileUi->click('btn_personal_devices')->assertOk();
    expect(hasModalComponents($openResp->json()))->toBeTrue();

    // Direct self-pairing workflow inside PersonalDevicesDialog
    $pairing = app(DevicePairingManager::class);
    $pin = $pairing->initiate()['pin'];

    $dialogUi = uiScenario($this, PersonalDevicesDialog::class, ['reset' => true]);
    $pairResp = $dialogUi->click('btn_pair_personal_device', [
        'input_device_name' => 'Quest Pro',
        'input_pin' => $pin,
    ])->assertOk();

    expect($pairResp->json('toast.type'))->toBe('success')
        ->and((string) ($dialogUi->component('lbl_devices_list')->data()['text'] ?? ''))->toContain('Quest Pro');

    $revokeValue = (string) ($dialogUi->component('sel_revoke_device')->data()['value'] ?? '');
    $dialogUi->click('btn_revoke_personal_device', ['sel_revoke_device' => $revokeValue])->assertOk();
    expect((string) ($dialogUi->component('lbl_devices_list')->data()['text'] ?? ''))->not->toContain('Quest Pro');

    // Hidden in Profile when personal devices are disabled
    config(['usim.devices_policy.personal_devices_enabled' => false]);
    $hiddenProfileUi = uiScenario($this, Profile::class, ['reset' => true]);
    $hiddenProfileUi->component('btn_personal_devices')->expect('visible')->toBeFalse();
});

it('redirects personal devices to Home instead of KioskScreen after DevicePairingScreen completes', function (): void {
    /** @var TestCase $this */
    $user = User::factory()->create(['name' => 'Assistive User']);
    $pairing = app(DevicePairingManager::class);

    $ui = uiScenario($this, DevicePairingScreen::class, ['reset' => true]);
    $pin = (string) ($ui->component('lbl_pin_display')->data()['text'] ?? '');

    $paired = app(PersonalDeviceServiceInterface::class)->pairPersonalDevice(
        ownerUserId: $user->id,
        pin: $pin,
        deviceName: 'Assistive Tablet',
        actingUserId: $user->id,
    );
    expect($paired['success'])->toBeTrue();

    $response = $ui->action('tmr_pairing_poll', 'check_status')->assertOk();
    expect($response->json('redirect'))->toBe('/home');
});

it('persists Devices v2 sub-options via usim:install flags and InstallConfigPatcher', function (): void {
    $tempDir = sys_get_temp_dir().'/usim_install_devices_v2_'.uniqid('', true);
    File::ensureDirectoryExists($tempDir);

    try {
        $cmd = Mockery::mock(Command::class);
        foreach ([
            'user-mode' => 'none',
            'with-approval' => false,
            'without-approval' => true,
            'with-devices' => true,
            'without-devices' => false,
            'with-device-api-keys' => true,
            'without-device-api-keys' => false,
            'with-personal-devices' => false,
            'without-personal-devices' => true,
            'with-i18n-management' => false,
            'without-i18n-management' => true,
            'with-invitations' => false,
            'without-invitations' => true,
            'with-username' => false,
            'without-username' => false,
            'membership-policy' => null,
            'roles' => null,
            'permissions' => null,
            'no-interaction' => true,
        ] as $name => $value) {
            $cmd->shouldReceive('option')->with($name)->andReturn($value);
        }

        $configurator = new InstallUserPolicyConfigurator;
        $plan = $configurator->resolvePlanFromCommand($cmd, inputInteractive: false);

        expect($plan)->toBeInstanceOf(InstallPlan::class)
            ->and($plan?->devicesEnabled)->toBeTrue()
            ->and($plan?->deviceApiKeysEnabled)->toBeTrue()
            ->and($plan?->personalDevicesEnabled)->toBeFalse();

        $configCopy = $tempDir.'/usim.php';
        $envCopy = $tempDir.'/.env';
        File::copy(base_path('packages/idei/usim/config/usim.php'), $configCopy);
        File::put($envCopy, "APP_NAME=Test\n");

        /** @var InstallPlan $plan */
        (new InstallConfigPatcher)->patch($configCopy, $plan);
        $configurator->applyEnv($plan, $envCopy);

        /** @var array<string, mixed> $parsed */
        $parsed = require $configCopy;
        expect($parsed['devices_enabled'])->toBeTrue()
            ->and($parsed['devices_policy']['api_keys_enabled'])->toBeTrue()
            ->and($parsed['devices_policy']['personal_devices_enabled'])->toBeFalse();

        $envContents = File::get($envCopy);
        expect($envContents)->toContain('USIM_DEVICES_ENABLED=true')
            ->and($envContents)->toContain('USIM_DEVICES_API_KEYS_ENABLED=true')
            ->and($envContents)->toContain('USIM_DEVICES_PERSONAL_ENABLED=false');
    } finally {
        File::deleteDirectory($tempDir);
    }
});
