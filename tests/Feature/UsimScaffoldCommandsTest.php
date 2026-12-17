<?php

use Idei\Usim\Components\Container;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Timer;
use Idei\Usim\Console\Commands\Support\DeclarativeScreenGenerator;
use Idei\Usim\Console\Commands\Support\Screen\ImperativeScreenPatcher;
use Idei\Usim\Console\Commands\Support\Screen\ScreenHistoryManager;
use Idei\Usim\Console\Commands\Support\Screen\ScreenLayoutResolver;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Layout\WorkbenchLayout;
use Idei\Usim\Screen;
use Idei\Usim\Support\ContainerLayoutLoader;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Idei\Usim\Testing\ScreenTestHarness;
use Idei\Usim\UI;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\PendingCommand;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

$cleanTempScaffoldDirs = function (): void {
    $dirs = [
        app_path('UI/Screens/Testing/ScaffoldTemp'),
        app_path('UI/Requests/Testing/ScaffoldTemp'),
        lang_path('es/screens/testing/scaffold_temp'),
        lang_path('en/screens/testing/scaffold_temp'),
        lang_path('es/requests/testing/scaffold_temp'),
        lang_path('en/requests/testing/scaffold_temp'),
        base_path('tests/Feature/Testing/ScaffoldTemp'),
    ];

    foreach ($dirs as $dir) {
        if (File::isDirectory($dir)) {
            File::deleteDirectory($dir);
        }
    }

    app(ScreenHistoryManager::class)->clear();
};

beforeEach(function () use ($cleanTempScaffoldDirs) {
    $cleanTempScaffoldDirs();
});

afterEach(function () use ($cleanTempScaffoldDirs) {
    $cleanTempScaffoldDirs();
});

/**
 * @param  array<string, mixed>  $parameters
 */
function artisanCommand(TestCase $test, string $command, array $parameters = []): PendingCommand
{
    $pending = $test->artisan($command, $parameters);
    assert($pending instanceof PendingCommand);

    return $pending;
}

it('scaffolds a basic layout-driven screen by default using usim:screen', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', ['name' => 'Testing/ScaffoldTemp/SimpleScreen'])
        ->expectsOutput('Scaffolding a new screen...')
        ->expectsOutputToContain("Screen 'SimpleScreen' has been scaffolded at")
        ->expectsOutputToContain('Layout YAML created:')
        ->expectsOutput("Don't forget to make php artisan usim:discover to register the new screen.")
        ->assertSuccessful();

    $expectedFile = app_path('UI/Screens/Testing/ScaffoldTemp/SimpleScreen.php');
    $expectedYaml = app_path('UI/Screens/Testing/ScaffoldTemp/simple-screen.layout.yaml');
    expect(File::exists($expectedFile))->toBeTrue();
    expect(File::exists($expectedYaml))->toBeTrue();

    $content = File::get($expectedFile);
    expect($content)
        ->toContain('declare(strict_types=1);')
        ->toContain('namespace App\UI\Screens\Testing\ScaffoldTemp;')
        ->toContain('class SimpleScreen extends Screen')
        ->toContain("public static ?string \$layout = 'default';")
        ->toContain('public function onPrimaryAction(): void')
        ->not->toContain('protected function startingUI()');

    $parsedYaml = Yaml::parseFile($expectedYaml);
    expect($parsedYaml)->toBeArray();
    expect($parsedYaml['name'] ?? null)->toBe('simple_screen_main');
    expect($parsedYaml['appearance'] ?? null)->toBe('card');

    // End-to-end verification that the default scaffolded Screen renders through USIM's layout system
    require_once $expectedFile;
    $screenClass = 'App\\UI\\Screens\\Testing\\ScaffoldTemp\\SimpleScreen';
    expect(ContainerLayoutLoader::hasDefaultLayout($screenClass))->toBeTrue();
    expect($screenClass::getLayoutClass())->not->toBeEmpty();

    $response = $this->getJson(screenApiUrl($screenClass, ['reset' => true]));
    $response->assertOk();
    $payload = $response->json();

    $titleNode = findComponentByName($payload, 'lbl_title');
    expect($titleNode)->toBeArray();
    expect($titleNode['text'] ?? null)->toBe('Simple Screen');
});

it('maintains backwards compatibility with usim:scaf alias', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:scaf', ['name' => 'Testing/ScaffoldTemp/LegacyScreen'])
        ->expectsOutput('Scaffolding a new screen...')
        ->expectsOutputToContain("Screen 'LegacyScreen' has been scaffolded at")
        ->expectsOutputToContain('Layout YAML created:')
        ->assertSuccessful();

    $expectedFile = app_path('UI/Screens/Testing/ScaffoldTemp/LegacyScreen.php');
    $expectedYaml = app_path('UI/Screens/Testing/ScaffoldTemp/legacy-screen.layout.yaml');
    expect(File::exists($expectedFile))->toBeTrue();
    expect(File::exists($expectedYaml))->toBeTrue();

    $content = File::get($expectedFile);
    expect($content)
        ->toContain('namespace App\UI\Screens\Testing\ScaffoldTemp;')
        ->toContain('class LegacyScreen extends Screen')
        ->toContain("public static ?string \$layout = 'default';");
});

it('scaffolds a UIRequest in the predefined requests folder using usim:request', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:request', ['name' => 'Testing/ScaffoldTemp/CreateUserRequest'])
        ->expectsOutput('Scaffolding a new UIRequest...')
        ->expectsOutputToContain("UIRequest 'CreateUserRequest' has been scaffolded at")
        ->expectsOutputToContain('You can type-hint it in your Screen handler: onSave(CreateUserRequest $request)')
        ->assertSuccessful();

    $expectedFile = app_path('UI/Requests/Testing/ScaffoldTemp/CreateUserRequest.php');
    expect(File::exists($expectedFile))->toBeTrue();

    $content = File::get($expectedFile);
    expect($content)
        ->toContain('namespace App\UI\Requests\Testing\ScaffoldTemp;')
        ->toContain('use Idei\Usim\Http\Requests\UIRequest;')
        ->toContain('class CreateUserRequest extends UIRequest')
        ->toContain('public function rules(): array')
        ->toContain('public function authorize(): bool');
});

it('automatically ensures Request suffix when scaffolding a UIRequest', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:request', ['name' => 'Testing/ScaffoldTemp/CreateUser'])
        ->assertSuccessful();

    $expectedFile = app_path('UI/Requests/Testing/ScaffoldTemp/CreateUserRequest.php');
    expect(File::exists($expectedFile))->toBeTrue();

    $content = File::get($expectedFile);
    expect($content)->toContain('class CreateUserRequest extends UIRequest');
});

