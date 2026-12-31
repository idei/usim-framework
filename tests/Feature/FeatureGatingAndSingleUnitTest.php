<?php

declare(strict_types=1);

use Idei\Usim\Screens\Auth\Register;
use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\Contracts\UserInvitationServiceInterface;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Screens\Admin\AdminDevicePairingScreen;
use Idei\Usim\Screens\Admin\DevicesManager;
use Idei\Usim\Screens\Admin\EditTranslationDialog;
use Idei\Usim\Screens\Admin\LanguagesManager;
use Idei\Usim\Screens\Admin\RolesManager;
use Idei\Usim\Screens\Admin\TranslateManager;
use Idei\Usim\Screens\Admin\UnitsManager;
use Idei\Usim\Screens\Admin\UsersManager;
use Idei\Usim\Screens\Device\DevicePairingScreen;
use Idei\Usim\Screens\Device\KioskScreen;
use Idei\Usim\Screens\Registered;
use Idei\Usim\Screens\SidebarMenu;
use Idei\Usim\Screens\StatusBar;
use Idei\Usim\Screens\Units\CreateUnitDialog;
use Idei\Usim\Screens\Units\MyUnitsManager;
use Idei\Usim\Screens\Units\UnitInvitationsDialog;
use Idei\Usim\Screens\Units\UnitMembersPanel;
use Idei\Usim\Screens\Units\UnitRolesPanel;
use Idei\Usim\Screens\Units\UnitSettingsPanel;
use Idei\Usim\Services\Auth\RegistrationOnboardingResolver;
use Idei\Usim\Services\Units\UnitsSyncService;
use Idei\Usim\Support\LangSyncService;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Idei\Usim\Support\UsimConfig;
use Idei\Usim\Sync\Handlers\DeviceSyncHandler;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

it('configures the laboratory showcase app in implicit single-unit mode with root, admin, and user roles', function () {
    expect(config('permission.teams'))->toBeTrue()
        ->and(UsimConfig::unitsPolicy()->enabled)->toBeFalse()
        ->and(UsimConfig::unitsPolicy()->allowsAdminManagement())->toBeFalse()
        ->and(UsimConfig::unitsPolicy()->isSelfManagedEnabled())->toBeFalse()
        ->and(UsimConfig::devicesEnabled())->toBeFalse()
        ->and(UsimConfig::i18nManagementEnabled())->toBeFalse()
        ->and(UsimConfig::invitationsEnabled())->toBeFalse()
        ->and(array_keys(config('usim.roles', [])))->toBe(['root', 'admin', 'developer', 'user'])
        ->and(config('usim.default_registering_role'))->toBe('user')
        ->and(array_keys(config('usim.users', [])))->toBe(['root'])
        ->and(config('usim.users.root.username'))->not->toBeEmpty();

    $activeLangs = array_values(array_map(
        static fn (array $lang): string => (string) $lang['code'],
        array_filter(config('usim.i18n.languages', []), static fn (array $lang): bool => (bool) ($lang['active'] ?? false))
    ));
    expect($activeLangs)->toBe(['en', 'es']);
});

it('blocks disabled Units, i18n management, and Devices screens from both menus and direct URLs even for root', function () {
    /** @var TestCase $this */
    app(RoleAndPermissionSyncService::class)->sync();
    $root = $this->createRootUser();
    $this->actingAs($root);

    $disabledScreens = [
        UnitsManager::class,
        MyUnitsManager::class,
        CreateUnitDialog::class,
        UnitInvitationsDialog::class,
        UnitMembersPanel::class,
        UnitRolesPanel::class,
        UnitSettingsPanel::class,
        LanguagesManager::class,
        TranslateManager::class,
        EditTranslationDialog::class,
        DevicesManager::class,
        AdminDevicePairingScreen::class,
        DevicePairingScreen::class,
        KioskScreen::class,
        Registered::class,
    ];

    foreach ($disabledScreens as $screenClass) {
        expect($screenClass::isFeatureEnabled())->toBeFalse()
            ->and($screenClass::shouldShowInMenu())->toBeFalse();

        $access = $screenClass::checkAccess();
        expect($access['allowed'])->toBeFalse()
            ->and($access['action'])->toBe('abort')
            ->and($access['params']['code'] ?? null)->toBe(404);
    }

    // Core admin screens remain enabled for root
    expect(UsersManager::isFeatureEnabled())->toBeTrue()
        ->and(UsersManager::shouldShowInMenu())->toBeTrue()
        ->and(UsersManager::checkAccess()['allowed'])->toBeTrue()
        ->and(RolesManager::isFeatureEnabled())->toBeTrue()
        ->and(RolesManager::shouldShowInMenu())->toBeTrue()
        ->and(RolesManager::checkAccess()['allowed'])->toBeTrue();

    // Direct API URL calls as root must return the USIM JSON abort(404) directive with no screen payload
    foreach ([LanguagesManager::class, TranslateManager::class, UnitsManager::class, DevicesManager::class] as $blockedScreen) {
        $resp = $this->getJson(screenApiUrl($blockedScreen, ['reset' => true]));
        $resp->assertOk();
        expect($resp->json('abort.code'))->toBe(404);
    }
});

