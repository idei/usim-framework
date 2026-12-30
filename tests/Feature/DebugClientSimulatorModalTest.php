<?php

declare(strict_types=1);

use App\Models\User;
use Idei\Usim\DTOs\ClientContext;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Screens\Debug\ClientSimulatorDialog;
use Idei\Usim\Screens\StatusBar;
use Idei\Usim\Support\UIIdGenerator;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

it('hides btn_debug_client_sim for guests and denies ClientSimulatorDialog access', function () {
    /** @var TestCase $this */
    Auth::logout();

    $statusResp = $this->getJson(screenApiUrl(StatusBar::class, ['reset' => true]));
    $statusResp->assertOk();

    $simBtn = findComponentByName($statusResp->json(), 'btn_debug_client_sim');
    expect($simBtn)->not->toBeNull()
        ->and($simBtn['visible'] ?? null)->toBeFalse();

    $dialogResp = $this->getJson(screenApiUrl(ClientSimulatorDialog::class, ['reset' => true]));
    $dialogResp->assertOk();
    expect($dialogResp->json('redirect'))->toContain('/auth/login');
});

it('hides btn_debug_client_sim and blocks ClientSimulatorDialog for authenticated users without debug permission', function () {
    /** @var TestCase $this */
    $unit = UsimUnit::firstOrCreate(['slug' => 'main']);
    $user = User::factory()->create(['email' => 'nodebug.sim.'.uniqid().'@example.com']);
    $user->usimUnits()->sync([$unit->id]);
    $this->actingAs($user);

    $statusResp = $this->getJson(screenApiUrl(StatusBar::class, ['reset' => true]));
    $statusResp->assertOk();

    $simBtn = findComponentByName($statusResp->json(), 'btn_debug_client_sim');
    expect($simBtn)->not->toBeNull()
        ->and($simBtn['visible'] ?? null)->toBeFalse();

    $openResp = $this->postJson('/api/ui-event', [
        'component_id' => UIIdGenerator::generateFromName(StatusBar::class, 'btn_debug_client_sim'),
        'event' => 'click',
        'action' => 'open_debug_client_sim',
        'parameters' => [],
    ]);
    $openResp->assertOk();
    expect(findComponentByName($openResp->json(), 'sel_platform'))->toBeNull();

    $directResp = $this->getJson(screenApiUrl(ClientSimulatorDialog::class, ['reset' => true]));
    $directResp->assertOk();
    expect($directResp->json('abort.code'))->toBe(403);

    $eventResp = $this->postJson('/api/ui-event', [
        'component_id' => UIIdGenerator::generateFromName(ClientSimulatorDialog::class, 'btn_apply'),
        'event' => 'click',
        'action' => 'apply_simulation',
        'parameters' => [],
    ]);
    $eventResp->assertOk();
    expect($eventResp->json('abort.code'))->toBe(403);
});

it('shows btn_debug_client_sim for root users, opens ClientSimulatorDialog, and redacts sensitive storage in inspector', function () {
    /** @var TestCase $this */
    $unit = UsimUnit::firstOrCreate(['slug' => 'main']);
    $rootRole = UsimRole::firstOrCreate(['name' => 'root', 'guard_name' => 'web']);
    $root = User::factory()->create(['email' => 'root.sim.'.uniqid().'@example.com']);
    $root->usimUnits()->sync([$unit->id]);
    setPermissionsTeamId($unit->id);
    $root->assignRole($rootRole);
    setPermissionsTeamId(null);

    $this->actingAs($root);
    $plainToken = $root->createToken('debug-sim-test')->plainTextToken;

    $storageHeader = 'b64:'.base64_encode((string) json_encode([
        'local_theme' => 'system',
        'local_lang' => 'es',
        'store_token' => $plainToken,
        'store_pin_crypt' => 'encrypted-secret-blob',
        'store_page' => 3,
    ]));

    $contextHeader = (string) json_encode([
        'platform' => 'android',
        'width_class' => 'compact',
        'height_class' => 'medium',
        'orientation' => 'portrait',
        'input_mode' => 'touch',
        'timezone' => 'America/Argentina/San_Juan',
        'capabilities' => [
            'hardware' => [
                'camera' => true,
                'nfc' => true,
            ],
        ],
    ]);

    $statusResp = $this->withHeaders([
        'X-USIM-Storage' => $storageHeader,
        ClientContext::HEADER_NAME => $contextHeader,
    ])->getJson(screenApiUrl(StatusBar::class, ['reset' => true]));
    $statusResp->assertOk();

    $simBtn = findComponentByName($statusResp->json(), 'btn_debug_client_sim');
    expect($simBtn)->not->toBeNull()
        ->and($simBtn['visible'] ?? true)->toBeTrue();

    $openResp = $this->withHeaders([
        'X-USIM-Storage' => $storageHeader,
        ClientContext::HEADER_NAME => $contextHeader,
    ])->postJson('/api/ui-event', [
        'component_id' => UIIdGenerator::generateFromName(StatusBar::class, 'btn_debug_client_sim'),
        'event' => 'click',
        'action' => 'open_debug_client_sim',
        'parameters' => [],
    ]);
    $openResp->assertOk();

    $payload = $openResp->json();
    $platformSelect = findComponentByName($payload, 'sel_platform');
    $themeSelect = findComponentByName($payload, 'sel_theme');
    $cameraCheck = findComponentByName($payload, 'chk_hw_camera');
    $inspector = findComponentByName($payload, 'lbl_inspector');

    expect($platformSelect)->not->toBeNull()
        ->and($platformSelect['value'] ?? null)->toBe('android')
        ->and($themeSelect['value'] ?? null)->toBe('system')
        ->and($cameraCheck['checked'] ?? null)->toBeTrue()
        ->and($inspector)->not->toBeNull()
        ->and($inspector['html'] ?? '')->toContain('America/Argentina/San_Juan')
        ->and($inspector['html'] ?? '')->toContain('local_theme')
        ->and($inspector['html'] ?? '')->toContain('•••redacted•••')
        ->and($inspector['html'] ?? '')->not->toContain($plainToken)
        ->and($inspector['html'] ?? '')->not->toContain('encrypted-secret-blob');
});