it('scaffolds both screen and UIRequest when --request flag is passed to usim:screen', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/ProfileEdit',
        '--request' => true,
    ])
        ->expectsOutput('Scaffolding a new screen...')
        ->expectsOutputToContain("Screen 'ProfileEdit' has been scaffolded at")
        ->expectsOutput('Scaffolding a new UIRequest...')
        ->expectsOutputToContain("UIRequest 'ProfileEditRequest' has been scaffolded at")
        ->assertSuccessful();

    $screenFile = app_path('UI/Screens/Testing/ScaffoldTemp/ProfileEdit.php');
    $requestFile = app_path('UI/Requests/Testing/ScaffoldTemp/ProfileEditRequest.php');

    expect(File::exists($screenFile))->toBeTrue();
    expect(File::exists($requestFile))->toBeTrue();

    expect(File::get($screenFile))->toContain('class ProfileEdit extends Screen');
    expect(File::get($requestFile))->toContain('class ProfileEditRequest extends UIRequest');
});

it('prevents accidental overwrite unless --force is provided', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', ['name' => 'Testing/ScaffoldTemp/DuplicateScreen'])
        ->assertSuccessful();

    artisanCommand($this, 'usim:screen', ['name' => 'Testing/ScaffoldTemp/DuplicateScreen'])
        ->expectsOutputToContain('already exists.')
        ->assertFailed();

    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/DuplicateScreen',
        '--force' => true,
    ])
        ->assertSuccessful();
});

it('fails gracefully when a non-existent screen type stub is specified', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/UnknownStubScreen',
        '--type' => 'nonexistent_template',
    ])
        ->expectsOutputToContain('does not exist')
        ->assertFailed();
});

it('scaffolds layout-driven screen with --i18n and generates translation files compatible with t() and i18n: auto', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/I18nScreen',
        '--i18n' => true,
    ])
        ->expectsOutput('Scaffolding a new screen...')
        ->expectsOutputToContain("Screen 'I18nScreen' has been scaffolded at")
        ->expectsOutputToContain('Layout YAML created:')
        ->expectsOutputToContain('Translation created:')
        ->assertSuccessful();

    $screenFile = app_path('UI/Screens/Testing/ScaffoldTemp/I18nScreen.php');
    $yamlFile = app_path('UI/Screens/Testing/ScaffoldTemp/i18n-screen.layout.yaml');
    $langEsFile = lang_path('es/screens/testing/scaffold_temp/i18n_screen.php');
    $langEnFile = lang_path('en/screens/testing/scaffold_temp/i18n_screen.php');

    expect(File::exists($screenFile))->toBeTrue();
    expect(File::exists($yamlFile))->toBeTrue();
    expect(File::exists($langEsFile))->toBeTrue();
    expect(File::exists($langEnFile))->toBeTrue();

    $screenContent = File::get($screenFile);
    expect($screenContent)
        ->toContain("public static ?string \$layout = 'default';")
        ->toContain("t('.messages.action_done')");

    $parsedYaml = Yaml::parseFile($yamlFile);
    expect($parsedYaml['i18n'] ?? null)->toBe('auto');

    $originalLocale = app()->getLocale();

    app()->setLocale('es');
    expect(t('screens.testing.scaffold_temp.i18n_screen.title'))->toBe('I18N Screen');
    expect(t('screens.testing.scaffold_temp.i18n_screen.actions.primary_action'))->toBe('Ejecutar acción');
    expect(t('screens.testing.scaffold_temp.i18n_screen.messages.action_done'))->toBe('Acción ejecutada correctamente.');

    app()->setLocale('en');
    expect(t('screens.testing.scaffold_temp.i18n_screen.actions.primary_action'))->toBe('Run Action');
    expect(t('screens.testing.scaffold_temp.i18n_screen.messages.action_done'))->toBe('Action executed successfully.');

    app()->setLocale($originalLocale);
});

it('scaffolds imperative screen with --imperative --i18n for backwards compatibility', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/ImperativeI18nScreen',
        '--imperative' => true,
        '--i18n' => true,
    ])
        ->expectsOutput('Scaffolding a new screen...')
        ->expectsOutputToContain("Screen 'ImperativeI18nScreen' has been scaffolded at")
        ->expectsOutputToContain('Translation created:')
        ->assertSuccessful();

    $screenFile = app_path('UI/Screens/Testing/ScaffoldTemp/ImperativeI18nScreen.php');
    $yamlFile = app_path('UI/Screens/Testing/ScaffoldTemp/imperative-i18n-screen.layout.yaml');
    $langEsFile = lang_path('es/screens/testing/scaffold_temp/imperative_i18n_screen.php');
    $langEnFile = lang_path('en/screens/testing/scaffold_temp/imperative_i18n_screen.php');

    expect(File::exists($screenFile))->toBeTrue();
    expect(File::exists($yamlFile))->toBeFalse();
    expect(File::exists($langEsFile))->toBeTrue();
    expect(File::exists($langEnFile))->toBeTrue();

    $screenContent = File::get($screenFile);
    expect($screenContent)
        ->toContain("public static ?string \$layout = 'default';")
        ->toContain("t('.labels.intro')")
        ->toContain("t('.inputs.name.placeholder')")
        ->toContain("t('.buttons.click_me')");

    $originalLocale = app()->getLocale();

    app()->setLocale('es');
    expect(t('screens.testing.scaffold_temp.imperative_i18n_screen.buttons.click_me'))->toBe('¡Haz clic aquí!');
    expect(t('screens.testing.scaffold_temp.imperative_i18n_screen.messages.hello', ['name' => 'Carlos']))->toBe('¡Hola Carlos!!');

    app()->setLocale('en');
    expect(t('screens.testing.scaffold_temp.imperative_i18n_screen.buttons.click_me'))->toBe('Click me!');
    expect(t('screens.testing.scaffold_temp.imperative_i18n_screen.messages.hello', ['name' => 'Carlos']))->toBe('Hello Carlos!!');

    app()->setLocale($originalLocale);
});

