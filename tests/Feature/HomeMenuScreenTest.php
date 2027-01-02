<?php

// @usim: feature="core", type="test"

use App\Models\User;
use App\UI\Screens\About;
use App\UI\Screens\Home;
use App\UI\Screens\Menu;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Screens\Admin\TranslateManager;
use Idei\Usim\Screens\Admin\UsersManager;
use Idei\Usim\Screens\Auth\Login;
use Idei\Usim\Screens\Auth\Profile;
use Idei\Usim\Screens\Auth\Register;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Idei\Usim\Support\UIStateManager;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

beforeEach(function () {
    /** @var TestCase $this */
    $this->useFullPackageUsimConfig();
    app(RoleAndPermissionSyncService::class)->sync();
});

it('returns home screen with expected core components', function () {
    /** @var TestCase $this */
    $ui = uiScenario($this, Home::class, ['reset' => true]);

    $welcomeUsim = $ui->component('welcome_usim');

    $welcomeUsim->expect('type')->toBe('label');
    expect($welcomeUsim->data()['html'] ?? null)->not->toBeNull();

    $ui->assertNoIssues();
});

it('home screen renders the landing html fragment', function () {
    /** @var TestCase $this */
    $ui = uiScenario($this, Home::class, ['reset' => true]);

    $data = $ui->component('welcome_usim')->data();

    expect($data['type'] ?? null)->toBe('label');
    expect($data['html'] ?? '')->toContain('class="wf"');

    $ui->assertNoIssues();
});

it('home screen fragment contains expected landing sections', function () {
    /** @var TestCase $this */
    $ui = uiScenario($this, Home::class, ['reset' => true]);

    $html = $ui->component('welcome_usim')->data()['html'] ?? '';

    expect($html)->toContain('class="wf"')
        ->toContain('class="wf-hero"')
        ->toContain('v5.5.1')
        ->toContain('id="architecture"')
        ->toContain('id="design-tools"')
        ->toContain('id="commands"')
        ->toContain('id="examples"')
        ->toContain('id="getting-started"')
        ->toContain('id="institutes"')
        ->toContain('Idei-circular.png');

    $ui->assertNoIssues();
});

it('about screen renders v5.5.1 and Instituto de Informatica in both es and en locales', function () {
    $originalLocale = app()->getLocale();

    try {
        foreach (['es', 'en'] as $locale) {
            app()->setLocale($locale);

            /** @var TestCase $this */
            $ui = uiScenario($this, About::class, ['reset' => true]);
            $lblMessage = $ui->component('lbl_message')->data();
            $html = is_string($lblMessage['html'] ?? null) ? $lblMessage['html'] : '';

            expect($html)
                ->toContain('v5.5.1')
                ->toContain('Instituto de Informática')
                ->toContain('IDEI');

            $ui->assertNoIssues();
        }
    } finally {
        app()->setLocale($originalLocale);
    }
});

it('hides design tool links on landing in production and non-localhost requests', function () {
    $originalEnv = app()->environment();
    $originalOverlay = config('usim.design.overlay');
    $originalAddr = request()->server->get('REMOTE_ADDR');

    try {
        // Production must never expose design links even from loopback IP
        app()->detectEnvironment(static fn (): string => 'production');
        config(['usim.design.overlay' => true]);
        request()->server->set('REMOTE_ADDR', '127.0.0.1');

        $prodHtml = view('landing', ['title' => 'USIM'])->render();
        expect($prodHtml)->not->toContain('href="/design"');
        expect($prodHtml)->not->toContain('href="/_usim/design"');
        expect($prodHtml)->not->toContain('href="/_usim/install?mode=day2"');
        expect($prodHtml)->not->toContain('href="/?usim_design=1"');

        // Local env with non-localhost remote IP must also hide design links
        app()->detectEnvironment(static fn (): string => 'local');
        config(['usim.design.overlay' => true]);
        request()->server->set('REMOTE_ADDR', '203.0.113.10');

        $remoteHtml = view('landing', ['title' => 'USIM'])->render();
        expect($remoteHtml)->not->toContain('href="/design"');
        expect($remoteHtml)->not->toContain('href="/_usim/design"');
        expect($remoteHtml)->not->toContain('href="/_usim/install?mode=day2"');
        expect($remoteHtml)->not->toContain('href="/?usim_design=1"');
    } finally {
        app()->detectEnvironment(static fn (): string => $originalEnv);
        config(['usim.design.overlay' => $originalOverlay]);
        if ($originalAddr === null) {
            request()->server->remove('REMOTE_ADDR');
        } else {
            request()->server->set('REMOTE_ADDR', $originalAddr);
        }
    }
});

