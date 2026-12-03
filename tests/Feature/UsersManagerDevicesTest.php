<?php

use App\Models\Device;
use App\Services\Device\DeviceListingService;
use App\Services\Device\DeviceService;
use App\UI\Screens\Admin\DevicesManager;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Support\DevicePairingManager;
use Idei\Usim\UI;

beforeEach(function () {
    $prev = function_exists('getPermissionsTeamId') ? getPermissionsTeamId() : null;
    if (function_exists('setPermissionsTeamId')) {
        setPermissionsTeamId(null);
    }
    UsimRole::firstOrCreate(['name' => 'smart_tv', 'guard_name' => 'device']);
    UsimRole::firstOrCreate(['name' => 'sensor', 'guard_name' => 'device']);
    if (function_exists('setPermissionsTeamId')) {
        setPermissionsTeamId($prev);
    }
});

it('renders Master-Detail list and empty state in DevicesManager', function () {
    /** @var \Tests\TestCase $this */
    $this->loginAs('root');

    $ui = uiScenario($this, DevicesManager::class, ['reset' => true]);

    $ui->component('lst_items')->expect('type')->toBe('item_list');
    expect($ui->component('cnt_empty_state')->data()['visible'] ?? true)->toBeTrue();
    $ui->component('cnt_detail_form')->expect('visible')->toBeFalse();

    $ui->assertNoIssues();
});

it('filters devices via ItemList search endpoint in DevicesManager', function () {
    /** @var \Tests\TestCase $this */
    $this->loginAs('root');

    Device::create(['name' => 'Smart TV Sala Principal']);
    Device::create(['name' => 'Tablet Recepcion']);

    $ui = uiScenario($this, DevicesManager::class, ['reset' => true]);

    $list = $ui->component('lst_items');
    $action = (string) ($list->data()['action'] ?? '');

    $response = $this->getJson(
        '/api/ui-data?component_id='.$list->id().'&action='.urlencode($action).'&search=Smart+TV',
        ['X-USIM-Storage' => $ui->opaqueUsim()]
    );
    $response->assertOk();

    $labels = array_column($response->json() ?? [], 'label');
    expect($labels)->toContain('Smart TV Sala Principal')
        ->not->toContain('Tablet Recepcion');

    $ui->assertNoIssues();
});

it('enters create mode and creates and updates a device in DevicesManager', function () {
    /** @var \Tests\TestCase $this */
    $this->loginAs('root');

    $ui = uiScenario($this, DevicesManager::class, ['reset' => true]);

    // Enter create mode
    $startRes = $ui->action('btn_new', 'start_create', []);
    $startRes->assertOk();
    expect($ui->component('cnt_detail_form')->data()['visible'] ?? true)->toBeTrue();
    $ui->component('cnt_pairing_section')->expect('visible')->toBeFalse();

    // Create device
    $response = $ui->action('btn_save', 'save_detail', [
        'input_name' => 'Sensor Temperatura Sala A',
        'chk_roles' => ['smart_tv'],
    ]);
    $response->assertOk();

    $device = Device::where('name', 'Sensor Temperatura Sala A')->first();
    expect($device)->not->toBeNull();
    $ui->component('input_name')->expect('value')->toBe('Sensor Temperatura Sala A');
    expect($ui->component('cnt_pairing_section')->data()['visible'] ?? true)->toBeTrue();

    // Update device
    $updateResponse = $ui->action('btn_save', 'save_detail', [
        'input_name' => 'Sensor Temperatura Sala A (Actualizado)',
        'chk_roles' => ['smart_tv'],
    ]);
    $updateResponse->assertOk();

    $device->refresh();
    expect($device->name)->toBe('Sensor Temperatura Sala A (Actualizado)');

    $ui->assertNoIssues();
});