it('scaffolds UIRequest with --i18n and generates request translation files compatible with t()', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:request', [
        'name' => 'Testing/ScaffoldTemp/I18nUser',
        '--i18n' => true,
    ])
        ->expectsOutput('Scaffolding a new UIRequest...')
        ->expectsOutputToContain("UIRequest 'I18nUserRequest' has been scaffolded at")
        ->expectsOutputToContain('Translation created:')
        ->assertSuccessful();

    $requestFile = app_path('UI/Requests/Testing/ScaffoldTemp/I18nUserRequest.php');
    $langEsFile = lang_path('es/requests/testing/scaffold_temp/i18n_user_request.php');
    $langEnFile = lang_path('en/requests/testing/scaffold_temp/i18n_user_request.php');

    expect(File::exists($requestFile))->toBeTrue();
    expect(File::exists($langEsFile))->toBeTrue();
    expect(File::exists($langEnFile))->toBeTrue();

    $requestContent = File::get($requestFile);
    expect($requestContent)
        ->toContain("t('.validation.name_required')")
        ->toContain("t('.attributes.name')")
        ->toContain("t('.toast.fix_errors')");

    $originalLocale = app()->getLocale();

    app()->setLocale('es');
    expect(t('requests.testing.scaffold_temp.i18n_user_request.validation.name_required', ['attribute' => 'nombre']))
        ->toBe('El campo nombre es obligatorio.');

    app()->setLocale('en');
    expect(t('requests.testing.scaffold_temp.i18n_user_request.validation.name_required', ['attribute' => 'name']))
        ->toBe('The name field is required.');

    app()->setLocale($originalLocale);
});

it('scaffolds screen and request together with --request --i18n flags', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/FullCombo',
        '--request' => true,
        '--i18n' => true,
    ])
        ->assertSuccessful();

    $screenFile = app_path('UI/Screens/Testing/ScaffoldTemp/FullCombo.php');
    $requestFile = app_path('UI/Requests/Testing/ScaffoldTemp/FullComboRequest.php');
    $screenLangEs = lang_path('es/screens/testing/scaffold_temp/full_combo.php');
    $screenLangEn = lang_path('en/screens/testing/scaffold_temp/full_combo.php');
    $requestLangEs = lang_path('es/requests/testing/scaffold_temp/full_combo_request.php');
    $requestLangEn = lang_path('en/requests/testing/scaffold_temp/full_combo_request.php');

    expect(File::exists($screenFile))->toBeTrue();
    expect(File::exists($requestFile))->toBeTrue();
    expect(File::exists($screenLangEs))->toBeTrue();
    expect(File::exists($screenLangEn))->toBeTrue();
    expect(File::exists($requestLangEs))->toBeTrue();
    expect(File::exists($requestLangEn))->toBeTrue();
});

it('scaffolds a declarative Workbench screen with sibling .layout.yaml, slots, i18n: auto, and Pest test', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/OrderExplorer',
        '--layout' => 'workbench',
        '--slots' => 'top_bar,left_panel,right_panel,bottom_panel,status_bar,status_bar_right',
        '--visibility' => 'authenticated',
        '--i18n' => true,
        '--test' => true,
    ])
        ->expectsOutput('Scaffolding a new screen...')
        ->expectsOutputToContain("Screen 'OrderExplorer' has been scaffolded at")
        ->expectsOutputToContain('Layout YAML created:')
        ->expectsOutputToContain('Test created:')
        ->expectsOutputToContain('Route path: /testing/scaffold-temp/order-explorer')
        ->assertSuccessful();

    $screenFile = app_path('UI/Screens/Testing/ScaffoldTemp/OrderExplorer.php');
    $yamlFile = app_path('UI/Screens/Testing/ScaffoldTemp/order-explorer.layout.yaml');
    $langEnFile = lang_path('en/screens/testing/scaffold_temp/order_explorer.php');
    $langEsFile = lang_path('es/screens/testing/scaffold_temp/order_explorer.php');
    $testFile = base_path('tests/Feature/Testing/ScaffoldTemp/OrderExplorerScreenTest.php');

    foreach ([$screenFile, $yamlFile, $langEnFile, $langEsFile, $testFile] as $path) {
        expect(File::exists($path))->toBeTrue("Expected [{$path}] to exist.");
    }

    foreach ([$screenFile, $langEnFile, $langEsFile, $testFile] as $phpFile) {
        $output = [];
        $exitCode = 0;
        exec('php -l '.escapeshellarg($phpFile).' 2>&1', $output, $exitCode);
        expect($exitCode)->toBe(0, implode("\n", $output));
    }

    $screenContent = File::get($screenFile);
    expect($screenContent)
        ->toContain('public static Visibility $visibility = Visibility::AUTHENTICATED;')
        ->toContain("public static ?string \$layout = 'workbench';")
        ->toContain('public function onToggleLeftPanel(): void')
        ->toContain('public function onToggleRightPanel(): void')
        ->toContain('public function onToggleBottomPanel(): void')
        ->toContain('public function onToggleTopBar(): void')
        ->toContain('public function onStatusAction(): void');

    $parsedYaml = Yaml::parseFile($yamlFile);
    expect($parsedYaml)->toBeArray();
    expect($parsedYaml['i18n'] ?? null)->toBe('auto');
    expect(array_keys($parsedYaml['slots'] ?? []))->toBe([
        'top_bar',
        'left_panel',
        'right_panel',
        'bottom_panel',
        'status_bar',
        'status_bar_right',
    ]);

    // Actually load and render the scaffolded Screen over HTTP to prove PHP + YAML + WorkbenchLayout + i18n: auto work end-to-end
    require_once $screenFile;
    $screenClass = 'App\\UI\\Screens\\Testing\\ScaffoldTemp\\OrderExplorer';
    expect($screenClass::getLayoutClass())->toBe(WorkbenchLayout::class);
    expect(ContainerLayoutLoader::hasDefaultLayout($screenClass))->toBeTrue();

    app(RoleAndPermissionSyncService::class)->sync();
    $this->loginAs('root');

    $response = $this->getJson(screenApiUrl($screenClass, ['reset' => true]));
    $response->assertOk();
    $payload = $response->json();

    $titleNode = findComponentByName($payload, 'lbl_title');
    expect($titleNode)->toBeArray();
    expect($titleNode['text'] ?? null)->toBe('Order Explorer');

    $statusNode = findComponentByName($payload, 'lbl_status_text');
    expect($statusNode)->toBeArray();
    expect($statusNode['text'] ?? null)->toBe('Order Explorer ready');

    expect(findComponentByName($payload, '__portal_left_panel'))->toBeArray();
    expect(findComponentByName($payload, '__portal_right_panel'))->toBeArray();
    expect(findComponentByName($payload, '__portal_top_bar'))->toBeArray();
    expect(findComponentByName($payload, '__portal_bottom_panel'))->toBeArray();
});

