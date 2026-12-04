<?php

use App\UI\Screens\Home;
use Idei\Usim\Screen;
use Idei\Usim\Support\ScreenRootRegistry;
use Idei\Usim\UIChangesCollector;
use Tests\Fixtures\Layout\Screens\Admin\AdminMenu;
use Tests\Fixtures\Layout\Screens\Testing\CustomAdminFramedScreen;
use Tests\Fixtures\Layout\Screens\Testing\CustomKioskScreen;
use Tests\Fixtures\Layout\Screens\Testing\CustomSlugFramedScreen;
use Tests\TestCase;

beforeEach(function () {
    ScreenRootRegistry::registerRoot(
        'Tests\\Fixtures\\Layout\\Screens',
        base_path('tests/Fixtures/Layout/Screens'),
    );
});

afterEach(function () {
    ScreenRootRegistry::clearAdditionalRoots();
});

it('frames standard screens with MainLayout and main_menu_container slot', function () {
    /** @var TestCase $this */
    $ui = uiScenario($this, Home::class, ['reset' => true]);

    $mainMenuContainer = $ui->component('main_menu_container');
    expect($mainMenuContainer)->not->toBeNull();

    $contentContainer = $ui->component('content_container');
    expect($contentContainer)->not->toBeNull();

    // Contains the embedded menu
    $mainMenu = $ui->component('main_menu');
    expect($mainMenu)->not->toBeNull();
    expect($mainMenu->data()['type'])->toBe('menudropdown');

    // Contains home screen components inside content slot
    $welcome = $ui->component('welcome_usim');
    expect($welcome)->not->toBeNull();

    // Root container must align items to start and stretch so the top menu stays anchored at top
    $homeScreen = Home::make();
    $homeScreen->render(shouldReset: true);
    $root = null;
    foreach (app(UIChangesCollector::class)->all() as $comp) {
        if (is_array($comp) && ($comp['root'] ?? false)) {
            $root = $comp;
            break;
        }
    }
    expect($root)->not->toBeNull();
    expect($root['justify_content'] ?? null)->toBe('flex-start');
    expect($root['align_items'] ?? null)->toBe('stretch');
});

it('renders screens without layout when layout is null (kiosk / standalone mode)', function () {
    /** @var TestCase $this */
    expect(CustomKioskScreen::hasLayout())->toBeFalse();
    expect(CustomKioskScreen::getLayoutClass())->toBeNull();

    $ui = uiScenario($this, CustomKioskScreen::class, ['reset' => true]);

    // Should NOT have layout slots
    expect(fn () => $ui->component('main_menu_container'))->toThrow(RuntimeException::class);
    expect(fn () => $ui->component('main_menu'))->toThrow(RuntimeException::class);

    // Should have its own content
    $title = $ui->component('kiosk_title');
    expect($title)->not->toBeNull();
    expect($title->data()['text'])->toBe('Standalone Kiosk');
});

it('supports custom menu screen by class string in layout composition', function () {
    /** @var TestCase $this */
    $ui = uiScenario($this, CustomAdminFramedScreen::class, ['reset' => true]);

    // Has layout slots
    expect($ui->component('main_menu_container'))->not->toBeNull();
    expect($ui->component('content_container'))->not->toBeNull();

    // Embedded menu is AdminMenu (has admin_menu dropdown, not standard main_menu)
    $adminMenu = $ui->component('admin_menu');
    expect($adminMenu)->not->toBeNull();
    expect($adminMenu->data()['type'])->toBe('menudropdown');
    $trigger = is_array($adminMenu->data()['trigger'] ?? null) ? $adminMenu->data()['trigger'] : [];
    expect($trigger['label'] ?? '')->toBe('⚡ Admin');

    // Screen content
    expect($ui->component('admin_screen_title')->data()['text'])->toBe('Admin Screen Content');
});

