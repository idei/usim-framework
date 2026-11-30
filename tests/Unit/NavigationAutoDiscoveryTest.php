<?php

declare(strict_types=1);

require_once __DIR__.'/../Fixtures/Navigation/FixtureNavigationScreens.php';

use App\UI\Navigation\Menus\MainMenu;
use App\UI\Screens\Demo\ButtonDemo;
use App\UI\Screens\Demo\RightPanelDemo;
use App\UI\Screens\Demo\SlotProjectionDemo;
use Idei\Usim\Navigation\AutoDiscoveredMenuProvider;
use Idei\Usim\Navigation\Discovery\ManifestScreenCandidateSource;
use Idei\Usim\Navigation\Discovery\MenuTextResolver;
use Idei\Usim\Navigation\Discovery\ScreenCandidateSourceInterface;
use Idei\Usim\Navigation\MenuBuilder;
use Idei\Usim\Screen;
use Idei\Usim\Screens\SidebarSubmenuPanel;
use Idei\Usim\Support\Config\ConfigReader;
use Idei\Usim\Support\Config\MenuGroupConfig;
use Idei\Usim\Support\Config\MenuScreenConfig;
use Idei\Usim\Support\Config\NavigationConfig;
use Idei\Usim\Support\Config\NavigationDiscoveryMode;
use Idei\Usim\Support\UsimConfig;
use Idei\Usim\UIChangesCollector;
use Tests\Fixtures\Navigation\Screens\About as FixtureAbout;
use Tests\Fixtures\Navigation\Screens\Admin\SecretConsole as FixtureSecretConsole;
use Tests\Fixtures\Navigation\Screens\Auth\Login as FixtureAuthLogin;
use Tests\Fixtures\Navigation\Screens\BrokenAccessScreen as FixtureBrokenAccess;
use Tests\Fixtures\Navigation\Screens\Catalog\CategoryManager as FixtureCategoryManager;
use Tests\Fixtures\Navigation\Screens\Catalog\Pricing\DiscountManager as FixtureDiscountManager;
use Tests\Fixtures\Navigation\Screens\Catalog\ProductManager as FixtureProductManager;
use Tests\Fixtures\Navigation\Screens\Catalog\TagManager as FixtureTagManager;
use Tests\Fixtures\Navigation\Screens\DummyLayout as FixtureDummyLayout;
use Tests\Fixtures\Navigation\Screens\HiddenScreen as FixtureHiddenScreen;
use Tests\Fixtures\Navigation\Screens\Home as FixtureHome;
use Tests\Fixtures\Navigation\Screens\KioskOnlyScreen as FixtureKioskOnly;
use Tests\Fixtures\Navigation\Screens\MenuStub as FixtureMenuStub;
use Tests\Fixtures\Navigation\Screens\SampleDialog as FixtureSampleDialog;

/**
 * @param  list<class-string<Screen>>  $screens
 */
function makeCandidateSource(array $screens): ScreenCandidateSourceInterface
{
    return new class($screens) implements ScreenCandidateSourceInterface
    {
        /** @param list<class-string<Screen>> $screens */
        public function __construct(private readonly array $screens) {}

        public function discover(UsimConfig $usimConfig): array
        {
            return $this->screens;
        }
    };
}

/**
 * @param  array<string, mixed>  $navConfig
 * @param  list<class-string<Screen>>  $candidates
 * @return list<array<string, mixed>>
 */
function buildFixtureMenu(array $navConfig, array $candidates, ?Closure $beforeDiscover = null, ?Closure $afterDiscover = null): array
{
    $originalNamespace = config('usim.screens_namespace');
    $originalNavigation = config('usim.navigation');

    config()->set('usim.screens_namespace', 'Tests\\Fixtures\\Navigation\\Screens');
    config()->set('usim.navigation', $navConfig);
    app()->forgetInstance(UsimConfig::class);

    try {
        $builder = MenuBuilder::make('fixture_menu');
        if ($beforeDiscover !== null) {
            $beforeDiscover($builder);
        }

        $provider = new AutoDiscoveredMenuProvider(
            candidateSource: makeCandidateSource($candidates),
            navigationConfig: NavigationConfig::fromArray($navConfig),
        );
        $builder->provider($provider);

        if ($afterDiscover !== null) {
            $afterDiscover($builder);
        }

        return $builder->renderNavTree('fixture_nav')->getItems();
    } finally {
        config()->set('usim.screens_namespace', $originalNamespace);
        config()->set('usim.navigation', $originalNavigation);
        app()->forgetInstance(UsimConfig::class);
    }
}