it('scaffolds workspace, modal, kiosk, and custom layout presets declaratively', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/SalesWorkspace',
        '--type' => 'workspace',
    ])->assertSuccessful();

    expect(File::get(app_path('UI/Screens/Testing/ScaffoldTemp/SalesWorkspace.php')))
        ->toContain("public static ?string \$layout = 'workbench';");
    $workspaceYaml = Yaml::parseFile(app_path('UI/Screens/Testing/ScaffoldTemp/sales-workspace.layout.yaml'));
    expect(array_keys($workspaceYaml['slots'] ?? []))->toBe(['top_bar', 'left_panel', 'right_panel', 'status_bar']);

    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/EditItemModal',
        '--type' => 'modal',
        '--i18n' => true,
    ])->assertSuccessful();

    expect(File::get(app_path('UI/Screens/Testing/ScaffoldTemp/EditItemModal.php')))
        ->toContain('public static ?string $layout = null;')
        ->toContain('public function onSave(): void')
        ->toContain('$this->closeModal();');
    expect(File::exists(app_path('UI/Screens/Testing/ScaffoldTemp/edit-item-modal.layout.yaml')))->toBeTrue();
    expect(File::exists(lang_path('es/screens/testing/scaffold_temp/edit_item_modal.php')))->toBeTrue();

    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/LobbyKiosk',
        '--type' => 'kiosk',
        '--i18n' => true,
    ])->assertSuccessful();

    expect(File::get(app_path('UI/Screens/Testing/ScaffoldTemp/LobbyKiosk.php')))
        ->toContain('public static ?string $layout = null;');
    expect(File::exists(app_path('UI/Screens/Testing/ScaffoldTemp/lobby-kiosk.layout.yaml')))->toBeTrue();
    expect(File::exists(lang_path('es/screens/testing/scaffold_temp/lobby_kiosk.php')))->toBeTrue();

    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/SlotlessWorkbench',
        '--layout' => 'workbench',
        '--slots' => 'none',
    ])->assertSuccessful();

    $slotlessYaml = Yaml::parseFile(app_path('UI/Screens/Testing/ScaffoldTemp/slotless-workbench.layout.yaml'));
    expect($slotlessYaml['slots'] ?? null)->toBeNull();
    expect(File::get(app_path('UI/Screens/Testing/ScaffoldTemp/SlotlessWorkbench.php')))
        ->toContain('public function onPrimaryAction(): void');
});

it('supports --imperative with --layout and --visibility without generating a YAML file', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/ImperativeWorkbench',
        '--layout' => 'workbench',
        '--visibility' => 'authenticated',
        '--imperative' => true,
    ])->assertSuccessful();

    $screenFile = app_path('UI/Screens/Testing/ScaffoldTemp/ImperativeWorkbench.php');
    $yamlFile = app_path('UI/Screens/Testing/ScaffoldTemp/imperative-workbench.layout.yaml');

    expect(File::exists($screenFile))->toBeTrue();
    expect(File::exists($yamlFile))->toBeFalse();
    expect(File::get($screenFile))
        ->toContain('public static Visibility $visibility = Visibility::AUTHENTICATED;')
        ->toContain("public static ?string \$layout = 'workbench';")
        ->toContain('protected function startingUI(): Container');

    // Also verify ImperativeScreenPatcher handles custom layout FQCN imports and legacy stubs lacking $layout
    $patcher = app(ImperativeScreenPatcher::class);
    $customLayout = app(ScreenLayoutResolver::class)
        ->resolve('App\\UI\\Layouts\\CustomLayout', 'basic');
    $legacyStub = "use Idei\\Usim\\Screen;\nclass Demo extends Screen {\n    public static Visibility \$visibility = Visibility::PUBLIC;\n}\n";
    $patchedLegacy = $patcher->patch($legacyStub, 'AUTHENTICATED', $customLayout);
    expect($patchedLegacy)
        ->toContain('use App\UI\Layouts\CustomLayout;')
        ->toContain('public static Visibility $visibility = Visibility::AUTHENTICATED;')
        ->toContain('public static ?string $layout = CustomLayout::class;');
});

it('validates invalid --visibility and --slots values gracefully', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/BadVisibility',
        '--visibility' => 'secret',
    ])
        ->expectsOutputToContain('Invalid visibility')
        ->assertFailed();

    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/BadSlots',
        '--layout' => 'workbench',
        '--slots' => 'left_panel,invalid_zone',
    ])
        ->expectsOutputToContain('Unknown Workbench slot(s): invalid_zone')
        ->assertFailed();
});

it('guides the developer in --interactive mode', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', ['--interactive' => true])
        ->expectsQuestion('Screen name (e.g. Orders/OrderExplorer)', 'Testing/ScaffoldTemp/InteractiveScreen')
        ->expectsChoice('Which page layout should wrap this screen?', 'workbench', ['default', 'workbench', 'main', 'none'])
        ->expectsChoice('Which template preset do you want?', 'workspace', ['basic', 'workspace', 'modal', 'kiosk'])
        ->expectsQuestion('Workbench slots to project (comma-separated: top_bar,left_panel,right_panel,bottom_panel,status_bar,status_bar_right or none)', 'left_panel,right_panel')
        ->expectsChoice('Screen visibility?', 'authenticated', ['public', 'authenticated', 'guest'])
        ->expectsConfirmation('Generate declarative sibling .layout.yaml?', 'yes')
        ->expectsConfirmation('Generate i18n language files (en/es)?', 'yes')
        ->expectsConfirmation('Generate a Pest feature test?', 'no')
        ->expectsConfirmation('Run php artisan usim:discover now?', 'no')
        ->assertSuccessful();

    expect(File::exists(app_path('UI/Screens/Testing/ScaffoldTemp/InteractiveScreen.php')))->toBeTrue();
    expect(File::exists(app_path('UI/Screens/Testing/ScaffoldTemp/interactive-screen.layout.yaml')))->toBeTrue();
    expect(File::exists(lang_path('en/screens/testing/scaffold_temp/interactive_screen.php')))->toBeTrue();
    expect(File::exists(lang_path('es/screens/testing/scaffold_temp/interactive_screen.php')))->toBeTrue();
});