it('supports fixed predefined units where UnitsManager is disabled while operational units remain available', function () {
    config([
        'usim.units' => [
            'enabled' => true,
            'predefined' => true,
            'allow_admin_management' => false,
            'registration_mode' => 'direct',
            'default_unit' => 'general',
            'default_direct_role' => 'user',
            'self_managed' => ['enabled' => false],
        ],
    ]);

    expect(UsimConfig::unitsPolicy()->enabled)->toBeTrue()
        ->and(UsimConfig::unitsPolicy()->allowsAdminManagement())->toBeFalse()
        ->and(UnitsManager::isFeatureEnabled())->toBeFalse()
        ->and(UnitsManager::checkAccess()['params']['code'] ?? null)->toBe(404)
        ->and(MyUnitsManager::isFeatureEnabled())->toBeFalse();
});

it('syncs only the implicit main unit, onboards directly to main with user role, hides unit switchers, and keeps EN/ES language selector', function () {
    /** @var TestCase $this */
    app(RoleAndPermissionSyncService::class)->sync();
    app(LangSyncService::class)->sync();

    // Role sync must only create configured roles (root, admin, developer, user)
    expect(Role::query()->pluck('name')->sort()->values()->all())->toBe(['admin', 'developer', 'root', 'user']);

    // Unit sync creates only the implicit system main unit (write translations to temp dir so repo lang/ is untouched)
    $tempLang = sys_get_temp_dir().'/usim_feature_gating_lang_'.uniqid();
    File::ensureDirectoryExists($tempLang);

    try {
        $unitResult = app(UnitsSyncService::class)->sync(baseLangPath: $tempLang);
    } finally {
        File::deleteDirectory($tempLang);
    }

    expect($unitResult->skipped)->toBeFalse()
        ->and(UsimUnit::query()->pluck('slug')->all())->toBe(['main']);

    // Self-registration resolves directly to main + user role
    expect(RegistrationOnboardingResolver::resolveForSelfRegistration())->toBe([
        'unit' => 'main',
        'roles' => ['user'],
    ]);

    // Device sync skips cleanly when devices_enabled = false
    $deviceResult = app(DeviceSyncHandler::class)->sync();
    expect($deviceResult->skipped)->toBeTrue();

    // Even if a stale operational unit row exists, resolver hides it while units are disabled
    UsimUnit::firstOrCreate(['slug' => 'stale_dept'], ['type' => 'department']);
    $root = $this->createRootUser();
    $this->actingAs($root);

    $resolver = app(UnitContextResolverInterface::class);
    expect($resolver->availableOperationalUnits($root))->toBe([]);

    // StatusBar hides unit_menu, while SidebarMenu keeps both EN and ES language options
    $statusResp = $this->getJson(screenApiUrl(StatusBar::class, ['reset' => true]));
    $statusResp->assertOk();
    $unitMenu = findComponentByName($statusResp->json(), 'unit_menu');
    expect($unitMenu)->toBeArray()
        ->and($unitMenu['visible'] ?? true)->toBeFalse();

    $sidebarResp = $this->getJson(screenApiUrl(SidebarMenu::class, ['reset' => true]));
    $sidebarResp->assertOk();
    $settingsMenu = findComponentByName($sidebarResp->json(), 'settings_menu');
    expect($settingsMenu)->toBeArray();
    $encodedSettings = json_encode($settingsMenu, JSON_UNESCAPED_UNICODE);
    expect($encodedSettings)->toContain('English')
        ->and($encodedSettings)->toContain('Español');
});