beforeEach(function () {
    FixtureTagManager::$allowAccess = false;
    FixtureSecretConsole::$allowAccess = false;
});

it('auto-discovers folder dropdowns with i18n labels, omits forbidden folders, and excludes technical screens', function () {
    app()->setLocale('es');

    $items = buildFixtureMenu(
        navConfig: [],
        candidates: [
            FixtureHome::class,
            FixtureAbout::class,
            FixtureCategoryManager::class,
            FixtureProductManager::class,
            FixtureTagManager::class,       // denied
            FixtureSecretConsole::class,    // denied -> Admin folder must NOT appear
            FixtureAuthLogin::class,        // excluded folder Auth
            FixtureHiddenScreen::class,     // $showInMenu = false
            FixtureKioskOnly::class,        // $layout = null
            FixtureDummyLayout::class,      // AbstractLayout
            FixtureMenuStub::class,         // excluded screen name
            FixtureSampleDialog::class,     // excluded suffix Dialog
            FixtureBrokenAccess::class,     // throws in checkAccess
        ],
    );

    // Home (order 0, SVG 'home' icon replacing legacy emoji), About (root), Catalog (folder dropdown)
    expect($items)->toHaveCount(3);
    expect($items[0]['params']['screen'])->toBe(FixtureHome::class);
    expect($items[0]['icon'])->toBe('home');

    $catalogGroup = collect($items)->firstWhere('key', 'catalog');
    expect($catalogGroup)->not->toBeNull();
    expect($catalogGroup['label'])->toBe('Catálogo'); // resolved automatically from screens.menu.groups.catalog
    expect($catalogGroup['icon'])->toBe('layout-grid');
    expect($catalogGroup['submenu'])->toHaveCount(2);

    // CategoryManager has static $menuOrder = 30 -> comes before ProductManager (default 500)
    expect($catalogGroup['submenu'][0]['params']['screen'])->toBe(FixtureCategoryManager::class);
    expect($catalogGroup['submenu'][0]['icon'])->toBe('folder');
    expect($catalogGroup['submenu'][1]['params']['screen'])->toBe(FixtureProductManager::class);
    expect($catalogGroup['submenu'][1]['icon'])->toBe('🛍️');

    // Admin group must not appear because user has no access to SecretConsole
    expect(collect($items)->firstWhere('key', 'admin'))->toBeNull();

    app()->setLocale('en');
});

it('keeps single-item folder dropdown by default and supports collapse_single_item and flatten overrides', function () {
    FixtureSecretConsole::$allowAccess = true;

    // Default collapse_single_item = false -> Admin keeps its dropdown even with 1 accessible screen
    $grouped = buildFixtureMenu(
        navConfig: [],
        candidates: [FixtureSecretConsole::class],
    );

    expect($grouped)->toHaveCount(1);
    expect($grouped[0]['key'])->toBe('admin');
    expect($grouped[0]['submenu'])->toHaveCount(1);
    expect($grouped[0]['submenu'][0]['params']['screen'])->toBe(FixtureSecretConsole::class);

    // Global collapse_single_item = true -> single item promoted to root
    $collapsed = buildFixtureMenu(
        navConfig: ['collapse_single_item' => true],
        candidates: [FixtureSecretConsole::class],
    );

    expect($collapsed)->toHaveCount(1);
    expect($collapsed[0]['params']['screen'])->toBe(FixtureSecretConsole::class);
    expect($collapsed[0]['submenu'])->toBe([]);

    // Group flatten = true promotes multi-item folder directly to root
    $flattened = buildFixtureMenu(
        navConfig: [
            'groups' => [
                'Catalog' => ['flatten' => true],
            ],
        ],
        candidates: [FixtureCategoryManager::class, FixtureProductManager::class],
    );

    expect($flattened)->toHaveCount(2);
    expect(collect($flattened)->pluck('params.screen')->all())->toBe([
        FixtureCategoryManager::class,
        FixtureProductManager::class,
    ]);
});