it('supports custom layout FQCN, main layout, slot aliases, all slots, and non-interactive error handling', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', ['--no-interaction' => true])
        ->expectsOutputToContain('A screen name is required.')
        ->assertFailed();

    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/CustomLayoutScreen',
        '--layout' => 'App\\UI\\Layouts\\CustomAdminLayout',
        '--slots' => 'header,explorer,inspector,console,statusbar',
        '--test' => true,
    ])->assertSuccessful();

    $php = File::get(app_path('UI/Screens/Testing/ScaffoldTemp/CustomLayoutScreen.php'));
    expect($php)
        ->toContain('use App\UI\Layouts\CustomAdminLayout;')
        ->toContain('public static ?string $layout = CustomAdminLayout::class;')
        ->toContain("\$this->input_filter->get('value', '')")
        ->toContain("\$this->input_command->get('value', '')");

    $yaml = Yaml::parseFile(app_path('UI/Screens/Testing/ScaffoldTemp/custom-layout-screen.layout.yaml'));
    expect(array_keys($yaml['slots'] ?? []))->toBe([
        'top_bar',
        'left_panel',
        'right_panel',
        'bottom_panel',
        'status_bar',
    ]);

    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/AllSlotsMainScreen',
        '--layout' => 'main',
        '--slots' => 'all',
        '--test' => true,
    ])->assertSuccessful();

    expect(File::get(app_path('UI/Screens/Testing/ScaffoldTemp/AllSlotsMainScreen.php')))
        ->toContain("public static ?string \$layout = 'main';");
    $allSlotsYaml = Yaml::parseFile(app_path('UI/Screens/Testing/ScaffoldTemp/all-slots-main-screen.layout.yaml'));
    expect(array_keys($allSlotsYaml['slots'] ?? []))->toBe([
        'top_bar',
        'left_panel',
        'right_panel',
        'bottom_panel',
        'status_bar',
        'status_bar_right',
    ]);
    expect(File::get(base_path('tests/Feature/Testing/ScaffoldTemp/AllSlotsMainScreenScreenTest.php')))
        ->toContain("Screen::resolveLayoutClass('main')");
});

it('prevents overwriting an existing sibling .layout.yaml without --force and skips existing lang/test files', function () {
    /** @var TestCase $this */
    $yamlPath = app_path('UI/Screens/Testing/ScaffoldTemp/yaml-collision.layout.yaml');
    File::ensureDirectoryExists(dirname($yamlPath));
    File::put($yamlPath, "name: existing\n");

    artisanCommand($this, 'usim:screen', ['name' => 'Testing/ScaffoldTemp/YamlCollision'])
        ->expectsOutputToContain('already exists.')
        ->assertFailed();

    expect(File::exists(app_path('UI/Screens/Testing/ScaffoldTemp/YamlCollision.php')))->toBeFalse();

    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/YamlCollision',
        '--i18n' => true,
        '--test' => true,
        '--force' => true,
    ])->assertSuccessful();

    // Re-running with existing test/lang files warns and skips them when only screen PHP is recreated without --force on test/lang
    File::delete(app_path('UI/Screens/Testing/ScaffoldTemp/YamlCollision.php'));
    File::delete($yamlPath);

    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/YamlCollision',
        '--i18n' => true,
        '--test' => true,
    ])
        ->expectsOutputToContain('already exists. Skipped')
        ->assertSuccessful();
});

it('supports vendor-first published stub overrides in stubs/usim/screen/ and --package-stubs opt-out', function () {
    /** @var TestCase $this */
    $customStubPath = base_path('stubs/usim/screen/screen.php.stub');

    try {
        File::ensureDirectoryExists(dirname($customStubPath));
        File::put($customStubPath, "<?php\n\nnamespace {{ namespace }};\n\n// CUSTOM_VENDOR_FIRST_OVERRIDE\n{{ imports }}\n\nclass {{ class }} extends Screen\n{\n    {{ body }}\n}\n");

        artisanCommand($this, 'usim:screen', [
            'name' => 'Testing/ScaffoldTemp/OverrideScreen',
        ])
            ->expectsOutputToContain('Using custom stub:')
            ->assertSuccessful();

        expect(File::get(app_path('UI/Screens/Testing/ScaffoldTemp/OverrideScreen.php')))
            ->toContain('// CUSTOM_VENDOR_FIRST_OVERRIDE');

        artisanCommand($this, 'usim:screen', [
            'name' => 'Testing/ScaffoldTemp/OverrideScreen',
            '--package-stubs' => true,
            '--force' => true,
        ])->assertSuccessful();

        expect(File::get(app_path('UI/Screens/Testing/ScaffoldTemp/OverrideScreen.php')))
            ->not->toContain('// CUSTOM_VENDOR_FIRST_OVERRIDE')
            ->toContain('declare(strict_types=1);');
    } finally {
        File::deleteDirectory(base_path('stubs'));
    }
});

it('keeps DeclarativeScreenGenerator facade backwards-compatible for direct callers', function () {
    $generator = app(DeclarativeScreenGenerator::class);

    expect($generator->parseSlots(''))->toBe(['slots' => [], 'invalid' => []]);
    expect($generator->parseSlots('none'))->toBe(['slots' => [], 'invalid' => []]);
    expect($generator->parseSlots('all')['slots'])->toBe(DeclarativeScreenGenerator::SUPPORTED_SLOTS);
    expect($generator->resolveLayoutDeclaration('default', 'basic'))->toBe([
        'declaration' => "public static ?string \$layout = 'default';",
        'import' => null,
        'normalized' => 'default',
    ]);

    $php = $generator->buildScreenPhp(
        namespace: 'App\\UI\\Screens\\Demo',
        className: 'FacadeScreen',
        humanName: 'Facade Screen',
        type: 'basic',
        layoutDeclaration: "public static ?string \$layout = 'default';",
        layoutImport: null,
        visibilityEnum: 'PUBLIC',
        slots: ['left_panel'],
        i18n: false,
    );
    expect($php)->toContain('class FacadeScreen extends Screen');

    $yaml = $generator->buildLayoutYaml('FacadeScreen', 'Facade Screen', 'basic', ['left_panel'], false);
    expect($yaml)->toContain('name: facade_screen_main');

    $lang = $generator->buildLangPhp('es', 'Facade Screen', 'basic', ['left_panel']);
    expect($lang)->toContain('Filtros');

    $test = $generator->buildFeatureTestPhp(
        'App\\UI\\Screens\\Demo\\FacadeScreen',
        'FacadeScreen',
        'Facade Screen',
        'none',
        'PUBLIC',
        [],
    );
    expect($test)->toContain('FacadeScreen::getLayoutClass())->toBeNull()');
});