it('allows non-root users with debug permission to apply presets, customize fields, and reset to real device', function () {
    /** @var TestCase $this */
    $unit = UsimUnit::firstOrCreate(['slug' => 'main']);
    $debugPerm = Permission::firstOrCreate(['name' => 'debug', 'guard_name' => 'web']);
    $user = User::factory()->create(['email' => 'debugger.sim.'.uniqid().'@example.com']);
    $user->usimUnits()->sync([$unit->id]);
    setPermissionsTeamId($unit->id);
    $user->givePermissionTo($debugPerm);
    setPermissionsTeamId(null);

    $this->actingAs($user);

    // Open simulator modal
    $openResp = $this->postJson('/api/ui-event', [
        'component_id' => UIIdGenerator::generateFromName(StatusBar::class, 'btn_debug_client_sim'),
        'event' => 'click',
        'action' => 'open_debug_client_sim',
        'parameters' => [],
    ]);
    $openResp->assertOk();
    expect(findComponentByName($openResp->json(), 'sel_platform'))->not->toBeNull();

    // 1. Apply Phone Landscape preset
    $presetResp = $this->postJson('/api/ui-event', [
        'component_id' => UIIdGenerator::generateFromName(ClientSimulatorDialog::class, 'btn_preset_phone_landscape'),
        'event' => 'click',
        'action' => 'apply_preset',
        'parameters' => ['preset' => 'phone_landscape'],
    ]);
    $presetResp->assertOk();
    $directive = $presetResp->json('debug_client_context');

    expect($directive)->toBeArray()
        ->and($directive['mode'] ?? null)->toBe('set')
        ->and($directive['override']['platform'] ?? null)->toBe('android')
        ->and($directive['override']['width_class'] ?? null)->toBe('compact')
        ->and($directive['override']['height_class'] ?? null)->toBe('compact')
        ->and($directive['override']['orientation'] ?? null)->toBe('landscape')
        ->and($directive['override']['input_mode'] ?? null)->toBe('touch')
        ->and($directive['override']['capabilities']['hardware']['code_scanner'] ?? null)->toBeTrue();

    // 2. Customize direction to RTL, theme to light, and disable camera hardware
    $this->postJson('/api/ui-event', [
        'component_id' => UIIdGenerator::generateFromName(ClientSimulatorDialog::class, 'sel_dir'),
        'event' => 'change',
        'action' => 'change_dir',
        'parameters' => ['value' => 'rtl'],
    ])->assertOk();

    $this->postJson('/api/ui-event', [
        'component_id' => UIIdGenerator::generateFromName(ClientSimulatorDialog::class, 'sel_theme'),
        'event' => 'change',
        'action' => 'change_theme',
        'parameters' => ['value' => 'light'],
    ])->assertOk();

    $this->postJson('/api/ui-event', [
        'component_id' => UIIdGenerator::generateFromName(ClientSimulatorDialog::class, 'chk_hw_camera'),
        'event' => 'change',
        'action' => 'toggle_hw_camera',
        'parameters' => ['checked' => false],
    ])->assertOk();

    $applyResp = $this->postJson('/api/ui-event', [
        'component_id' => UIIdGenerator::generateFromName(ClientSimulatorDialog::class, 'btn_apply_close'),
        'event' => 'click',
        'action' => 'apply_and_close',
        'parameters' => [],
    ]);
    $applyResp->assertOk();

    expect($applyResp->json('debug_client_context.mode'))->toBe('set')
        ->and($applyResp->json('debug_client_context.override.dir'))->toBe('rtl')
        ->and($applyResp->json('debug_client_context.override.capabilities.hardware.camera'))->toBeFalse()
        ->and($applyResp->json('change_theme'))->toBe('light')
        ->and($applyResp->json('action'))->toBe('close_modal');

    // 3. Re-open and reset to real device
    $this->postJson('/api/ui-event', [
        'component_id' => UIIdGenerator::generateFromName(StatusBar::class, 'btn_debug_client_sim'),
        'event' => 'click',
        'action' => 'open_debug_client_sim',
        'parameters' => [],
    ])->assertOk();

    $resetResp = $this->postJson('/api/ui-event', [
        'component_id' => UIIdGenerator::generateFromName(ClientSimulatorDialog::class, 'btn_reset_real'),
        'event' => 'click',
        'action' => 'reset_simulation',
        'parameters' => [],
    ]);
    $resetResp->assertOk();

    expect($resetResp->json('debug_client_context.mode'))->toBe('clear');
});