it('supports discovery_mode only, disabled folders, exact screen order, items_order, icons (SVG & emoji), modal, and virtual relocation', function () {
    FixtureSecretConsole::$allowAccess = true;
    FixtureTagManager::$allowAccess = true;

    $items = buildFixtureMenu(
        navConfig: [
            'discovery_mode' => 'only',
            'groups' => [
                'Catalog' => [
                    'label' => 'My Custom Catalog',
                    'icon' => '📦',
                    'order' => 10,
                    'items_order' => [
                        'Catalog/TagManager',
                        FixtureProductManager::class,
                    ],
                ],
                'Admin' => [
                    'enabled' => false,
                ],
            ],
            'screens' => [
                FixtureAbout::class => [
                    'order' => 5,
                    'icon' => 'sparkles',
                    'label' => 'About App',
                    'modal' => true,
                ],
                'Catalog/TagManager' => [
                    'icon' => 'tag',
                ],
                FixtureAuthLogin::class => [
                    'group' => 'Catalog',
                    'order' => 999,
                    'label' => 'Moved Login',
                    'icon' => '🔐',
                ],
                FixtureCategoryManager::class => [
                    'visible' => false,
                ],
            ],
        ],
        candidates: [
            FixtureHome::class,
            FixtureAbout::class,
            FixtureCategoryManager::class,
            FixtureProductManager::class,
            FixtureTagManager::class,
            FixtureSecretConsole::class,
            FixtureAuthLogin::class,
        ],
    );

    // Top-level order: Home (0) -> About (5, modal: true, SVG 'sparkles') -> Catalog (10, emoji '📦')
    expect($items)->toHaveCount(3);
    expect($items[0]['params']['screen'])->toBe(FixtureHome::class);
    expect($items[1]['params']['screen'])->toBe(FixtureAbout::class);
    expect($items[1]['params']['modal'])->toBeTrue();
    expect($items[1]['label'])->toBe('About App');
    expect($items[1]['icon'])->toBe('sparkles');

    $catalog = $items[2];
    expect($catalog['key'])->toBe('catalog');
    expect($catalog['label'])->toBe('My Custom Catalog');
    expect($catalog['icon'])->toBe('📦');

    // Inside Catalog: items_order places TagManager first, ProductManager second, relocated Login last (CategoryManager hidden)
    $subScreens = collect($catalog['submenu'])->pluck('params.screen')->all();
    expect($subScreens)->toBe([
        FixtureTagManager::class,
        FixtureProductManager::class,
        FixtureAuthLogin::class,
    ]);
    expect($catalog['submenu'][0]['icon'])->toBe('tag');
    expect($catalog['submenu'][2]['icon'])->toBe('🔐');
    expect($catalog['submenu'][2]['label'])->toBe('Moved Login');
});