it('rejects saving a device without a selected role in DevicesManager', function () {
    /** @var \Tests\TestCase $this */
    $this->loginAs('root');

    $ui = uiScenario($this, DevicesManager::class, ['reset' => true]);

    $ui->action('btn_new', 'start_create', []);

    $response = $ui->action('btn_save', 'save_detail', [
        'input_name' => 'Device Without Roles',
        'chk_roles' => [],
    ]);
    $response->assertOk();

    $device = Device::where('name', 'Device Without Roles')->first();
    expect($device)->toBeNull();
});

it('pairs a device successfully using integrated PIN workflow in DevicesManager', function () {
    /** @var \Tests\TestCase $this */
    $this->loginAs('root');

    $device = Device::create(['name' => 'Smart TV Auditorio']);

    $pairingManager = app(DevicePairingManager::class);
    $pairing = $pairingManager->initiate();
    $pin = $pairing['pin'];

    expect(strlen($pin))->toBe(4);

    $ui = uiScenario($this, DevicesManager::class, ['reset' => true]);

    // Select device in left panel
    $ui->action('lst_items', 'item_selected', [
        'selected' => [$device->id],
    ])->assertOk();

    expect($ui->component('cnt_pairing_section')->data()['visible'] ?? true)->toBeTrue();
    $ui->component('btn_unpair')->expect('visible')->toBeFalse();

    // Pair with valid PIN
    $response = $ui->action('btn_pair_device', 'pair_device', [
        'input_pin' => $pin,
    ]);
    $response->assertOk();

    $device->refresh();
    expect($device->tokens()->count())->toBeGreaterThan(0);
    expect($device->pairing_pin)->toBe($pin);

    $ui->component('cnt_pairing_section')->expect('visible')->toBeFalse();
    expect($ui->component('btn_unpair')->data()['visible'] ?? true)->toBeTrue();
    $ui->component('btn_delete')->expect('enabled')->toBeFalse();

    $ui->assertNoIssues();
});

it('rejects pairing with invalid or wrong PIN in DevicesManager', function () {
    /** @var \Tests\TestCase $this */
    $this->loginAs('root');

    $device = Device::create(['name' => 'Smart TV Auditorio']);

    $ui = uiScenario($this, DevicesManager::class, ['reset' => true]);

    $ui->action('lst_items', 'item_selected', [
        'selected' => [$device->id],
    ])->assertOk();

    $response = $ui->action('btn_pair_device', 'pair_device', [
        'input_pin' => '0000',
    ]);
    $response->assertOk();

    $device->refresh();
    expect($device->tokens()->count())->toBe(0);
});

it('unpairs and deletes a device in DevicesManager', function () {
    /** @var \Tests\TestCase $this */
    $this->loginAs('root');

    $device = Device::create(['name' => 'Dispositivo de Prueba']);
    $device->createToken('test_token');

    expect($device->tokens()->count())->toBe(1);

    $ui = uiScenario($this, DevicesManager::class, ['reset' => true]);

    // Select device
    $ui->action('lst_items', 'item_selected', [
        'selected' => [$device->id],
    ])->assertOk();

    expect($ui->component('btn_unpair')->data()['visible'] ?? true)->toBeTrue();
    $ui->component('btn_delete')->expect('enabled')->toBeFalse();

    // Unpair
    $ui->action('btn_unpair', 'unpair_device', [])->assertOk();

    $device->refresh();
    expect($device->tokens()->count())->toBe(0);
    $ui->component('btn_unpair')->expect('visible')->toBeFalse();
    expect($ui->component('btn_delete')->data()['enabled'] ?? true)->toBeTrue();

    // Request delete + confirm
    $ui->action('btn_delete', 'request_delete', [])->assertOk();
    $ui->action('btn_confirm', 'confirm_delete', [])->assertOk();

    expect(Device::find($device->id))->toBeNull();
    expect($ui->component('cnt_empty_state')->data()['visible'] ?? true)->toBeTrue();
});