it('supports custom menu screen by route slug in layout composition', function () {
    /** @var TestCase $this */
    $resolved = Screen::resolveScreenClassFromSlug('admin/admin-menu');
    expect($resolved)->toBe(AdminMenu::class);

    $ui = uiScenario($this, CustomSlugFramedScreen::class, ['reset' => true]);

    $adminMenu = $ui->component('admin_menu');
    expect($adminMenu)->not->toBeNull();
    $trigger = is_array($adminMenu->data()['trigger'] ?? null) ? $adminMenu->data()['trigger'] : [];
    expect($trigger['label'] ?? '')->toBe('⚡ Admin');
});

it('resolves screen slug bidirectionally', function () {
    expect(Screen::resolveScreenSlug(AdminMenu::class))->toBe('admin/admin-menu');
    expect(Screen::resolveScreenClassFromSlug('admin/admin-menu'))->toBe(AdminMenu::class);
    expect(Screen::resolveScreenSlug(Home::class))->toBe('home');
});

it('preserves store_theme and initializes embedded menu with dark theme when incoming storage is dark', function () {
    /** @var TestCase $this */
    $response = $this->getJson(
        screenApiUrl(Home::class, ['reset' => true]),
        ['X-USIM-Storage' => (string) json_encode(['store_theme' => 'dark'])]
    );

    $response->assertOk();
    /** @var array<string, mixed> $data */
    $data = $response->json();

    $rawStorageKey = config('usim.front_store_key', 'my-app');
    $storageKey = is_string($rawStorageKey) ? $rawStorageKey : 'my-app';
    $storageBag = is_array($data['storage'] ?? null) ? $data['storage'] : [];
    $rawStorageJson = is_string($storageBag[$storageKey] ?? null) ? $storageBag[$storageKey] : '{}';
    $decoded = json_decode($rawStorageJson, true);
    $storage = is_array($decoded) ? $decoded : [];

    expect($storage['store_theme'] ?? null)->toBe('dark');

    $themeToggle = findComponentByName($data, 'theme_toggle');
    expect($themeToggle)->not->toBeNull();
    expect($themeToggle['icon'] ?? '')->toContain('theme-icon-dark.svg');
});

it('preserves store_theme when navigating between screens with layout', function () {
    /** @var TestCase $this */
    $rawStorageKey = config('usim.front_store_key', 'my-app');
    $storageKey = is_string($rawStorageKey) ? $rawStorageKey : 'my-app';

    // 1. Initial screen (Home) requested with dark theme
    $homeResponse = $this->getJson(
        screenApiUrl(Home::class, ['reset' => true]),
        ['X-USIM-Storage' => (string) json_encode(['store_theme' => 'dark'])]
    );
    $homeResponse->assertOk();
    /** @var array<string, mixed> $homeData */
    $homeData = $homeResponse->json();
    $homeBag = is_array($homeData['storage'] ?? null) ? $homeData['storage'] : [];
    $homeJson = is_string($homeBag[$storageKey] ?? null) ? $homeBag[$storageKey] : '{}';
    $decodedHome = json_decode($homeJson, true);
    $homeStorage = is_array($decodedHome) ? $decodedHome : [];
    expect($homeStorage['store_theme'] ?? null)->toBe('dark');

    // 2. Next screen (CustomSlugFramedScreen) requested with the storage from previous response
    $nextResponse = $this->getJson(
        screenApiUrl(CustomSlugFramedScreen::class),
        ['X-USIM-Storage' => (string) json_encode(['store_theme' => $homeStorage['store_theme'] ?? 'dark'])]
    );
    $nextResponse->assertOk();
    /** @var array<string, mixed> $nextData */
    $nextData = $nextResponse->json();
    $nextBag = is_array($nextData['storage'] ?? null) ? $nextData['storage'] : [];
    $nextJson = is_string($nextBag[$storageKey] ?? null) ? $nextBag[$storageKey] : '{}';
    $decodedNext = json_decode($nextJson, true);
    $nextStorage = is_array($decodedNext) ? $decodedNext : [];
    expect($nextStorage['store_theme'] ?? null)->toBe('dark');
});