it('supports nested subfolders when max_depth > 1 and collapses them when max_depth = 1', function () {
    $flatDepth = buildFixtureMenu(
        navConfig: ['max_depth' => 1],
        candidates: [FixtureProductManager::class, FixtureDiscountManager::class],
    );

    expect($flatDepth)->toHaveCount(1);
    expect($flatDepth[0]['key'])->toBe('catalog');
    expect(collect($flatDepth[0]['submenu'])->pluck('params.screen')->all())
        ->toContain(FixtureProductManager::class, FixtureDiscountManager::class);

    $nestedDepth = buildFixtureMenu(
        navConfig: [
            'max_depth' => 2,
            'groups' => [
                'Catalog/Pricing' => [
                    'label' => 'Pricing Rules',
                    'icon' => 'percent',
                    'order' => 1,
                ],
            ],
        ],
        candidates: [FixtureProductManager::class, FixtureDiscountManager::class],
    );

    expect($nestedDepth)->toHaveCount(1);
    expect($nestedDepth[0]['key'])->toBe('catalog');

    $pricingSubgroup = collect($nestedDepth[0]['submenu'])->firstWhere('key', 'catalog.pricing');
    expect($pricingSubgroup)->not->toBeNull();
    expect($pricingSubgroup['label'])->toBe('Pricing Rules');
    expect($pricingSubgroup['icon'])->toBe('percent');
    expect($pricingSubgroup['submenu'][0]['params']['screen'])->toBe(FixtureDiscountManager::class);
});

it('deduplicates manually added screens, extends auto-discovered groups, auto-checks screenShow permissions, and prunes empty submenus', function () {
    $items = buildFixtureMenu(
        navConfig: [],
        candidates: [FixtureHome::class, FixtureProductManager::class, FixtureCategoryManager::class],
        beforeDiscover: static function (MenuBuilder $menu): void {
            $menu->screenShow(FixtureHome::class, label: 'Manual Home', icon: 'compass');
            $menu->extendGroup('catalog', static function (MenuBuilder $sub): void {
                $sub->action('Before Hook Action', 'custom_before', [], '⚡');
            });
            $menu->submenu('Empty Forbidden Group', static function (MenuBuilder $sub): void {
                $sub->screenShow(FixtureSecretConsole::class); // checkAccess() === false
            }, '🚫', key: 'empty-group');
        },
        afterDiscover: static function (MenuBuilder $menu): void {
            $menu->extendGroup('catalog', static function (MenuBuilder $sub): void {
                $sub->action('After Hook Action', 'custom_after', [], '✨');
            });
        },
    );

    // Home appears once (manual version kept, not duplicated), Empty Forbidden Group is pruned
    $homeMatches = collect($items)->filter(fn (array $i): bool => ($i['params']['screen'] ?? null) === FixtureHome::class);
    expect($homeMatches)->toHaveCount(1);
    expect($homeMatches->first()['label'])->toBe('Manual Home');
    expect(collect($items)->firstWhere('key', 'empty-group'))->toBeNull();

    // Both before and after extendGroup hooks ran on catalog
    $catalog = collect($items)->firstWhere('key', 'catalog');
    $actions = collect($catalog['submenu'])->pluck('action')->all();
    expect($actions)->toContain('custom_before', 'custom_after');
});

it('refactors MainMenu and DemosMenuProvider to auto-discover Demo screens and attach abort_error action', function () {
    $nav = MenuBuilder::make('main_menu')
        ->provider(MainMenu::class)
        ->renderNavTree('main_menu_test');

    $items = $nav->getItems();
    $demoGroup = collect($items)->firstWhere('key', 'demo');

    expect($demoGroup)->not->toBeNull();
    expect($demoGroup['label'])->toBe(t('screens.menu.items.demos'));
    expect($demoGroup['icon'])->toBe('🎮');

    $demoScreens = collect($demoGroup['submenu'])->pluck('params.screen')->filter()->all();
    $demoActions = collect($demoGroup['submenu'])->pluck('action')->filter()->all();

    expect($demoScreens)->toContain(ButtonDemo::class);
    expect($demoScreens)->not->toContain(RightPanelDemo::class, SlotProjectionDemo::class); // guest
    expect($demoActions)->toContain('show_error_info');
});

it('opens SidebarSubmenuPanel by stable group_key and renders translated group title', function () {
    $collector = app(UIChangesCollector::class);
    $collector->reset();

    $panel = SidebarSubmenuPanel::make();
    $panel->render(shouldReset: true, buildParams: ['group_key' => 'demo']);
    $payload = $collector->all();

    $titleComponent = collect($payload)->first(
        static fn (mixed $node): bool => is_array($node) && ($node['name'] ?? null) === 'lbl_panel_title'
    );
    $treeComponent = collect($payload)->first(
        static fn (mixed $node): bool => is_array($node) && ($node['name'] ?? null) === 'submenu_tree'
    );

    expect($titleComponent['text'] ?? null)->toBe(t('screens.menu.items.demos'));
    expect($treeComponent['items'] ?? [])->not->toBeEmpty();
});