it('undoes multiple usim:screen generations in LIFO order with --dry-run, sibling --request cleanup, and empty-directory pruning', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/AlphaScreen',
        '--i18n' => true,
        '--test' => true,
        '--request' => true,
    ])->assertSuccessful();

    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/BetaScreen',
        '--layout' => 'workbench',
    ])->assertSuccessful();

    $alphaScreen = app_path('UI/Screens/Testing/ScaffoldTemp/AlphaScreen.php');
    $alphaYaml = app_path('UI/Screens/Testing/ScaffoldTemp/alpha-screen.layout.yaml');
    $alphaLangEn = lang_path('en/screens/testing/scaffold_temp/alpha_screen.php');
    $alphaLangEs = lang_path('es/screens/testing/scaffold_temp/alpha_screen.php');
    $alphaTest = base_path('tests/Feature/Testing/ScaffoldTemp/AlphaScreenScreenTest.php');
    $alphaRequest = app_path('UI/Requests/Testing/ScaffoldTemp/AlphaScreenRequest.php');
    $alphaReqLangEn = lang_path('en/requests/testing/scaffold_temp/alpha_screen_request.php');
    $alphaReqLangEs = lang_path('es/requests/testing/scaffold_temp/alpha_screen_request.php');

    $betaScreen = app_path('UI/Screens/Testing/ScaffoldTemp/BetaScreen.php');
    $betaYaml = app_path('UI/Screens/Testing/ScaffoldTemp/beta-screen.layout.yaml');

    foreach ([$alphaScreen, $alphaYaml, $alphaLangEn, $alphaLangEs, $alphaTest, $alphaRequest, $alphaReqLangEn, $alphaReqLangEs, $betaScreen, $betaYaml] as $path) {
        expect(File::exists($path))->toBeTrue("Expected [{$path}] to exist.");
    }

    // 1. --undo --dry-run previews BetaScreen without modifying disk
    artisanCommand($this, 'usim:screen', ['--undo' => true, '--dry-run' => true])
        ->expectsOutputToContain("Dry-run undo for 'Testing/ScaffoldTemp/BetaScreen'")
        ->expectsOutputToContain('[delete]')
        ->assertSuccessful();

    expect(File::exists($betaScreen))->toBeTrue();
    expect(File::exists($betaYaml))->toBeTrue();

    // 2. First --undo reverts BetaScreen only, preserving AlphaScreen
    artisanCommand($this, 'usim:screen', ['--undo' => true])
        ->expectsOutputToContain("Undid usim:screen generation for 'Testing/ScaffoldTemp/BetaScreen'")
        ->assertSuccessful();

    expect(File::exists($betaScreen))->toBeFalse();
    expect(File::exists($betaYaml))->toBeFalse();
    expect(File::exists($alphaScreen))->toBeTrue();

    // 3. Second --undo reverts AlphaScreen + its sibling YAML, i18n, test, and UIRequest files, pruning empty dirs
    artisanCommand($this, 'usim:screen', ['--undo' => true])
        ->expectsOutputToContain("Undid usim:screen generation for 'Testing/ScaffoldTemp/AlphaScreen'")
        ->assertSuccessful();

    foreach ([$alphaScreen, $alphaYaml, $alphaLangEn, $alphaLangEs, $alphaTest, $alphaRequest, $alphaReqLangEn, $alphaReqLangEs] as $path) {
        expect(File::exists($path))->toBeFalse("Expected [{$path}] to be removed.");
    }
    expect(File::isDirectory(app_path('UI/Screens/Testing/ScaffoldTemp')))->toBeFalse();
    expect(File::isDirectory(app_path('UI/Requests/Testing/ScaffoldTemp')))->toBeFalse();

    // 4. Third --undo with empty stack fails cleanly
    artisanCommand($this, 'usim:screen', ['--undo' => true])
        ->expectsOutputToContain('No usim:screen history found to undo.')
        ->assertFailed();
});

it('protects manually edited screen files on --undo unless --force and restores files overwritten via --force', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/ProtectedScreen',
    ])->assertSuccessful();

    $screenPath = app_path('UI/Screens/Testing/ScaffoldTemp/ProtectedScreen.php');
    $yamlPath = app_path('UI/Screens/Testing/ScaffoldTemp/protected-screen.layout.yaml');
    $customContent = File::get($screenPath)."\n// custom developer logic\n";
    File::put($screenPath, $customContent);

    // 1. --undo --dry-run warns about manual edits without touching disk
    artisanCommand($this, 'usim:screen', ['--undo' => true, '--dry-run' => true])
        ->expectsOutputToContain('Modified files detected (would require --force to undo):')
        ->expectsOutputToContain($screenPath)
        ->assertSuccessful();

    // 2. --undo without --force aborts and keeps manual edits
    artisanCommand($this, 'usim:screen', ['--undo' => true])
        ->expectsOutputToContain('Undo aborted')
        ->expectsOutputToContain($screenPath)
        ->assertFailed();

    expect(File::get($screenPath))->toBe($customContent);

    // 3. Overwriting with --force backs up customContent, and --undo restores it!
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/ProtectedScreen',
        '--layout' => 'workbench',
        '--force' => true,
    ])->assertSuccessful();

    expect(File::get($screenPath))->not->toContain('// custom developer logic');

    artisanCommand($this, 'usim:screen', ['--undo' => true])
        ->expectsOutputToContain('Restored:')
        ->assertSuccessful();

    expect(File::get($screenPath))->toBe($customContent);

    // 4. --undo --force discards manual edits and deletes the original generation
    artisanCommand($this, 'usim:screen', ['--undo' => true, '--force' => true])
        ->expectsOutputToContain("Undid usim:screen generation for 'Testing/ScaffoldTemp/ProtectedScreen'")
        ->assertSuccessful();

    expect(File::exists($screenPath))->toBeFalse();
    expect(File::exists($yamlPath))->toBeFalse();
});

it('displays rich options and practical command examples via usim:screen --help', function () {
    $exitCode = Artisan::call('help', ['command_name' => 'usim:screen']);
    $output = Artisan::output();

    expect($exitCode)->toBe(0);
    expect($output)
        ->toContain('--layout')
        ->toContain('--slots')
        ->toContain('--dry-run')
        ->toContain('--undo')
        ->toContain('--show-command')
        ->toContain('Examples:')
        ->toContain('php artisan usim:screen Orders/OrderExplorer')
        ->toContain('php artisan usim:screen --show-command')
        ->toContain('php artisan usim:screen --undo');
});

