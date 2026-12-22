<?php

use App\Models\User;
use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\DTOs\Admin\UserDetailDTO;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Screens\Admin\UsersManager;
use Idei\Usim\Services\Admin\UserMasterDetailService;
use Idei\Usim\Support\UIStateManager;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

beforeEach(function () {
    $this->useFullPackageUsimConfig();
});

it('adapts user list badges and subtitles in Simple Mode (only system units)', function () {
    UsimUnit::whereNotIn('slug', ['main', 'lobby'])->delete();
    $lobbyUnit = UsimUnit::firstOrCreate(['slug' => 'lobby'], ['type' => 'system']);
    $mainUnit = UsimUnit::firstOrCreate(['slug' => 'main'], ['type' => 'system']);

    Role::findOrCreate('registered', 'web');
    Role::findOrCreate('member', 'web');

    $registeredUser = User::factory()->create([
        'name' => 'Lobby Waiting User',
        'email' => 'waiting.user@example.com',
    ]);
    $registeredUser->usimUnits()->sync([$lobbyUnit->id]);
    setPermissionsTeamId($lobbyUnit->id);
    $registeredUser->syncRoles(['registered']);

    $activeUser = User::factory()->create([
        'name' => 'Active Main User',
        'email' => 'active.user@example.com',
    ]);
    $activeUser->usimUnits()->sync([$mainUnit->id]);
    setPermissionsTeamId($mainUnit->id);
    $activeUser->syncRoles(['member']);

    setPermissionsTeamId(null);

    $service = app(UserMasterDetailService::class);
    $lobbyDetail = $service->findDetail($registeredUser->id);
    expect($lobbyDetail)->not->toBeNull();
    expect($lobbyDetail?->isInLobby)->toBeTrue();
    expect($lobbyDetail?->hasOperationalUnits)->toBeFalse();

    $activeDetail = $service->findDetail($activeUser->id);
    expect($activeDetail?->isInLobby)->toBeFalse();
    expect($activeDetail?->roles)->toBe(['member']);
});

it('adapts user details and unit memberships in Multi-Unit Mode', function () {
    $lobbyUnit = UsimUnit::firstOrCreate(['slug' => 'lobby'], ['type' => 'system']);
    $ideiUnit = UsimUnit::firstOrCreate(['slug' => 'idei'], ['type' => 'institute']);
    $oafaUnit = UsimUnit::firstOrCreate(['slug' => 'oafa'], ['type' => 'department']);

    Role::findOrCreate('registered', 'web');
    Role::findOrCreate('member', 'web');

    $lobbyUser = User::factory()->create([
        'name' => 'Multi Lobby User',
        'email' => 'multi.lobby@example.com',
    ]);
    $lobbyUser->usimUnits()->sync([$lobbyUnit->id]);
    setPermissionsTeamId($lobbyUnit->id);
    $lobbyUser->syncRoles(['registered']);

    $multiUnitUser = User::factory()->create([
        'name' => 'Multi Units User',
        'email' => 'multi.units@example.com',
    ]);
    $multiUnitUser->usimUnits()->sync([$ideiUnit->id, $oafaUnit->id]);
    setPermissionsTeamId($ideiUnit->id);
    $multiUnitUser->syncRoles(['member']);
    setPermissionsTeamId(null);

    $service = app(UserMasterDetailService::class);

    $lobbyDetail = $service->findDetail($lobbyUser->id);
    expect($lobbyDetail?->isInLobby)->toBeTrue();
    expect($lobbyDetail?->hasOperationalUnits)->toBeTrue();

    $multiDetail = $service->findDetail($multiUnitUser->id);
    expect($multiDetail?->unitsWithRoles)->toHaveKeys(['idei', 'oafa']);
});

it('renders UsersManager detail appropriately for lobby user in Simple Mode and Multi-Unit Mode', function () {
    /** @var TestCase $this */
    UsimUnit::whereNotIn('slug', ['main', 'lobby'])->delete();
    $lobbyUnit = UsimUnit::firstOrCreate(['slug' => 'lobby'], ['type' => 'system']);
    Role::findOrCreate('registered', 'web');
    Role::findOrCreate('member', 'web');

    $lobbyUser = User::factory()->create([
        'name' => 'Pending Approval User',
        'email' => 'pending.user@example.com',
    ]);
    $lobbyUser->usimUnits()->sync([$lobbyUnit->id]);
    setPermissionsTeamId($lobbyUnit->id);
    $lobbyUser->syncRoles(['registered']);
    setPermissionsTeamId(null);

    $this->loginAs('root');

    // Simple mode: lobby banner visible when lobby user selected
    $ui = uiScenario($this, UsersManager::class, ['reset' => true]);
    $ui->action('lst_items', 'item_selected', ['selected' => [$lobbyUser->id]])->assertOk();
    expect($ui->component('lbl_lobby_banner')->data()['visible'] ?? false)->toBeTrue();

    // Multi-unit mode: add operational unit and re-select
    $ideiUnit = UsimUnit::firstOrCreate(['slug' => 'idei'], ['type' => 'institute']);
    UIStateManager::setActiveUnit($ideiUnit->slug);
    $uiMulti = uiScenario($this, UsersManager::class, ['reset' => true]);
    $uiMulti->action('lst_items', 'item_selected', ['selected' => [$lobbyUser->id]])->assertOk();
    expect($uiMulti->component('lbl_lobby_banner')->data()['visible'] ?? false)->toBeTrue();
    expect($uiMulti->component('btn_save')->data()['label'] ?? '')->toContain('Informatics');
});