it('covers typed NavigationConfig DTO parsing, ConfigReader helpers, MenuTextResolver, and ManifestScreenCandidateSource', function () {
    expect(NavigationDiscoveryMode::fromMixed('ONLY'))->toBe(NavigationDiscoveryMode::ONLY)
        ->and(NavigationDiscoveryMode::fromMixed('unknown'))->toBe(NavigationDiscoveryMode::AUTO)
        ->and(NavigationDiscoveryMode::fromMixed(123))->toBe(NavigationDiscoveryMode::AUTO);

    $reader = ConfigReader::fromMixed([
        'opt_bool' => false,
        'opt_int' => '42',
        'bad_int' => 'nope',
        'list' => [' A ', '', 123, 'B'],
    ]);

    expect($reader->hasKey('opt_bool'))->toBeTrue()
        ->and($reader->hasKey('missing'))->toBeFalse()
        ->and($reader->nullableBool('opt_bool'))->toBeFalse()
        ->and($reader->nullableBool('missing'))->toBeNull()
        ->and($reader->nullableInt('opt_int'))->toBe(42)
        ->and($reader->nullableInt('bad_int'))->toBeNull()
        ->and($reader->stringList('list'))->toBe(['A', 'B']);

    $group = MenuGroupConfig::fromArray('Catalog\\Pricing', [
        'label' => 'Pricing',
        'icon' => 'tag',
        'order' => 15,
        'enabled' => true,
        'flatten' => false,
        'collapse_single' => true,
        'items_order' => ['Catalog/Pricing/DiscountManager'],
    ]);
    expect($group->folder)->toBe('Catalog/Pricing')
        ->and($group->collapseSingle)->toBeTrue()
        ->and($group->itemsOrder)->toBe(['Catalog/Pricing/DiscountManager']);

    $screen = MenuScreenConfig::fromArray('\\App\\UI\\Screens\\Home', [
        'order' => 1,
        'icon' => 'home',
        'modal' => true,
        'group' => null,
    ]);
    expect($screen->hasGroupOverride)->toBeTrue()
        ->and($screen->group)->toBeNull()
        ->and($screen->modal)->toBeTrue();

    $navConfig = NavigationConfig::fromArray([
        'groups' => ['Catalog' => ['order' => 10], 0 => 'ignored', ' ' => []],
        'screens' => ['Home' => ['order' => 0], 0 => 'ignored', '' => []],
        'exclude_folders' => ['CustomExcluded'],
        'exclude_screens' => ['SkipMe'],
        'exclude_suffixes' => ['Internal'],
    ]);
    expect($navConfig->groupFor('catalog')?->order)->toBe(10)
        ->and($navConfig->isFolderExcluded('customexcluded'))->toBeTrue()
        ->and($navConfig->isScreenExcluded('SkipMe'))->toBeTrue()
        ->and($navConfig->isScreenExcluded('ReportInternal'))->toBeTrue();

    $textResolver = new MenuTextResolver;
    expect($textResolver->translateKey(''))->toBeNull()
        ->and($textResolver->translateKey('non.existent.translation.key'))->toBeNull()
        ->and($textResolver->resolveLabel('screens.menu.items.demos', '', 'Fallback'))->toBe(t('screens.menu.items.demos'))
        ->and($textResolver->resolveLabel('Literal Group', '', 'Fallback'))->toBe('Literal Group')
        ->and($textResolver->resolveLabel(null, 'non.existent.key', 'Fallback'))->toBe('Fallback');

    $source = new ManifestScreenCandidateSource;
    $discovered = $source->discover(app(UsimConfig::class));
    expect($discovered)->toContain(ButtonDemo::class);
});