it('isolates devices by active unit and includes institutional devices', function () {
    /** @var \Tests\TestCase $this */
    $this->loginAs('root');

    $mainUnit = UsimUnit::firstOrCreate(['slug' => 'main'], ['type' => 'system']);
    $ideiUnit = UsimUnit::firstOrCreate(['slug' => 'idei'], ['type' => 'institute']);
    $ingeoUnit = UsimUnit::firstOrCreate(['slug' => 'ingeo'], ['type' => 'institute']);

    $deviceService = app(DeviceService::class);
    $deviceListing = app(DeviceListingService::class);

    $tvIdei = $deviceService->createDevice([
        'name' => 'TV Consulta Idei',
        'unit_id' => $ideiUnit->id,
        'roles' => ['smart_tv'],
    ]);

    $sensorIngeo = $deviceService->createDevice([
        'name' => 'Sensor Entrada Ingeo',
        'unit_id' => $ingeoUnit->id,
        'roles' => ['sensor'],
    ]);

    $totemMain = $deviceService->createDevice([
        'name' => 'Totem Campus Principal',
        'unit_id' => $mainUnit->id,
        'roles' => ['smart_tv'],
    ]);

    // Active context: Idei
    setPermissionsTeamId($ideiUnit->id);
    session()->put('current_unit_id', $ideiUnit->id);
    $deviceListing->setUnitContext($ideiUnit->id);

    $ideiDevices = collect($deviceListing->all());
    $ideiDeviceIds = $ideiDevices->pluck('id')->all();

    expect($ideiDeviceIds)->toContain($tvIdei->id);
    expect($ideiDeviceIds)->toContain($totemMain->id);
    expect($ideiDeviceIds)->not->toContain($sensorIngeo->id);

    // Active context: Ingeo
    setPermissionsTeamId($ingeoUnit->id);
    session()->put('current_unit_id', $ingeoUnit->id);
    $deviceListing->setUnitContext($ingeoUnit->id);

    $ingeoDevices = collect($deviceListing->all());
    $ingeoDeviceIds = $ingeoDevices->pluck('id')->all();

    expect($ingeoDeviceIds)->toContain($sensorIngeo->id);
    expect($ingeoDeviceIds)->toContain($totemMain->id);
    expect($ingeoDeviceIds)->not->toContain($tvIdei->id);
});

it('handles shared devices across multiple units', function () {
    /** @var \Tests\TestCase $this */
    $this->loginAs('root');

    $ideiUnit = UsimUnit::firstOrCreate(['slug' => 'idei'], ['type' => 'institute']);
    $ingeoUnit = UsimUnit::firstOrCreate(['slug' => 'ingeo'], ['type' => 'institute']);
    $oafaUnit = UsimUnit::firstOrCreate(['slug' => 'oafa'], ['type' => 'institute']);

    $deviceService = app(DeviceService::class);
    $deviceListing = app(DeviceListingService::class);

    $sharedSensor = $deviceService->createDevice([
        'name' => 'Sensor Hall Interdepartamental',
        'unit_ids' => [$ingeoUnit->id, $oafaUnit->id],
        'roles' => ['sensor'],
    ]);

    expect($sharedSensor->isShared())->toBeTrue();
    expect($sharedSensor->isPublic())->toBeFalse();

    // Context: Ingeo -> Visible
    $deviceListing->setUnitContext($ingeoUnit->id);
    setPermissionsTeamId($ingeoUnit->id);
    expect(collect($deviceListing->all())->pluck('id'))->toContain($sharedSensor->id);

    // Context: Oafa -> Visible
    $deviceListing->setUnitContext($oafaUnit->id);
    setPermissionsTeamId($oafaUnit->id);
    expect(collect($deviceListing->all())->pluck('id'))->toContain($sharedSensor->id);

    // Context: Idei -> Not visible
    $deviceListing->setUnitContext($ideiUnit->id);
    setPermissionsTeamId($ideiUnit->id);
    expect(collect($deviceListing->all())->pluck('id'))->not->toContain($sharedSensor->id);
});