it('successfully approves a lobby user into main in Simple Mode via UserMasterDetailService', function () {
    UsimUnit::whereNotIn('slug', ['main', 'lobby'])->delete();
    $lobbyUnit = UsimUnit::firstOrCreate(['slug' => 'lobby'], ['type' => 'system']);
    $mainUnit = UsimUnit::firstOrCreate(['slug' => 'main'], ['type' => 'system']);
    Role::findOrCreate('registered', 'web');
    Role::findOrCreate('member', 'web');

    $user = User::factory()->create([
        'name' => 'To Approve Simple',
        'email' => 'approve.simple@example.com',
    ]);
    $user->usimUnits()->sync([$lobbyUnit->id]);
    setPermissionsTeamId($lobbyUnit->id);
    $user->syncRoles(['registered']);
    setPermissionsTeamId(null);

    $service = app(UserMasterDetailService::class);
    $result = $service->updateWithResult($user->id, new UserDetailDTO(
        id: $user->id,
        name: 'Approved User Simple',
        email: 'approve.simple@example.com',
        roles: ['member'],
    ));

    expect($result->isSuccess())->toBeTrue();

    $user->refresh();
    expect($user->usimUnits->contains('slug', 'lobby'))->toBeFalse();
    expect($user->usimUnits->contains('slug', 'main'))->toBeTrue();

    setPermissionsTeamId($mainUnit->id);
    expect($user->hasRole('member'))->toBeTrue();
    expect($user->hasRole('registered'))->toBeFalse();
    setPermissionsTeamId(null);
});

it('successfully approves a lobby user into chosen operational unit in Multi-Unit Mode via UserMasterDetailService', function () {
    $lobbyUnit = UsimUnit::firstOrCreate(['slug' => 'lobby'], ['type' => 'system']);
    $ideiUnit = UsimUnit::firstOrCreate(['slug' => 'idei'], ['type' => 'institute']);
    Role::findOrCreate('registered', 'web');
    Role::findOrCreate('admin', 'web');

    $user = User::factory()->create([
        'name' => 'To Approve Multi',
        'email' => 'approve.multi@example.com',
    ]);
    $user->usimUnits()->sync([$lobbyUnit->id]);
    setPermissionsTeamId($lobbyUnit->id);
    $user->syncRoles(['registered']);
    setPermissionsTeamId(null);

    $service = app(UserMasterDetailService::class);
    $result = $service->updateWithResult($user->id, new UserDetailDTO(
        id: $user->id,
        name: 'Approved User Multi',
        email: 'approve.multi@example.com',
        roles: ['admin'],
        activeUnitId: $ideiUnit->id,
        activeUnitSlug: $ideiUnit->slug,
    ));

    expect($result->isSuccess())->toBeTrue();

    $user->refresh();
    expect($user->usimUnits->contains('slug', 'lobby'))->toBeFalse();
    expect($user->usimUnits->contains('slug', 'idei'))->toBeTrue();

    setPermissionsTeamId($ideiUnit->id);
    expect($user->hasRole('admin'))->toBeTrue();
    expect($user->hasRole('registered'))->toBeFalse();
    setPermissionsTeamId(null);
});

it('resolves the operational unit selected in UIStateManager for root user in UsersManager', function () {
    $mainUnit = UsimUnit::firstOrCreate(['slug' => 'main'], ['type' => 'system']);
    UsimUnit::firstOrCreate(['slug' => 'lobby'], ['type' => 'system']);
    UsimUnit::firstOrCreate(['slug' => 'idei'], ['type' => 'institute']);
    Role::findOrCreate('root', 'web');

    $rootUser = User::factory()->create([
        'name' => 'Root Admin',
        'email' => 'root.test@example.com',
    ]);
    $rootUser->usimUnits()->sync([$mainUnit->id]);
    setPermissionsTeamId($mainUnit->id);
    $rootUser->syncRoles(['root']);
    setPermissionsTeamId(null);

    /** @var TestCase $this */
    $this->actingAs($rootUser);

    $resolver = app(UnitContextResolverInterface::class);
    $resolved = $resolver->resolveUserUnit($rootUser, 'idei');
    expect($resolved)->not->toBeNull();
    expect($resolved?->slug)->toBe('idei');

    UIStateManager::setActiveUnit('idei');

    $service = app(UserMasterDetailService::class);
    $activeUnit = $service->resolveActiveUnit();

    expect($activeUnit)->not->toBeNull();
    expect($activeUnit?->slug)->toBe('idei');
    expect($activeUnit?->slug)->not->toBe('main');
});