it('hides + Invite in UsersManager, hides invitation toggle in Register, and blocks invitation service when invitations.enabled is false', function () {
    /** @var TestCase $this */
    app(RoleAndPermissionSyncService::class)->sync();

    // Backend domain service refuses to create or resolve invitations
    $service = app(UserInvitationServiceInterface::class);
    expect(fn () => $service->create(['user']))->toThrow(\RuntimeException::class)
        ->and($service->findActiveByCode('ANYCODE1'))->toBeNull()
        ->and($service->listActive())->toBe([]);

    // Register hides "Have an invitation code?" even if ?invitation=CODE is passed in the URL
    $regUi = uiScenario($this, Register::class, ['reset' => true, 'invitation' => 'FORCED99']);
    $regUi->component('btn_toggle_invitation')->expect('visible')->toBeFalse();
    $regUi->component('cnt_invitation_box')->expect('visible')->toBeFalse();

    // UsersManager hides + Invite (btn_new & btn_empty_create) for root and ignores start_create
    $root = $this->createRootUser();
    $this->actingAs($root);

    $usersUi = uiScenario($this, UsersManager::class, ['reset' => true]);
    $usersUi->component('btn_new')->expect('visible')->toBeFalse();
    $usersUi->component('btn_empty_create')->expect('visible')->toBeFalse();
});

it('allows promoting a user to admin while protecting root from modification or deletion in UsersManager', function () {
    /** @var TestCase $this */
    app(RoleAndPermissionSyncService::class)->sync();
    $root = $this->createRootUser();
    $member = $this->createDefaultUser();
    $this->actingAs($root);

    $usersUi = uiScenario($this, UsersManager::class, ['reset' => true]);

    // Selecting a standard user exposes Admin and User assignable roles (never root)
    $usersUi->action('lst_items', 'item_selected', ['selected' => [$member->id]])->assertOk();
    $roleValues = array_column($usersUi->component('chk_roles')->data()['options'] ?? [], 'value');
    expect($roleValues)->toContain('admin')
        ->toContain('user')
        ->not->toContain('root');

    // Promoting standard user to admin succeeds
    $usersUi->action('btn_save', 'save_detail', ['chk_roles' => ['admin', 'user']])->assertOk();
    $mainUnit = UsimUnit::where('slug', 'main')->firstOrFail();
    setPermissionsTeamId($mainUnit->id);
    expect($member->fresh()->hasRole('admin'))->toBeTrue()
        ->and($member->fresh()->hasRole('user'))->toBeTrue();
    setPermissionsTeamId(null);

    // Switching to the newly promoted admin: root is hidden, inaccessible, and immutable
    $this->actingAs($member->fresh());
    $adminUi = uiScenario($this, UsersManager::class, ['reset' => true]);
    $adminListIds = array_column($adminUi->component('lst_items')->data()['items'] ?? [], 'id');
    expect($adminListIds)->not->toContain($root->id)
        ->and($adminListIds)->toContain($member->id);

    $adminUi->action('lst_items', 'item_selected', ['selected' => [$root->id]])->assertOk();
    expect($adminUi->component('cnt_detail_form')->data()['visible'] ?? true)->toBeFalse()
        ->and($adminUi->component('cnt_empty_state')->data()['visible'] ?? true)->toBeTrue();

    $service = app(\Idei\Usim\Services\Admin\UserMasterDetailService::class);
    expect($service->list()->pluck('id')->all())->not->toContain($root->id)
        ->and($service->findDetail($root->id))->toBeNull();

    $deleteAsAdmin = $service->deleteWithResult($root->id);
    $updateAsAdmin = $service->updateWithResult($root->id, new \Idei\Usim\DTOs\Admin\UserDetailDTO(
        id: $root->id,
        name: $root->name,
        email: $root->email,
        roles: ['user'],
    ));
    expect($deleteAsAdmin->isSuccess())->toBeFalse()
        ->and($deleteAsAdmin->notFound)->toBeTrue()
        ->and($updateAsAdmin->isSuccess())->toBeFalse()
        ->and($updateAsAdmin->notFound)->toBeTrue();

    // Acting as root itself: root cannot delete itself via UI, service, repository, or Eloquent model
    $this->actingAs($root->fresh());
    $rootUi = uiScenario($this, UsersManager::class, ['reset' => true]);
    $rootUi->action('lst_items', 'item_selected', ['selected' => [$root->id]])->assertOk();
    expect($rootUi->component('btn_delete')->data()['visible'] ?? true)->toBeFalse()
        ->and($rootUi->component('btn_save')->data()['visible'] ?? true)->toBeFalse();

    $rootScreen = \Idei\Usim\Screen::make(UsersManager::class);
    $rootScreen->render();
    $rootScreen->onItemSelected(['selected' => [$root->id]]);
    $rootScreen->getUiChanges()->reset();
    $rootScreen->onRequestDelete();
    expect($rootScreen->getUiChanges()->all())->not->toHaveKey('modal');

    $userRepo = app(\Idei\Usim\Contracts\Repositories\UserRepositoryInterface::class);
    expect($service->deleteWithResult($root->id)->isSuccess())->toBeFalse()
        ->and($userRepo->delete($root->id))->toBeFalse()
        ->and($root->fresh()->delete())->toBeFalse()
        ->and($root->fresh())->not->toBeNull();
});