it('shows design tool links on landing in local localhost mode', function () {
    $originalEnv = app()->environment();
    $originalOverlay = config('usim.design.overlay');
    $originalAddr = request()->server->get('REMOTE_ADDR');

    try {
        app()->detectEnvironment(static fn (): string => 'local');
        config(['usim.design.overlay' => true]);
        request()->server->set('REMOTE_ADDR', '127.0.0.1');

        $html = view('landing', ['title' => 'USIM'])->render();
        expect($html)
            ->toContain('href="/design"')
            ->toContain('href="/_usim/design"')
            ->toContain('href="/_usim/install?mode=day2"')
            ->toContain('href="/?usim_design=1"');
    } finally {
        app()->detectEnvironment(static fn (): string => $originalEnv);
        config(['usim.design.overlay' => $originalOverlay]);
        if ($originalAddr === null) {
            request()->server->remove('REMOTE_ADDR');
        } else {
            request()->server->set('REMOTE_ADDR', $originalAddr);
        }
    }
});

it('home fragment theme follows global document theme contract', function () {
    /** @var TestCase $this */
    $ui = uiScenario($this, Home::class, ['reset' => true]);

    $html = $ui->component('welcome_usim')->data()['html'] ?? '';

    expect($html)->toContain('class="wf"');
    expect($html)->not->toContain('class="wf" data-theme="dark"');
    expect($html)->toContain('html[data-theme="light"] .wf');
    expect($html)->toContain('body[data-theme="light"] .wf');

    $ui->assertNoIssues();
});

it('home screen fragment is non-empty regardless of locale', function () {
    $originalLocale = app()->getLocale();
    app()->setLocale('es');

    /** @var TestCase $this */
    $ui = uiScenario($this, Home::class, ['reset' => true]);
    $html = $ui->component('welcome_usim')->data()['html'] ?? '';

    expect($html)->not->toBeEmpty();

    app()->setLocale($originalLocale);

    $ui->assertNoIssues();
});

it('returns menu screen for guests with login and register buttons on the right bar', function () {
    $originalLocale = app()->getLocale();

    foreach (['es', 'en'] as $locale) {
        app()->setLocale($locale);

        /** @var TestCase $this */
        $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);
        $decodedStorage = json_decode($ui->opaqueUsim(), true);
        $storage = is_array($decodedStorage) ? $decodedStorage : [];
        $rawMenuLang = $storage['store_lang'] ?? app()->getLocale();
        $menuLang = is_string($rawMenuLang) ? $rawMenuLang : app()->getLocale();

        $mainMenu = $ui->component('main_menu')->data();
        $rightSection = $ui->component('menu_right_section')->data();
        $userMenu = $ui->component('user_menu')->data();
        $btnLogin = $ui->component('btn_login')->data();
        $btnRegister = $ui->component('btn_register')->data();
        $themeToggle = $ui->component('theme_toggle')->data();
        expect($rightSection['justify_content'] ?? null)->toBe('flex-end');
        $homeLabel = t('screens.menu.items.home', [], $menuLang);
        $aboutLabel = t('screens.about.menu_title', [], $menuLang);
        $mainMenuItems = is_array($mainMenu['items'] ?? null) ? $mainMenu['items'] : [];
        expect(menuItemsContainLabel($mainMenuItems, $homeLabel))->toBeTrue();
        expect(menuItemsContainLabel($mainMenuItems, $aboutLabel))->toBeTrue();

        $loginParams = is_array($btnLogin['parameters'] ?? null) ? $btnLogin['parameters'] : [];
        expect($btnLogin['type'] ?? null)->toBe('button');
        expect($btnLogin['visible'] ?? true)->toBeTrue();
        expect($btnLogin['action'] ?? null)->toBe('showScreen');
        expect($loginParams['screen'] ?? null)->toBe(Login::class);
        expect($loginParams['modal'] ?? null)->toBeTrue();
        expect($btnLogin['label'] ?? null)->toBe(Login::getMenuLabel());

        $registerParams = is_array($btnRegister['parameters'] ?? null) ? $btnRegister['parameters'] : [];
        expect($btnRegister['type'] ?? null)->toBe('button');
        expect($btnRegister['visible'] ?? true)->toBeTrue();
        expect($btnRegister['action'] ?? null)->toBe('showScreen');
        expect($registerParams['screen'] ?? null)->toBe(Register::class);
        expect($registerParams['modal'] ?? null)->toBeTrue();
        expect($btnRegister['label'] ?? null)->toBe(Register::getMenuLabel());

        expect($userMenu['type'] ?? null)->toBe('menudropdown');
        expect($userMenu['visible'] ?? true)->toBeFalse();
        expect($userMenu['items'] ?? [])->toBeEmpty();
        expect($themeToggle['icon_color'] ?? null)->toBeNull();
        expect($themeToggle['icon_size'] ?? null)->toBeNull();
        expect($themeToggle['icon'] ?? '')->toContain('theme-icon-');

        $ui->assertNoIssues();
    }

    app()->setLocale($originalLocale);
});