it('saves device with multiple units in DevicesManager', function () {
    /** @var \Tests\TestCase $this */
    $this->loginAs('root');

    $ideiUnit = UsimUnit::firstOrCreate(['slug' => 'idei'], ['type' => 'institute']);
    $ingeoUnit = UsimUnit::firstOrCreate(['slug' => 'ingeo'], ['type' => 'institute']);

    $ui = uiScenario($this, DevicesManager::class, ['reset' => true]);

    $ui->action('btn_new', 'start_create', [])->assertOk();

    $response = $ui->action('btn_save', 'save_detail', [
        'input_name' => 'Display Compartido Multi',
        'chk_units' => [(string) $ideiUnit->id, (string) $ingeoUnit->id],
        'chk_roles' => ['smart_tv'],
    ]);
    $response->assertOk();

    $device = Device::where('name', 'Display Compartido Multi')->first();
    expect($device)->not->toBeNull();
    expect($device->usimUnits->pluck('id')->all())->toContain($ideiUnit->id);
    expect($device->usimUnits->pluck('id')->all())->toContain($ingeoUnit->id);
});

it('shows both area devices and public main devices in DeviceListingService and DeviceTableModel', function () {
    /** @var \Tests\TestCase $this */
    $this->loginAs('root');

    $mainUnit = UsimUnit::firstOrCreate(['slug' => 'main'], ['type' => 'system']);
    $ideiUnit = UsimUnit::firstOrCreate(['slug' => 'idei'], ['type' => 'institute']);
    $ingeoUnit = UsimUnit::firstOrCreate(['slug' => 'ingeo'], ['type' => 'institute']);

    $deviceService = app(DeviceService::class);

    $tvIdei = $deviceService->createDevice([
        'name' => 'TV Sala Idei Area',
        'unit_ids' => [$ideiUnit->id],
        'roles' => ['smart_tv'],
    ]);

    $publicTotem = $deviceService->createDevice([
        'name' => 'Totem Hall Publico Main',
        'unit_ids' => [$mainUnit->id],
        'roles' => ['smart_tv'],
    ]);

    $tvIngeo = $deviceService->createDevice([
        'name' => 'TV Privada Ingeo Area',
        'unit_ids' => [$ingeoUnit->id],
        'roles' => ['smart_tv'],
    ]);

    $unassignedDevice = Device::create([
        'name' => 'Tablet Global Sin Asignar',
    ]);
    $unassignedDevice->syncRoles(['smart_tv']);

    // Set active unit context to Idei
    setPermissionsTeamId($ideiUnit->id);
    session()->put('current_unit_id', $ideiUnit->id);

    $deviceListing = app(DeviceListingService::class);
    $deviceListing->setUnitContext($ideiUnit->id);
    $devicesInIdei = collect($deviceListing->all());
    $deviceIds = $devicesInIdei->pluck('id')->all();

    expect($deviceIds)->toContain($tvIdei->id);
    expect($deviceIds)->toContain($publicTotem->id);
    expect($deviceIds)->toContain($unassignedDevice->id);
    expect($deviceIds)->not->toContain($tvIngeo->id);

    // Format units check
    $table = UI::table('devices_table');
    $tableModel = new \App\UI\Screens\Admin\TableModels\DeviceTableModel($table);
    $reflection = new ReflectionClass($tableModel);
    $method = $reflection->getMethod('formatRow');
    $method->setAccessible(true);

    /** @var array{units: string} $publicRow */
    $publicRow = $method->invoke($tableModel, $publicTotem);
    expect($publicRow['units'])->toContain('🏛️');

    /** @var array{units: string} $unassignedRow */
    $unassignedRow = $method->invoke($tableModel, $unassignedDevice);
    expect($unassignedRow['units'])->toContain('🏛️');

    /** @var array{units: string} $ideiRow */
    $ideiRow = $method->invoke($tableModel, $tvIdei);
    expect($ideiRow['units'])->not->toContain('🏛️');
    expect($ideiRow['units'])->toContain('Informatics');
});