it('shows the equivalent non-interactive command in interactive mode with --show-command and supports --dry-run', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', ['--interactive' => true, '--show-command' => true, '--dry-run' => true])
        ->expectsQuestion('Screen name (e.g. Orders/OrderExplorer)', 'Testing/ScaffoldTemp/WizardPreview')
        ->expectsChoice('Which page layout should wrap this screen?', 'workbench', ['default', 'workbench', 'main', 'none'])
        ->expectsChoice('Which template preset do you want?', 'workspace', ['basic', 'workspace', 'modal', 'kiosk'])
        ->expectsQuestion('Workbench slots to project (comma-separated: top_bar,left_panel,right_panel,bottom_panel,status_bar,status_bar_right or none)', 'top_bar,left_panel')
        ->expectsChoice('Screen visibility?', 'authenticated', ['public', 'authenticated', 'guest'])
        ->expectsConfirmation('Generate declarative sibling .layout.yaml?', 'yes')
        ->expectsConfirmation('Generate i18n language files (en/es)?', 'yes')
        ->expectsConfirmation('Generate a Pest feature test?', 'yes')
        ->expectsConfirmation('Run php artisan usim:discover now?', 'no')
        ->expectsOutputToContain('Equivalent command:')
        ->expectsOutputToContain('php artisan usim:screen Testing/ScaffoldTemp/WizardPreview --type=workspace --layout=workbench --slots=top_bar,left_panel --visibility=authenticated --i18n --test --no-interaction')
        ->expectsOutputToContain('Dry-run mode enabled. Planned files:')
        ->expectsOutputToContain('[Screen PHP]')
        ->expectsOutputToContain('[Layout YAML]')
        ->assertSuccessful();

    expect(File::exists(app_path('UI/Screens/Testing/ScaffoldTemp/WizardPreview.php')))->toBeFalse();

    // Without --dry-run, --show-command displays the command AND executes scaffolding
    artisanCommand($this, 'usim:screen', ['--show-command' => true])
        ->expectsQuestion('Screen name (e.g. Orders/OrderExplorer)', 'Testing/ScaffoldTemp/WizardGenerated')
        ->expectsChoice('Which page layout should wrap this screen?', 'default', ['default', 'workbench', 'main', 'none'])
        ->expectsChoice('Which template preset do you want?', 'basic', ['basic', 'workspace', 'modal', 'kiosk'])
        ->expectsChoice('Screen visibility?', 'public', ['public', 'authenticated', 'guest'])
        ->expectsConfirmation('Generate declarative sibling .layout.yaml?', 'yes')
        ->expectsConfirmation('Generate i18n language files (en/es)?', 'no')
        ->expectsConfirmation('Generate a Pest feature test?', 'no')
        ->expectsConfirmation('Run php artisan usim:discover now?', 'no')
        ->expectsOutputToContain('Equivalent command:')
        ->expectsOutputToContain('php artisan usim:screen Testing/ScaffoldTemp/WizardGenerated --layout=default --no-interaction')
        ->assertSuccessful();

    expect(File::exists(app_path('UI/Screens/Testing/ScaffoldTemp/WizardGenerated.php')))->toBeTrue();
    expect(File::exists(app_path('UI/Screens/Testing/ScaffoldTemp/wizard-generated.layout.yaml')))->toBeTrue();
});

it('supports --dry-run preview for usim:screen with --request and --i18n without writing files', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/DryRunFull',
        '--i18n' => true,
        '--test' => true,
        '--request' => true,
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('Dry-run mode enabled. Planned files:')
        ->expectsOutputToContain('[Screen PHP]')
        ->expectsOutputToContain('[Layout YAML]')
        ->expectsOutputToContain('[Pest Feature Test]')
        ->expectsOutputToContain('[UIRequest]')
        ->expectsOutputToContain('Route path: /testing/scaffold-temp/dry-run-full')
        ->assertSuccessful();

    expect(File::exists(app_path('UI/Screens/Testing/ScaffoldTemp/DryRunFull.php')))->toBeFalse();
    expect(File::exists(app_path('UI/Requests/Testing/ScaffoldTemp/DryRunFullRequest.php')))->toBeFalse();
});

it('scaffolds usim:screen with --refresh and --i18n and updates rendered labels via onRefresh()', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/RefreshableSummary',
        '--refresh' => true,
        '--i18n' => true,
    ])->assertSuccessful();

    $screenPath = app_path('UI/Screens/Testing/ScaffoldTemp/RefreshableSummary.php');
    $yamlPath = app_path('UI/Screens/Testing/ScaffoldTemp/refreshable-summary.layout.yaml');
    $langEnPath = lang_path('en/screens/testing/scaffold_temp/refreshable_summary.php');
    $langEsPath = lang_path('es/screens/testing/scaffold_temp/refreshable_summary.php');

    expect(File::get($screenPath))
        ->toContain('protected Button $btn_refresh;')
        ->toContain('protected function updateUI(): void')
        ->toContain('public function onRefresh(): void')
        ->toContain('protected function syncViewData(): void');

    $parsedYaml = Yaml::parseFile($yamlPath);
    expect($parsedYaml['grid']['children'] ?? [])->not->toBeEmpty();
    expect(File::get($yamlPath))->toContain('btn_refresh:')->toContain('action: refresh');

    $enLang = require $langEnPath;
    $esLang = require $langEsPath;
    expect($enLang['actions']['refresh'] ?? null)->toBe('Refresh');
    expect($enLang['messages']['refreshed'] ?? null)->toBe('Data refreshed.');
    expect($esLang['actions']['refresh'] ?? null)->toBe('Actualizar');
    expect($esLang['messages']['refreshed'] ?? null)->toBe('Información actualizada.');

    require_once $screenPath;
    /** @var class-string<Screen> $screenFqcn */
    $screenFqcn = 'App\\UI\\Screens\\Testing\\ScaffoldTemp\\RefreshableSummary';

    $harness = ScreenTestHarness::for($screenFqcn)->render();
    $summary = $harness->getComponent('lbl_summary');
    assert($summary instanceof NewLabel);
    expect($summary->get('text'))->toBe('Data refreshed.');

    // Mutate summary manually and verify clicking btn_refresh re-runs syncViewData()
    $summary->text('Stale');
    $harness->click('btn_refresh');
    $refreshed = $harness->getComponent('lbl_summary');
    assert($refreshed instanceof NewLabel);
    expect($refreshed->get('text'))->toBe('Data refreshed.');
});