it('returns menu screen for authenticated users with user trigger and logout option', function () {
    $originalLocale = app()->getLocale();

    foreach (['en', 'es'] as $locale) {
        app()->setLocale($locale);

        /** @var TestCase $this */
        /** @var User $user */
        $user = User::factory()->create([
            'name' => 'Menu Tester',
        ]);

        $this->actingAs($user);

        $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);
        $userMenu = $ui->component('user_menu')->data();
        $btnLogin = $ui->component('btn_login')->data();
        $btnRegister = $ui->component('btn_register')->data();

        expect($btnLogin['visible'] ?? true)->toBeFalse();
        expect($btnRegister['visible'] ?? true)->toBeFalse();

        expect($userMenu['type'] ?? null)->toBe('menudropdown');
        expect($userMenu['visible'] ?? true)->toBeTrue();

        $userTrigger = is_array($userMenu['trigger'] ?? null) ? $userMenu['trigger'] : [];
        $triggerLabel = is_string($userTrigger['label'] ?? null) ? $userTrigger['label'] : '';
        expect($triggerLabel)->toContain('Menu Tester');

        $userMenuItems = is_array($userMenu['items'] ?? null) ? $userMenu['items'] : [];
        expect(menuItemsContainLabel($userMenuItems, t('screens.menu.items.logout')))->toBeTrue();
        expect(menuItemsContainLabel($userMenuItems, t('screens.menu.items.register')))->toBeFalse();

        $ui->assertNoIssues();
    }

    app()->setLocale($originalLocale);
});

it('shows profile, logout and admin dashboard items after admin login', function () {
    /** @var TestCase $this */
    $this->loginAs('root');

    $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);
    $mainMenu = $ui->component('main_menu')->data();
    $userMenu = $ui->component('user_menu')->data();
    $mainMenuItems = is_array($mainMenu['items'] ?? null) ? $mainMenu['items'] : [];
    $userMenuItems = is_array($userMenu['items'] ?? null) ? $userMenu['items'] : [];

    expect(menuItemsContainLabel($mainMenuItems, UsersManager::getMenuLabel()))->toBeTrue();
    expect(menuItemsContainLabel($userMenuItems, Profile::getMenuLabel()))->toBeTrue();
    expect(menuItemsContainLabel($userMenuItems, t('screens.menu.items.logout')))->toBeTrue();

    $ui->assertNoIssues();
});

it('shows profile/logout and hides admin dashboard after regular user login', function () {
    $rawRole = config('usim.default_registering_role', 'user');
    $defaultRegisteringRole = is_string($rawRole) ? $rawRole : 'user';
    /** @var TestCase $this */
    $this->loginAs($defaultRegisteringRole);

    $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);
    $mainMenu = $ui->component('main_menu')->data();
    $userMenu = $ui->component('user_menu')->data();
    $mainMenuItems = is_array($mainMenu['items'] ?? null) ? $mainMenu['items'] : [];
    $userMenuItems = is_array($userMenu['items'] ?? null) ? $userMenu['items'] : [];

    expect(menuItemsContainLabel($mainMenuItems, UsersManager::getMenuLabel()))->toBeFalse();
    expect(menuItemsContainLabel($userMenuItems, Profile::getMenuLabel()))->toBeTrue();
    expect(menuItemsContainLabel($userMenuItems, t('screens.menu.items.logout')))->toBeTrue();

    $ui->assertNoIssues();
});

it('hides unit dropdown for guests', function () {
    /** @var TestCase $this */
    $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);
    $data = $ui->component('unit_menu')->data();
    expect($data['visible'] ?? true)->toBeFalse();
    expect($data['items'] ?? [])->toBeEmpty();
    $ui->assertNoIssues();
});

it('hides unit dropdown for authenticated user with no units', function () {
    /** @var TestCase $this */
    $user = User::factory()->create(['name' => 'No Units User']);
    $this->actingAs($user);

    $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);
    $data = $ui->component('unit_menu')->data();
    expect($data['visible'] ?? true)->toBeFalse();
    expect($data['items'] ?? [])->toBeEmpty();
    $ui->assertNoIssues();
});

