<?php

use App\Models\Device;
use Idei\Usim\Contracts\Repositories\DeviceRepositoryInterface;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Screens\Device\KioskScreen;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

beforeEach(function () {
    $this->useFullPackageUsimConfig();
    $prev = function_exists('getPermissionsTeamId') ? getPermissionsTeamId() : null;
    if (function_exists('setPermissionsTeamId')) {
        setPermissionsTeamId(null);
    }

    $perm = Permission::findOrCreate('device.kiosk_screen.access', 'device');
    $role = UsimRole::firstOrCreate(['name' => 'smart_tv', 'guard_name' => 'device']);
    $role->givePermissionTo($perm);

    if (function_exists('setPermissionsTeamId')) {
        setPermissionsTeamId($prev);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function createAuthenticatedKioskDevice(TestCase $test): Device
{
    $unit = UsimUnit::firstOrCreate(['slug' => 'main'], ['type' => 'system']);
    setPermissionsTeamId($unit->id);

    $device = Device::create(['name' => 'Kiosk TV Display']);
    $device->usimUnits()->sync([$unit->id]);
    $device->assignRole('smart_tv');

    $test->actingAs($device, 'device');

    return $device;
}

it('redirects unauthenticated client to device pairing screen', function () {
    /** @var TestCase $this */
    $response = $this->getJson(screenApiUrl(KioskScreen::class, ['reset' => true]));
    $response->assertOk();
    expect($response->json('redirect'))->toBe(url('/device/device-pairing-screen'));
});

it('loads automated kiosk carousel screen without user interaction controls', function () {
    /** @var TestCase $this */
    createAuthenticatedKioskDevice($this);

    $ui = uiScenario($this, KioskScreen::class, ['reset' => true]);

    $carousel = $ui->component('device_carousel')->data();
    expect($carousel['type'] ?? null)->toBe('carousel');
    expect($carousel['mode'] ?? null)->toBe('auto');
    expect($carousel['current_index'] ?? null)->toBe(0);
    expect($carousel['loop'] ?? null)->toBe(true);
    expect($carousel['fullscreen'] ?? null)->toBe(false);
    expect($carousel['show_prev'] ?? null)->toBe(false);
    expect($carousel['show_next'] ?? null)->toBe(false);
    expect($carousel['indicator_position'] ?? null)->toBe('none');
    expect($carousel['autoplay']['enabled'] ?? null)->toBe(true);
    expect($carousel['autoplay']['action'] ?? null)->toBe('carousel_tick');

    // Verify there are no manual interaction buttons
    expect(fn () => $ui->component('btn_toggle_fullscreen'))->toThrow(RuntimeException::class);
    expect(fn () => $ui->component('btn_toggle_autoplay'))->toThrow(RuntimeException::class);
    expect(fn () => $ui->component('btn_reset_carousel'))->toThrow(RuntimeException::class);

    $ui->assertNoIssues();
});

it('automatically advances slides on timer tick in continuous loop', function () {
    /** @var TestCase $this */
    createAuthenticatedKioskDevice($this);

    $ui = uiScenario($this, KioskScreen::class, ['reset' => true]);

    $carousel = $ui->component('device_carousel')->data();
    $carouselId = isset($carousel['_json_key']) ? (int) $carousel['_json_key'] : null;

    expect($carouselId)->toBeInt();
    expect($carousel['current_index'] ?? null)->toBe(0);

    // Slide 1 -> Slide 2
    $ui->timeout($carouselId, 'carousel_tick', [
        'carousel_name' => 'device_carousel',
        'current_index' => 0,
    ])->assertOk();

    $slide2 = $ui->component('device_carousel')->data();
    expect($slide2['current_index'] ?? null)->toBe(1);
    expect($slide2['current_media']['id'] ?? null)->toBe('d2');

    // Slide 2 -> Slide 3
    $ui->timeout($carouselId, 'carousel_tick', [
        'carousel_name' => 'device_carousel',
        'current_index' => 1,
    ])->assertOk();

    $slide3 = $ui->component('device_carousel')->data();
    expect($slide3['current_index'] ?? null)->toBe(2);
    expect($slide3['current_media']['id'] ?? null)->toBe('d3');

    // Slide 3 -> Slide 1 (loop)
    $ui->timeout($carouselId, 'carousel_tick', [
        'carousel_name' => 'device_carousel',
        'current_index' => 2,
    ])->assertOk();

    $loopBack = $ui->component('device_carousel')->data();
    expect($loopBack['current_index'] ?? null)->toBe(0);
    expect($loopBack['current_media']['id'] ?? null)->toBe('d1');

    $ui->assertNoIssues();
});

it('declares store_token in screen storage variables', function () {
    $screen = new KioskScreen;
    $storage = $screen->getStorageVariables();

    expect(array_key_exists('store_token', $storage))->toBeTrue();
});

it('redirects to device pairing screen when device is unpaired during carousel polling', function () {
    /** @var TestCase $this */
    $device = createAuthenticatedKioskDevice($this);

    $ui = uiScenario($this, KioskScreen::class, ['reset' => true]);

    $carousel = $ui->component('device_carousel')->data();
    $carouselId = isset($carousel['_json_key']) ? (int) $carousel['_json_key'] : 0;

    // Carousel tick works when paired
    $ui->timeout($carouselId, 'carousel_tick', [
        'carousel_name' => 'device_carousel',
        'current_index' => 0,
    ])->assertOk();

    // Now unpair the device via DeviceRepositoryInterface
    $unpaired = app(DeviceRepositoryInterface::class)->clearPairingCredentials($device->id);
    expect($unpaired)->toBeTrue();
    expect($device->fresh()->isPaired())->toBeFalse();

    // The subsequent carousel_tick must detect that the device is unpaired and redirect
    $response = $ui->timeout($carouselId, 'carousel_tick', [
        'carousel_name' => 'device_carousel',
        'current_index' => 1,
    ]);

    $response->assertOk();
    expect($response->json('redirect'))->toBe(url('/device/device-pairing-screen'));
});