it('scaffolds usim:screen with --poll=10 and defaults --type=kiosk to auto-refresh timer', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/PolledMetrics',
        '--poll' => '10',
    ])->assertSuccessful();

    $polledScreen = File::get(app_path('UI/Screens/Testing/ScaffoldTemp/PolledMetrics.php'));
    $polledYaml = Yaml::parseFile(app_path('UI/Screens/Testing/ScaffoldTemp/polled-metrics.layout.yaml'));

    expect($polledScreen)
        ->toContain('protected Timer $tmr_auto_refresh;')
        ->toContain('public function onRefresh(): void');
    expect($polledYaml['refresh'] ?? null)->toBe([
        'action' => 'refresh',
        'interval' => 10000,
        'pause_when_hidden' => true,
    ]);

    // Kiosk preset gets 15s polling and onRefresh() by default
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/AutoKiosk',
        '--type' => 'kiosk',
    ])->assertSuccessful();

    $kioskScreenPath = app_path('UI/Screens/Testing/ScaffoldTemp/AutoKiosk.php');
    $kioskYamlPath = app_path('UI/Screens/Testing/ScaffoldTemp/auto-kiosk.layout.yaml');
    expect(File::get($kioskScreenPath))
        ->toContain('protected Timer $tmr_auto_refresh;')
        ->toContain('public function onRefresh(): void');

    $kioskYaml = Yaml::parseFile($kioskYamlPath);
    expect($kioskYaml['refresh'] ?? null)->toBe([
        'action' => 'refresh',
        'interval' => 15000,
        'pause_when_hidden' => true,
    ]);

    require_once $kioskScreenPath;
    /** @var class-string<Screen> $kioskFqcn */
    $kioskFqcn = 'App\\UI\\Screens\\Testing\\ScaffoldTemp\\AutoKiosk';
    $harness = ScreenTestHarness::for($kioskFqcn)->render();
    $timer = $harness->getComponent('tmr_auto_refresh');
    expect($timer)->toBeInstanceOf(Timer::class);
    expect($timer?->get('interval'))->toBe(15000);
});

it('rejects invalid --poll intervals on usim:screen', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/BadPollZero',
        '--poll' => '0',
    ])
        ->expectsOutputToContain("Invalid --poll interval '0'")
        ->assertFailed();

    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/BadPollAlpha',
        '--poll' => 'abc',
    ])
        ->expectsOutputToContain("Invalid --poll interval 'abc'")
        ->assertFailed();
});

it('supports Screen::hasDataChanged() version gating with persisted state_data_fingerprint', function () {
    $screenClass = new class extends Screen
    {
        public static ?string $layout = null;

        public static string $externalVersion = 'v1';

        public static int $renderCount = 0;

        protected NewLabel $lbl_counter;

        protected function buildBaseUI(Container $container, mixed ...$params): void
        {
            $container->add(UI::newLabel('lbl_counter')->name('lbl_counter')->text('init'));
        }

        public function onRefresh(): void
        {
            if (! $this->hasDataChanged(self::$externalVersion)) {
                return;
            }

            self::$renderCount++;
            $this->lbl_counter->text('Version '.self::$externalVersion.' (#'.self::$renderCount.')');
        }
    };

    $fqcn = $screenClass::class;
    $harness = ScreenTestHarness::for($fqcn)->render();

    // First refresh with v1 -> updates UI
    $harness->call('refresh');
    expect($screenClass::$renderCount)->toBe(1);
    expect($harness->getComponent('lbl_counter')?->get('text'))->toBe('Version v1 (#1)');

    // Second refresh with same v1 -> skipped via persisted $state_data_fingerprint
    $harness->call('refresh');
    expect($screenClass::$renderCount)->toBe(1);
    expect($harness->getComponent('lbl_counter')?->get('text'))->toBe('Version v1 (#1)');

    // Third refresh after version changes to v2 -> updates UI
    $screenClass::$externalVersion = 'v2';
    $harness->call('refresh');
    expect($screenClass::$renderCount)->toBe(2);
    expect($harness->getComponent('lbl_counter')?->get('text'))->toBe('Version v2 (#2)');
});

it('scaffolds usim:screen with --on-focus and --topics and reacts automatically to UsimEvent topic_changed', function () {
    /** @var TestCase $this */
    artisanCommand($this, 'usim:screen', [
        'name' => 'Testing/ScaffoldTemp/TopicSubscribedView',
        '--on-focus' => true,
        '--topics' => 'catalog.product,orders',
        '--i18n' => true,
    ])->assertSuccessful();

    $screenPath = app_path('UI/Screens/Testing/ScaffoldTemp/TopicSubscribedView.php');
    $yamlPath = app_path('UI/Screens/Testing/ScaffoldTemp/topic-subscribed-view.layout.yaml');

    expect(File::get($screenPath))
        ->toContain('protected Timer $tmr_auto_refresh;')
        ->toContain('public function onRefresh(): void');

    $parsedYaml = Yaml::parseFile($yamlPath);
    expect($parsedYaml['refresh'] ?? null)->toBe([
        'action' => 'refresh',
        'on_focus' => true,
        'topics' => ['catalog.product', 'orders'],
    ]);

    require_once $screenPath;
    /** @var class-string<Screen> $screenFqcn */
    $screenFqcn = 'App\\UI\\Screens\\Testing\\ScaffoldTemp\\TopicSubscribedView';

    $harness = ScreenTestHarness::for($screenFqcn)->render();
    $timer = $harness->getComponent('tmr_auto_refresh');
    expect($timer)->toBeInstanceOf(Timer::class);
    expect($timer?->get('interval'))->toBe(0);
    expect($timer?->get('on_focus'))->toBeTrue();
    expect($timer?->get('topics'))->toBe(['catalog.product', 'orders']);

    // Mutate label manually, then emit topic_changed for 'catalog.product'
    $summary = $harness->getComponent('lbl_summary');
    assert($summary instanceof NewLabel);
    $summary->text('Outdated summary');

    event(new UsimEvent('topic_changed', ['topic' => 'catalog.product']));

    // Re-read cached screen without reset -> onRefresh() already updated the cached snapshot
    $rehydrated = ScreenTestHarness::for($screenFqcn)->render();
    expect($rehydrated->getComponent('lbl_summary')?->get('text'))->toBe('Data refreshed.');
});