it('hides unit dropdown for authenticated user with only system unit', function () {
    /** @var TestCase $this */
    $unit = UsimUnit::firstOrCreate(['slug' => 'main'], ['type' => 'system']);
    $unit->update(['type' => 'system']);
    $user = User::factory()->create(['name' => 'Single Unit User']);
    $user->usimUnits()->attach($unit->id);
    $this->actingAs($user);

    $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);
    $data = $ui->component('unit_menu')->data();
    expect($data['visible'] ?? true)->toBeFalse();
    expect($data['items'] ?? [])->toBeEmpty();
    $ui->assertNoIssues();
});

it('shows unit dropdown for authenticated user with single operational unit', function () {
    /** @var TestCase $this */
    $unit = UsimUnit::firstOrCreate(['slug' => 'idei'], ['type' => 'institute']);
    $unit->update(['type' => 'institute']);
    $user = User::factory()->create(['name' => 'Single Operational Unit User']);
    $user->usimUnits()->attach($unit->id);
    $this->actingAs($user);

    $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);
    $data = $ui->component('unit_menu')->data();
    $trigger = is_array($data['trigger'] ?? null) ? $data['trigger'] : [];
    $items = is_array($data['items'] ?? null) ? $data['items'] : [];
    expect($data['visible'] ?? true)->toBeTrue();
    expect($trigger['label'] ?? '')->toContain('🏢');
    expect(menuItemsContainLabel($items, '✓ '.($unit->display_name ?: 'Idei')))->toBeTrue();
    $ui->assertNoIssues();
});

it('includes unit dropdown when authenticated user has multiple units', function () {
    /** @var TestCase $this */
    $unit1 = UsimUnit::firstOrCreate(['slug' => 'main']);
    $unit1->update(['type' => 'department']);
    $unit2 = UsimUnit::firstOrCreate(['slug' => 'accounting'], ['type' => 'department']);
    $user = User::factory()->create(['name' => 'Multi Unit User']);
    $user->usimUnits()->attach([$unit1->id, $unit2->id]);
    $this->actingAs($user);

    $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);
    $unitMenu = $ui->component('unit_menu');

    expect($unitMenu)->not->toBeNull();
    $data = $unitMenu->data();
    $trigger = is_array($data['trigger'] ?? null) ? $data['trigger'] : [];
    $items = is_array($data['items'] ?? null) ? $data['items'] : [];
    expect($data['type'] ?? null)->toBe('menudropdown');
    expect($trigger['label'] ?? '')->toContain('🏢');
    expect(menuItemsContainLabel($items, '✓ '.($unit1->display_name ?: 'Main')))->toBeTrue();
    expect(menuItemsContainLabel($items, 'Accounting'))->toBeTrue();

    $ui->assertNoIssues();
});

it('allows switching units when user has multiple units', function () {
    /** @var TestCase $this */
    $unit1 = UsimUnit::firstOrCreate(['slug' => 'main']);
    $unit1->update(['type' => 'department']);
    $unit2 = UsimUnit::firstOrCreate(['slug' => 'finance'], ['type' => 'department']);
    $user = User::factory()->create(['name' => 'Switch Unit User']);
    $user->usimUnits()->attach([$unit1->id, $unit2->id]);
    $this->actingAs($user);

    $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);
    expect($ui->component('unit_menu'))->not->toBeNull();

    $ui->action('unit_menu', 'changeUnit', ['unit' => 'finance', 'unit_id' => $unit2->id]);
    expect(UIStateManager::getKeyValue('active_unit'))->toBe('finance');
    expect(getPermissionsTeamId())->toBe($unit2->id);
});

it('allows root to switch to operational unit comunicacion and does not retain store_unit in storage payload', function () {
    /** @var TestCase $this */
    $rootUser = $this->provisionConfiguredUser('root');
    $this->actingAs($rootUser);

    $unit1 = UsimUnit::firstOrCreate(['slug' => 'idei'], ['type' => 'department']);
    $comUnit = UsimUnit::firstOrCreate(['slug' => 'comunicación'], ['type' => 'department']);

    $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);
    $response = $ui->action('unit_menu', 'changeUnit', ['unit' => 'comunicación', 'unit_id' => $comUnit->id]);
    $response->assertOk();

    expect(UIStateManager::getKeyValue('active_unit'))->toBe('comunicación');
    expect(getPermissionsTeamId())->toBe($comUnit->id);

    expect(UIStateManager::getActiveUnit())->toBe('comunicación');

    $storagePayload = $response->json('storage.usim-framework');
    if (is_string($storagePayload)) {
        $decoded = json_decode($storagePayload, true);
        expect(is_array($decoded) ? ($decoded['store_unit'] ?? null) : null)->toBeNull();
    }
});