it('restricts assigning or revoking the developer role exclusively to root and blocks it in unit governance', function () {
    /** @var TestCase $this */
    app(RoleAndPermissionSyncService::class)->sync();
    $root = $this->createRootUser();
    $admin = \App\Models\User::factory()->create(['email' => 'admin.dev.guard@example.test', 'name' => 'Admin Guard']);
    $target = \App\Models\User::factory()->create(['email' => 'target.dev.guard@example.test', 'name' => 'Target Guard']);
    $mainUnit = UsimUnit::firstOrCreate(['slug' => 'main']);

    $admin->usimUnits()->syncWithoutDetaching([$mainUnit->id]);
    $target->usimUnits()->syncWithoutDetaching([$mainUnit->id]);
    setPermissionsTeamId($mainUnit->id);
    $admin->syncRoles(['admin']);
    $target->syncRoles(['user']);
    setPermissionsTeamId(null);

    // 1. UnitGovernancePolicy treats developer as a reserved system role
    expect((new \Idei\Usim\Services\Units\UnitGovernancePolicy)->isReservedSystemRole('developer'))->toBeTrue();

    // 2. Root sees developer in UsersManager and can assign it to target
    $this->actingAs($root);
    $rootUi = uiScenario($this, UsersManager::class, ['reset' => true]);
    $rootUi->action('lst_items', 'item_selected', ['selected' => [$target->id]])->assertOk();
    $rootOptions = array_column($rootUi->component('chk_roles')->data()['options'] ?? [], 'value');
    expect($rootOptions)->toContain('developer');

    $rootUi->action('btn_save', 'save_detail', ['chk_roles' => ['developer', 'user']])->assertOk();
    setPermissionsTeamId($mainUnit->id);
    expect($target->fresh()->hasRole('developer'))->toBeTrue()
        ->and($target->fresh()->hasRole('user'))->toBeTrue();
    setPermissionsTeamId(null);

    // 3. Non-root admin does NOT see developer, cannot assign it via service, and preserves it when editing other roles
    $this->actingAs($admin->fresh());
    $adminUi = uiScenario($this, UsersManager::class, ['reset' => true]);
    $adminUi->action('lst_items', 'item_selected', ['selected' => [$target->id]])->assertOk();
    $adminOptions = array_column($adminUi->component('chk_roles')->data()['options'] ?? [], 'value');
    expect($adminOptions)->not->toContain('developer')
        ->and($adminOptions)->toContain('user');

    $service = app(\Idei\Usim\Services\Admin\UserMasterDetailService::class);
    $createAttempt = $service->createWithResult(new \Idei\Usim\DTOs\Admin\UserDetailDTO(
        name: 'Sneaky Dev',
        email: 'sneaky.dev@example.test',
        password: 'Password123!',
        passwordConfirmation: 'Password123!',
        roles: ['developer'],
    ));
    $escalateSelf = $service->updateWithResult($admin->id, new \Idei\Usim\DTOs\Admin\UserDetailDTO(
        id: $admin->id,
        name: $admin->name,
        email: $admin->email,
        roles: ['admin', 'developer'],
    ));
    expect($createAttempt->isSuccess())->toBeFalse()
        ->and($escalateSelf->isSuccess())->toBeFalse();

    // Updating target's visible roles as non-root admin preserves target's hidden developer role
    $preserveUpdate = $service->updateWithResult($target->id, new \Idei\Usim\DTOs\Admin\UserDetailDTO(
        id: $target->id,
        name: $target->name,
        email: $target->email,
        roles: ['user'],
    ));
    expect($preserveUpdate->isSuccess())->toBeTrue();
    setPermissionsTeamId($mainUnit->id);
    expect($target->fresh()->hasRole('developer'))->toBeTrue()
        ->and($target->fresh()->hasRole('user'))->toBeTrue();
    setPermissionsTeamId(null);
});