it('redirects to role default home screen on unit change based on unit roles', function () {
    /** @var TestCase $this */
    $oafaUnit = UsimUnit::firstOrCreate(['slug' => 'oafa'], ['type' => 'institute']);
    $ideiUnit = UsimUnit::firstOrCreate(['slug' => 'idei'], ['type' => 'institute']);

    if (config('usim.users.admin')) {
        $user = $this->provisionConfiguredUser('admin');
    } else {
        $user = User::factory()->create(['name' => 'Admin User', 'email' => 'admin@example.com']);
        $user->usimUnits()->sync([$oafaUnit->id, $ideiUnit->id]);
        $roleAdmin = Role::findOrCreate('admin', 'web');
        $roleTranslator = Role::findOrCreate('translator', 'web');
        setPermissionsTeamId($oafaUnit->id);
        $user->assignRole($roleAdmin);
        setPermissionsTeamId($ideiUnit->id);
        $user->assignRole($roleTranslator);
    }
    $this->actingAs($user);

    // Start in OAFA
    setPermissionsTeamId($oafaUnit->id);
    UIStateManager::storeKeyValue('active_unit', 'oafa');

    $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);

    // Switch to IDEI: role in IDEI is translator, so it should navigate to TranslateManager
    $response = $ui->action('unit_menu', 'changeUnit', ['unit' => 'idei', 'unit_id' => $ideiUnit->id]);
    $response->assertOk();
    $targetPath = $response->json('navigate.url') ?? $response->json('redirect');
    expect($targetPath)->toBe(TranslateManager::getRoutePath());
    expect(UIStateManager::getKeyValue('active_unit'))->toBe('idei');
    expect(getPermissionsTeamId())->toBe($ideiUnit->id);

    // Switch back to OAFA: role in OAFA is admin, so it should navigate to UsersManager
    $uiOafa = uiScenario($this, Menu::class, ['parent' => 'menu']);
    $responseOafa = $uiOafa->action('unit_menu', 'changeUnit', ['unit' => 'oafa', 'unit_id' => $oafaUnit->id]);
    $responseOafa->assertOk();
    $targetPathOafa = $responseOafa->json('navigate.url') ?? $responseOafa->json('redirect');
    expect($targetPathOafa)->toBe(UsersManager::getRoutePath());
    expect(UIStateManager::getKeyValue('active_unit'))->toBe('oafa');
    expect(getPermissionsTeamId())->toBe($oafaUnit->id);
});

it('redirects to highest priority role home screen when unit has multiple roles', function () {
    /** @var TestCase $this */
    $ideiUnit = UsimUnit::firstOrCreate(['slug' => 'idei'], ['type' => 'institute']);

    if (config('usim.users.test')) {
        $user = $this->provisionConfiguredUser('test'); // has idei => ['admin', 'translator']
    } else {
        $user = User::factory()->create(['name' => 'Test User', 'email' => 'test@example.com']);
        $user->usimUnits()->sync([$ideiUnit->id]);
        $roleAdmin = Role::findOrCreate('admin', 'web');
        $roleTranslator = Role::findOrCreate('translator', 'web');
        setPermissionsTeamId($ideiUnit->id);
        $user->assignRole($roleAdmin);
        $user->assignRole($roleTranslator);
    }
    $this->actingAs($user);

    $otherUnit = UsimUnit::firstOrCreate(['slug' => 'other_dept'], ['type' => 'department']);
    $user->usimUnits()->syncWithoutDetaching([$otherUnit->id]);

    // Start in other_dept
    setPermissionsTeamId($otherUnit->id);
    UIStateManager::storeKeyValue('active_unit', 'other_dept');

    $ui = uiScenario($this, Menu::class, ['parent' => 'menu']);

    // Switch to IDEI: user has ['admin', 'translator'] in idei. Admin priority (1) > Translator priority (2)
    $response = $ui->action('unit_menu', 'changeUnit', ['unit' => 'idei', 'unit_id' => $ideiUnit->id]);
    $response->assertOk();
    $targetPath = $response->json('navigate.url') ?? $response->json('redirect');
    expect($targetPath)->toBe(UsersManager::getRoutePath());
});
