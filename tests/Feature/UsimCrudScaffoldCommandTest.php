<?php

declare(strict_types=1);

use Idei\Usim\Components\Button;
use Idei\Usim\Components\CardGrid;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\RichText;
use Idei\Usim\Components\Select;
use Idei\Usim\Components\Table;
use Idei\Usim\Components\Textarea;
use Idei\Usim\Components\Timer;
use Idei\Usim\Components\Uploader;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\CrudStubRenderer;
use Idei\Usim\DataTable\ServiceTableModel;
use Idei\Usim\Enums\Style;
use Idei\Usim\Events\UsimTopicChanged;
use Idei\Usim\Screen;
use Idei\Usim\Support\UIStateManager;
use Idei\Usim\Testing\ScreenTestHarness;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use Symfony\Component\Yaml\Yaml;
use Tests\Fixtures\Crud\FixtureBrandService;
use Tests\Fixtures\Crud\FixtureProductDTO;
use Tests\Fixtures\Crud\FixtureProductRepositoryInterface;
use Tests\Fixtures\Crud\FixtureProductService;
use Tests\Fixtures\Crud\FixtureReadOnlyCatalogService;
use Tests\Fixtures\Crud\InMemoryFixtureProductRepository;
use Tests\TestCase;

require_once __DIR__.'/../Fixtures/Crud/FixtureProductCrudStack.php';

$cleanupCrudScaffoldArtifacts = static function (): void {
    $dirs = [
        app_path('UI/Screens/Testing/CrudTemp'),
        app_path('UI/Requests/Testing/CrudTemp'),
        app_path('DTOs/Testing/CrudTemp'),
        app_path('Contracts/Repositories/Testing/CrudTemp'),
        app_path('Repositories/Testing/CrudTemp'),
        app_path('Services/Testing/CrudTemp'),
        lang_path('es/screens/testing/crud_temp'),
        lang_path('en/screens/testing/crud_temp'),
        lang_path('es/requests/testing/crud_temp'),
        lang_path('en/requests/testing/crud_temp'),
        base_path('tests/Feature/Testing/CrudTemp'),
        base_path('stubs/usim'),
        storage_path('app/usim'),
    ];

    foreach ($dirs as $dir) {
        if (File::isDirectory($dir)) {
            File::deleteDirectory($dir);
        }
    }

    $historyFile = storage_path('framework/cache/.usim-crud-history.json');
    if (File::exists($historyFile)) {
        File::delete($historyFile);
    }
};

beforeEach(function () use ($cleanupCrudScaffoldArtifacts): void {
    $cleanupCrudScaffoldArtifacts();
});

afterEach(function () use ($cleanupCrudScaffoldArtifacts): void {
    $cleanupCrudScaffoldArtifacts();
});

/**
 * @param  array<string, mixed>  $parameters
 */
function runCrudArtisan(TestCase $test, string $command, array $parameters = []): PendingCommand
{
    $pending = $test->artisan($command, $parameters);
    assert($pending instanceof PendingCommand);

    return $pending;
}

it('scaffolds a full Master-Detail CRUD screen with 1:N and M:N DTO relations and executes full lifecycle', function (): void {
    /** @var TestCase $this */
    $repo = new InMemoryFixtureProductRepository;
    app()->instance(FixtureProductRepositoryInterface::class, $repo);

    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/ProductExplorer',
        '--service' => FixtureProductService::class,
        '--visibility' => 'public',
    ])
        ->expectsOutputToContain('FixtureProductService')
        ->expectsOutputToContain('FixtureProductDTO')
        ->expectsOutputToContain('Screen created:')
        ->expectsOutputToContain('Layout YAML created:')
        ->expectsOutputToContain('UIRequest created:')
        ->assertSuccessful();

    $screenPath = app_path('UI/Screens/Testing/CrudTemp/ProductExplorer.php');
    $yamlPath = app_path('UI/Screens/Testing/CrudTemp/product-explorer.layout.yaml');
    $requestPath = app_path('UI/Requests/Testing/CrudTemp/SaveProductExplorerRequest.php');
    $testPath = base_path('tests/Feature/Testing/CrudTemp/ProductExplorerScreenTest.php');

    expect(File::exists($screenPath))->toBeTrue();
    expect(File::exists($yamlPath))->toBeTrue();
    expect(File::exists($requestPath))->toBeTrue();
    expect(File::exists($testPath))->toBeTrue();

    $yamlContent = File::get($yamlPath);
    expect($yamlContent)
        ->toContain('left_panel:')
        ->toContain('service: Tests\Fixtures\Crud\FixtureProductService')
        ->toContain('sel_brand_id:')
        ->toContain('lst_tag_ids:')
        ->toContain('selection_mode: multiple');

    $requestContent = File::get($requestPath);
    expect($requestContent)
        ->toContain("\$this->t('.attributes.brand_id')")
        ->toContain("\$this->t('.toast.fix_errors')");

    $screenContent = File::get($screenPath);
    expect($screenContent)
        ->toContain('->errorMessage(null);');

    require_once $requestPath;
    require_once $screenPath;

    /** @var class-string<Screen> $screenFqcn */
    $screenFqcn = 'App\\UI\\Screens\\Testing\\CrudTemp\\ProductExplorer';

    // 1. Initial render -> Empty state visible, detail form hidden, 1:N Select options populated
    $harness = ScreenTestHarness::for($screenFqcn)->render();
    $harness->assertComponentVisible('cnt_empty_state');
    $harness->assertComponentHidden('cnt_detail_form');
    $harness->assertComponentHidden('btn_delete');

    $brandSelect = $harness->getComponent('sel_brand_id');
    assert($brandSelect instanceof Select);
    $brandOptions = $brandSelect->get('options');
    expect($brandOptions)->toBeArray()->toHaveCount(2);

    // 2. Select item #1 in left panel -> Detail form visible & hydrated (including 1:N and M:N)
    $harness->call('item_selected', ['selected' => [1]]);
    $harness->assertComponentHidden('cnt_empty_state');
    $harness->assertComponentVisible('cnt_detail_form');
    $harness->assertComponentVisible('btn_delete');

    $skuInput = $harness->getComponent('input_sku');
    $nameInput = $harness->getComponent('input_name');
    $activeChk = $harness->getComponent('chk_active');
    $brandSelect = $harness->getComponent('sel_brand_id');
    $tagsList = $harness->getComponent('lst_tag_ids');
    assert($skuInput instanceof Input);
    assert($nameInput instanceof Input);
    assert($activeChk instanceof Checkbox);
    assert($brandSelect instanceof Select);
    assert($tagsList instanceof ItemList);

    expect($skuInput->get('value'))->toBe('SKU-100');
    expect($nameInput->get('value'))->toBe('Industrial Sensor');
    expect($activeChk->get('checked'))->toBeTrue();
    expect($brandSelect->get('value'))->toBe('acme');
    expect($tagsList->get('selected_items'))->toBe(['featured', 'fragile']);

    // 3. Direct-edit save -> Updates repository via DTO & refreshes left ItemList
    $harness->call('save_detail', [
        'input_sku' => 'SKU-100-REV2',
        'input_name' => 'Industrial Sensor Pro',
        'input_price' => '199.95',
        'chk_active' => false,
        'txt_notes' => 'Updated notes',
        'sel_brand_id' => 'globex',
        'lst_tag_ids' => ['clearance'],
    ]);

    $updatedDto = $repo->find(1);
    expect($updatedDto)->not->toBeNull();
    expect($updatedDto?->sku)->toBe('SKU-100-REV2');
    expect($updatedDto?->name)->toBe('Industrial Sensor Pro');
    expect($updatedDto?->price)->toBe(199.95);
    expect($updatedDto?->active)->toBeFalse();
    expect($updatedDto?->brandId)->toBe('globex');
    expect($updatedDto?->tagIds)->toBe(['clearance']);

    // 4. Create new item flow (`+ New` button -> save_detail)
    $harness->click('btn_new');
    $harness->assertComponentHidden('btn_delete');
    $skuAfterNew = $harness->getComponent('input_sku');
    $masterListAfterNew = $harness->getComponent('lst_items');
    assert($skuAfterNew instanceof Input);
    assert($masterListAfterNew instanceof ItemList);
    expect($skuAfterNew->get('value'))->toBe('');
    expect($masterListAfterNew->get('selected_items'))->toBe([]);

    $harness->call('save_detail', [
        'input_sku' => 'SKU-300',
        'input_name' => 'Pressure Gauge',
        'input_price' => '45.00',
        'chk_active' => true,
        'txt_notes' => '',
        'sel_brand_id' => 'acme',
        'lst_tag_ids' => ['featured'],
    ]);

    expect($repo->all())->toHaveCount(3);
    $masterListAfterCreate = $harness->getComponent('lst_items');
    assert($masterListAfterCreate instanceof ItemList);
    /** @var list<int|string> $selectedAfterCreate */
    $selectedAfterCreate = $masterListAfterCreate->get('selected_items');
    expect($selectedAfterCreate)->toHaveCount(1);

    // 5. Confirmed deletion -> Removes active item and returns to empty state without stale ghost data
    $createdId = $selectedAfterCreate[0];
    $harness->call('confirm_delete');
    expect($repo->find($createdId))->toBeNull();
    $harness->assertComponentVisible('cnt_empty_state');
    $harness->assertComponentHidden('cnt_detail_form');
});

it('scaffolds a clean read-only Master-Detail explorer without UIRequest or mutation buttons when Service is read-only', function (): void {
    /** @var TestCase $this */
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/CatalogAuditExplorer',
        '--service' => FixtureReadOnlyCatalogService::class,
        '--visibility' => 'public',
    ])->assertSuccessful();

    $screenPath = app_path('UI/Screens/Testing/CrudTemp/CatalogAuditExplorer.php');
    $yamlPath = app_path('UI/Screens/Testing/CrudTemp/catalog-audit-explorer.layout.yaml');
    $requestPath = app_path('UI/Requests/Testing/CrudTemp/SaveCatalogAuditExplorerRequest.php');

    expect(File::exists($screenPath))->toBeTrue();
    expect(File::exists($yamlPath))->toBeTrue();
    expect(File::exists($requestPath))->toBeFalse();

    $screenPhp = File::get($screenPath);
    expect($screenPhp)
        ->not->toContain('onSaveDetail')
        ->not->toContain('$btn_save')
        ->not->toContain('$btn_new');

    $yamlContent = File::get($yamlPath);
    expect($yamlContent)
        ->toContain('readonly: true')
        ->not->toContain('btn_save')
        ->not->toContain('btn_new')
        ->not->toContain('btn_delete');
});

it('scaffolds full DTO + RepositoryInterface + JSON Mock Repository + Service stack with --with-stack=json', function (): void {
    /** @var TestCase $this */
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/SupplierManager',
        '--with-stack' => 'json',
        '--fields' => 'code:string,companyName:string,creditLimit:float,preferred:bool,notes:text?',
        '--visibility' => 'public',
    ])
        ->expectsOutputToContain('DTO created:')
        ->expectsOutputToContain('Repository Contract created:')
        ->expectsOutputToContain('Json Repository created:')
        ->expectsOutputToContain('Service created:')
        ->expectsOutputToContain('Screen created:')
        ->assertSuccessful();

    $dtoPath = app_path('DTOs/Testing/CrudTemp/SupplierDTO.php');
    $repoInterfacePath = app_path('Contracts/Repositories/Testing/CrudTemp/SupplierRepositoryInterface.php');
    $repoJsonPath = app_path('Repositories/Testing/CrudTemp/JsonSupplierRepository.php');
    $servicePath = app_path('Services/Testing/CrudTemp/SupplierService.php');
    $screenPath = app_path('UI/Screens/Testing/CrudTemp/SupplierManager.php');
    $requestPath = app_path('UI/Requests/Testing/CrudTemp/SaveSupplierManagerRequest.php');

    foreach ([$dtoPath, $repoInterfacePath, $repoJsonPath, $servicePath, $screenPath, $requestPath] as $file) {
        expect(File::exists($file))->toBeTrue();
        require_once $file;
    }

    /** @var class-string<Screen> $screenFqcn */
    $screenFqcn = 'App\\UI\\Screens\\Testing\\CrudTemp\\SupplierManager';

    $harness = ScreenTestHarness::for($screenFqcn)->render();
    $masterList = $harness->getComponent('lst_items');
    assert($masterList instanceof ItemList);
    $items = $masterList->get('items');
    expect($items)->toBeArray()->toHaveCount(3);

    $harness->call('item_selected', ['selected' => [1]]);
    $harness->assertComponentVisible('cnt_detail_form');
    $codeInput = $harness->getComponent('input_code');
    assert($codeInput instanceof Input);
    expect($codeInput->get('value'))->toBe('Code 1');
});

it('scaffolds session and memory mock repository stacks cleanly', function (): void {
    /** @var TestCase $this */
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/TicketManager',
        '--with-stack' => 'session',
        '--fields' => 'photo:image,subject:string,priority:int,contactEmail:email,open:bool',
        '--visibility' => 'public',
        '--no-test' => true,
    ])->assertSuccessful();

    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/TagManager',
        '--with-stack' => 'memory',
        '--fields' => 'label:string,active:bool',
        '--visibility' => 'public',
        '--no-test' => true,
    ])->assertSuccessful();

    expect(File::exists(app_path('Repositories/Testing/CrudTemp/SessionTicketRepository.php')))->toBeTrue();
    expect(File::exists(app_path('Repositories/Testing/CrudTemp/MemoryTagRepository.php')))->toBeTrue();

    $ticketYaml = File::get(app_path('UI/Screens/Testing/CrudTemp/ticket-manager.layout.yaml'));
    $ticketScreen = File::get(app_path('UI/Screens/Testing/CrudTemp/TicketManager.php'));
    expect($ticketYaml)
        ->toContain('upl_photo:')
        ->toContain('remove_action: clear_media')
        ->not->toContain('cnt_media_photo:')
        ->not->toContain('img_photo:');
    expect($ticketScreen)
        ->toContain('protected Uploader $upl_photo;')
        ->not->toContain('protected Image $img_photo;')
        ->toContain('resolveUploadedImage');
});

it('supports vendor:publish --tag=usim-crud-stubs with file-by-file cascading overrides and --package-stubs bypass', function (): void {
    /** @var TestCase $this */
    runCrudArtisan($this, 'vendor:publish', [
        '--tag' => 'usim-crud-stubs',
    ])->assertSuccessful();

    $publishedYamlStub = base_path('stubs/usim/crud/screen.layout.yaml.stub');
    $publishedScreenStub = base_path('stubs/usim/crud/screen.php.stub');
    expect(File::exists($publishedYamlStub))->toBeTrue();
    expect(File::exists($publishedScreenStub))->toBeTrue();

    // Delete all published stubs EXCEPT screen.layout.yaml.stub to verify file-by-file cascade without stub drift
    foreach (File::files(base_path('stubs/usim/crud')) as $stubFile) {
        if ($stubFile->getFilename() !== 'screen.layout.yaml.stub') {
            File::delete($stubFile->getPathname());
        }
    }

    // Customize ONLY the published YAML stub (e.g. custom left_panel size: 360px)
    $customYaml = str_replace('size: 300px', 'size: 360px', File::get($publishedYamlStub));
    File::put($publishedYamlStub, $customYaml);

    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/CustomStubExplorer',
        '--service' => FixtureProductService::class,
        '--no-test' => true,
        '--no-i18n' => true,
    ])
        ->expectsOutputToContain('Using custom stub:')
        ->assertSuccessful();

    $generatedYaml = File::get(app_path('UI/Screens/Testing/CrudTemp/custom-stub-explorer.layout.yaml'));
    expect($generatedYaml)->toContain('size: 360px');

    // Verify --package-stubs ignores the published custom stub when requested
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/DefaultStubExplorer',
        '--service' => FixtureProductService::class,
        '--package-stubs' => true,
        '--no-test' => true,
        '--no-i18n' => true,
    ])->assertSuccessful();

    $defaultYaml = File::get(app_path('UI/Screens/Testing/CrudTemp/default-stub-explorer.layout.yaml'));
    expect($defaultYaml)->toContain('size: 300px');
});

it('supports --dry-run without writing files and fails fast when Service lacks required contracts', function (): void {
    /** @var TestCase $this */
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/DryRunScreen',
        '--service' => FixtureProductService::class,
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('Dry-run mode enabled')
        ->assertSuccessful();

    expect(File::exists(app_path('UI/Screens/Testing/CrudTemp/DryRunScreen.php')))->toBeFalse();

    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/InvalidServiceScreen',
        '--service' => stdClass::class,
    ])
        ->expectsOutputToContain('must implement')
        ->assertFailed();
});

it('scaffolds and runs a Master-Detail CRUD screen with richtext, NewLabel badge, date, url, and BackedEnum select', function (): void {
    /** @var TestCase $this */
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/EditorialManager',
        '--with-stack' => 'memory',
        '--fields' => 'title:string,content:richtext,statusBadge:badge,publishedAt:date?,website:url?,tone:enum(Idei\\Usim\\Enums\\Style)',
        '--visibility' => 'public',
        '--no-test' => true,
    ])->assertSuccessful();

    $dtoPath = app_path('DTOs/Testing/CrudTemp/EditorialDTO.php');
    $repoInterfacePath = app_path('Contracts/Repositories/Testing/CrudTemp/EditorialRepositoryInterface.php');
    $repoPath = app_path('Repositories/Testing/CrudTemp/MemoryEditorialRepository.php');
    $servicePath = app_path('Services/Testing/CrudTemp/EditorialService.php');
    $screenPath = app_path('UI/Screens/Testing/CrudTemp/EditorialManager.php');
    $yamlPath = app_path('UI/Screens/Testing/CrudTemp/editorial-manager.layout.yaml');
    $requestPath = app_path('UI/Requests/Testing/CrudTemp/SaveEditorialManagerRequest.php');
    $langEnPath = lang_path('en/screens/testing/crud_temp/editorial_manager.php');

    foreach ([$dtoPath, $repoInterfacePath, $repoPath, $servicePath, $requestPath, $screenPath] as $file) {
        expect(File::exists($file))->toBeTrue();
        require_once $file;
    }

    $yaml = File::get($yamlPath);
    expect($yaml)
        ->toContain('rte_content:')
        ->toContain('toolbar: standard')
        ->toContain('lbl_status_badge: { span: 1, variant: badge, style: info, align: center }')
        ->toContain('input_published_at: { span: 1, type: date, required: false, width: full }')
        ->toContain('input_website: { span: 1, type: url, required: false, width: full }')
        ->toContain('sel_tone: { span: 1, searchable: true, required: true, width: full }');

    $requestContent = File::get($requestPath);
    expect($requestContent)
        ->toContain('use Illuminate\\Validation\\Rule;')
        ->toContain('use Idei\\Usim\\Enums\\Style;')
        ->toContain("'content' => 'rte_content'")
        ->toContain("'tone' => ['required', Rule::enum(Style::class)]")
        ->not->toContain('lbl_status_badge');

    expect(File::get($langEnPath))->toContain("'status_badge' => 'Status Badge'");

    /** @var class-string<Screen> $screenFqcn */
    $screenFqcn = 'App\\UI\\Screens\\Testing\\CrudTemp\\EditorialManager';
    $harness = ScreenTestHarness::for($screenFqcn)->render();

    $toneSelect = $harness->getComponent('sel_tone');
    assert($toneSelect instanceof Select);
    expect($toneSelect->get('options'))->toBeArray()->toHaveCount(count(Style::cases()));

    // Select item #1 and verify RichText, NewLabel, date, url, and enum select hydration
    $harness->call('item_selected', ['selected' => [1]]);
    $rte = $harness->getComponent('rte_content');
    $badge = $harness->getComponent('lbl_status_badge');
    $dateInput = $harness->getComponent('input_published_at');
    $urlInput = $harness->getComponent('input_website');
    assert($rte instanceof RichText);
    assert($badge instanceof NewLabel);
    assert($dateInput instanceof Input);
    assert($urlInput instanceof Input);

    expect($rte->get('value'))->toBe('<p>Content 1</p>');
    expect($badge->get('text'))->toBe('Status Badge 1');
    expect($dateInput->get('value'))->toBe('2026-01-10');
    expect($urlInput->get('value'))->toBe('https://example.com/item-1');

    // Save edit without submitting display-only NewLabel -> preserves Status Badge 1 and updates mutable fields
    $harness->call('save_detail', [
        'input_title' => 'Updated Article',
        'rte_content' => '<p>Updated <strong>HTML</strong></p>',
        'input_published_at' => '2026-06-15',
        'input_website' => 'https://usim.dev/docs',
        'sel_tone' => Style::SUCCESS->value,
    ]);

    $rteAfter = $harness->getComponent('rte_content');
    $badgeAfter = $harness->getComponent('lbl_status_badge');
    $toneAfter = $harness->getComponent('sel_tone');
    assert($rteAfter instanceof RichText);
    assert($badgeAfter instanceof NewLabel);
    assert($toneAfter instanceof Select);

    expect($rteAfter->get('value'))->toBe('<p>Updated <strong>HTML</strong></p>');
    expect($badgeAfter->get('text'))->toBe('Status Badge 1');
    expect($toneAfter->get('value'))->toBe(Style::SUCCESS->value);
});

it('manages single-Uploader image hydration, deferred state_cleared_media removal, cancel rollback, and upload replacement', function (): void {
    /** @var TestCase $this */
    Storage::fake('local');

    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/BannerManager',
        '--with-stack' => 'session',
        '--fields' => 'banner:image_16_9?,freePhoto:image?,title:string',
        '--visibility' => 'public',
        '--no-test' => true,
    ])->assertSuccessful();

    foreach ([
        app_path('DTOs/Testing/CrudTemp/BannerDTO.php'),
        app_path('Contracts/Repositories/Testing/CrudTemp/BannerRepositoryInterface.php'),
        app_path('Repositories/Testing/CrudTemp/SessionBannerRepository.php'),
        app_path('Services/Testing/CrudTemp/BannerService.php'),
        app_path('UI/Requests/Testing/CrudTemp/SaveBannerManagerRequest.php'),
        app_path('UI/Screens/Testing/CrudTemp/BannerManager.php'),
    ] as $file) {
        expect(File::exists($file))->toBeTrue();
        require_once $file;
    }

    $dtoContent = File::get(app_path('DTOs/Testing/CrudTemp/BannerDTO.php'));
    expect($dtoContent)
        ->toContain("#[CrudField(type: 'image', aspect: '16:9')]")
        ->toContain("#[CrudField(type: 'image')]");

    // Seed an existing stored image file on disk and attach it to item #1 via the service
    Storage::disk('local')->put('uploads/images/initial-banner.webp', 'binary-banner');
    /** @var object $service */
    $service = app('App\\Services\\Testing\\CrudTemp\\BannerService');
    /** @var class-string $dtoClass */
    $dtoClass = 'App\\DTOs\\Testing\\CrudTemp\\BannerDTO';
    $service->updateDetail(1, new $dtoClass(
        id: 1,
        banner: 'initial-banner.webp',
        freePhoto: null,
        title: 'Hero Slide',
    ));

    /** @var class-string<Screen> $screenFqcn */
    $screenFqcn = 'App\\UI\\Screens\\Testing\\CrudTemp\\BannerManager';
    $harness = ScreenTestHarness::for($screenFqcn)->render();

    // 1. Select item #1 -> single Uploader hydrates existing_file URL with 16:9 aspect
    $harness->call('item_selected', ['selected' => [1]]);
    $uplBanner = $harness->getComponent('upl_banner');
    $uplFree = $harness->getComponent('upl_free_photo');
    assert($uplBanner instanceof Uploader);
    assert($uplFree instanceof Uploader);

    $bannerJson = $uplBanner->toJson();
    $bannerPayload = reset($bannerJson);
    expect($bannerPayload)->toBeArray()
        ->and($bannerPayload['aspect_ratio'])->toBe('16:9')
        ->and($bannerPayload['existing_file'])->toContain('/files/uploads/images/initial-banner.webp');
    expect($uplFree->get('aspect_ratio'))->toBeNull();

    // 2. Click `×` (clear_media) -> clears preview via server diff, keeps physical file untouched until save
    $harness->call('clear_media', ['component' => 'upl_banner']);
    $uplBannerAfterClear = $harness->getComponent('upl_banner');
    assert($uplBannerAfterClear instanceof Uploader);
    expect($uplBannerAfterClear->get('existing_file'))->toBeNull();
    expect(Storage::disk('local')->exists('uploads/images/initial-banner.webp'))->toBeTrue();

    // 3. Cancel detail -> rolls back state_cleared_media and restores existing_file preview
    $harness->click('btn_cancel');
    $uplBannerAfterCancel = $harness->getComponent('upl_banner');
    assert($uplBannerAfterCancel instanceof Uploader);
    expect($uplBannerAfterCancel->get('existing_file'))->toBe('initial-banner.webp');
    expect(Storage::disk('local')->exists('uploads/images/initial-banner.webp'))->toBeTrue();

    // 4. Clear again + Save -> deletes physical file and persists banner = null in DTO
    $harness->call('clear_media', ['component' => 'upl_banner']);
    $harness->call('save_detail', [
        'input_title' => 'Hero Slide Without Banner',
        'upl_banner_temp_ids' => '[]',
        'upl_free_photo_temp_ids' => '[]',
    ]);

    expect(Storage::disk('local')->exists('uploads/images/initial-banner.webp'))->toBeFalse();
    $updatedDto = $service->findDetail(1);
    expect($updatedDto)->not->toBeNull()
        ->and($updatedDto->banner)->toBeNull()
        ->and($updatedDto->title)->toBe('Hero Slide Without Banner');

    // 5. Upload a new temporary image to unconstrained freePhoto and save -> persists and hydrates existing_file
    $tempId = createTemporaryUploadRecord(
        componentId: (string) $uplFree->getId(),
        originalFilename: 'original-free.png',
        storedFilename: 'stored-free.png',
        type: 'image',
        mimeType: 'image/png',
    );

    $harness->call('save_detail', [
        'input_title' => 'Hero Slide With Free Photo',
        'upl_banner_temp_ids' => '[]',
        'upl_free_photo_temp_ids' => (string) json_encode([$tempId]),
    ]);

    expect(Storage::disk('local')->exists('uploads/images/stored-free.png'))->toBeTrue();
    $uplFreeAfterSave = $harness->getComponent('upl_free_photo');
    assert($uplFreeAfterSave instanceof Uploader);
    $freeSerialized = $uplFreeAfterSave->toJson();
    $freePayload = reset($freeSerialized);
    expect($freePayload)->toBeArray()
        ->and($freePayload['existing_file'])->toContain('/files/uploads/images/stored-free.png');
});

it('scaffolds a CardGrid drill-down CRUD screen with --list=grid leaving left_panel free and executes full lifecycle', function (): void {
    /** @var TestCase $this */
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/DocumentGallery',
        '--with-stack' => 'memory',
        '--list' => 'grid',
        '--fields' => 'cover:image_16_9?,title:string,summary:text?,active:bool',
        '--visibility' => 'public',
    ])
        ->expectsOutputToContain('Screen created:')
        ->expectsOutputToContain('Layout YAML created:')
        ->assertSuccessful();

    $dtoPath = app_path('DTOs/Testing/CrudTemp/DocumentGalleryDTO.php');
    $repoInterfacePath = app_path('Contracts/Repositories/Testing/CrudTemp/DocumentGalleryRepositoryInterface.php');
    $repoPath = app_path('Repositories/Testing/CrudTemp/MemoryDocumentGalleryRepository.php');
    $servicePath = app_path('Services/Testing/CrudTemp/DocumentGalleryService.php');
    $requestPath = app_path('UI/Requests/Testing/CrudTemp/SaveDocumentGalleryRequest.php');
    $screenPath = app_path('UI/Screens/Testing/CrudTemp/DocumentGallery.php');
    $yamlPath = app_path('UI/Screens/Testing/CrudTemp/document-gallery.layout.yaml');
    $testPath = base_path('tests/Feature/Testing/CrudTemp/DocumentGalleryScreenTest.php');

    expect(File::exists($yamlPath))->toBeTrue();
    expect(File::exists($testPath))->toBeTrue();

    $yamlContent = File::get($yamlPath);
    expect($yamlContent)
        ->toContain('grd_items:')
        ->toContain('pagination_mode: load_more')
        ->toContain('gap: 16px')
        ->toContain('on_card_click: item_selected')
        ->toContain('image_aspect_ratio: "16/9"')
        ->toContain('icon: chevron-left')
        ->toContain('btn_back:')
        ->not->toContain('left_panel:');

    $serviceContent = File::get($servicePath);
    expect($serviceContent)
        ->toContain('implements CardListable')
        ->toContain('public function query(CardQuery $query): CardPageResult')
        ->toContain('image: $dto->cover');

    require_once $dtoPath;
    require_once $repoInterfacePath;
    require_once $repoPath;
    require_once $servicePath;
    require_once $requestPath;
    require_once $screenPath;

    /** @var class-string<Screen> $screenFqcn */
    $screenFqcn = 'App\\UI\\Screens\\Testing\\CrudTemp\\DocumentGallery';

    // 1. Initial render -> CardGrid visible in main, detail form and btn_back hidden, btn_new visible
    $harness = ScreenTestHarness::for($screenFqcn)->render();
    $harness->assertComponentVisible('grd_items');
    $harness->assertComponentHidden('cnt_detail_form');
    $harness->assertComponentHidden('btn_back');
    $harness->assertComponentVisible('btn_new');
    $harness->assertComponentHidden('btn_delete');

    $grid = $harness->getComponent('grd_items');
    assert($grid instanceof CardGrid);
    $initialCards = $grid->getCards();
    expect($initialCards)->not->toBeEmpty();

    // 2. Click a card -> drill down into detail form (grd_items hidden, detail + btn_back + btn_delete visible, btn_new hidden)
    $firstId = $initialCards[0]->getItemKey();
    $harness->call('item_selected', ['id' => $firstId]);

    $harness->assertComponentHidden('grd_items');
    $harness->assertComponentVisible('cnt_detail_form');
    $harness->assertComponentVisible('btn_back');
    $harness->assertComponentHidden('btn_new');
    $harness->assertComponentVisible('btn_delete');

    // 3. Click btn_back -> returns to CardGrid listing
    $harness->click('btn_back');

    $harness->assertComponentVisible('grd_items');
    $harness->assertComponentHidden('cnt_detail_form');
    $harness->assertComponentHidden('btn_back');
    $harness->assertComponentVisible('btn_new');

    // 4. Create new record via btn_new + save_detail
    $harness->click('btn_new');
    $harness->assertComponentHidden('grd_items');
    $harness->assertComponentVisible('cnt_detail_form');
    $harness->assertComponentVisible('btn_back');

    $harness->call('save_detail', [
        'input_title' => 'Quarterly Architecture Spec',
        'txt_summary' => 'Nested master-detail design notes',
        'chk_active' => true,
        'upl_cover_temp_ids' => '[]',
    ]);

    $harness->assertComponentVisible('cnt_detail_form');
    $harness->assertComponentVisible('btn_delete');

    // 5. Delete newly created record -> returns to CardGrid with updated collection
    $harness->click('btn_delete');
    $harness->call('confirm_delete');

    $harness->assertComponentVisible('grd_items');
    $harness->assertComponentHidden('cnt_detail_form');
    $harness->assertComponentHidden('btn_back');
});

it('rejects an invalid --list option in usim:crud', function (): void {
    /** @var TestCase $this */
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/InvalidListMode',
        '--with-stack' => 'memory',
        '--list' => 'carousel',
        '--fields' => 'name:string',
    ])
        ->expectsOutputToContain("Invalid --list mode 'carousel'")
        ->assertFailed();
});

it('undoes multiple usim:crud generations in LIFO order with --dry-run preview and empty-directory cleanup', function (): void {
    /** @var TestCase $this */
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/AlphaManager',
        '--with-stack' => 'memory',
        '--fields' => 'name:string,active:bool',
        '--visibility' => 'public',
    ])->assertSuccessful();

    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/BetaManager',
        '--with-stack' => 'memory',
        '--list' => 'grid',
        '--fields' => 'title:string,active:bool',
        '--visibility' => 'public',
    ])->assertSuccessful();

    $alphaScreen = app_path('UI/Screens/Testing/CrudTemp/AlphaManager.php');
    $betaScreen = app_path('UI/Screens/Testing/CrudTemp/BetaManager.php');
    $betaYaml = app_path('UI/Screens/Testing/CrudTemp/beta-manager.layout.yaml');

    expect(File::exists($alphaScreen))->toBeTrue();
    expect(File::exists($betaScreen))->toBeTrue();

    // 1. --undo --dry-run previews BetaManager without touching disk
    runCrudArtisan($this, 'usim:crud', ['--undo' => true, '--dry-run' => true])
        ->expectsOutputToContain("Dry-run undo for 'Testing/CrudTemp/BetaManager'")
        ->expectsOutputToContain('[delete]')
        ->assertSuccessful();

    expect(File::exists($betaScreen))->toBeTrue();
    expect(File::exists($betaYaml))->toBeTrue();

    // 2. First --undo removes BetaManager only, leaving AlphaManager intact
    runCrudArtisan($this, 'usim:crud', ['--undo' => true])
        ->expectsOutputToContain("Undid usim:crud generation for 'Testing/CrudTemp/BetaManager'")
        ->assertSuccessful();

    expect(File::exists($betaScreen))->toBeFalse();
    expect(File::exists($betaYaml))->toBeFalse();
    expect(File::exists($alphaScreen))->toBeTrue();

    // 3. Second --undo removes AlphaManager and prunes empty Testing/CrudTemp directories
    runCrudArtisan($this, 'usim:crud', ['--undo' => true])
        ->expectsOutputToContain("Undid usim:crud generation for 'Testing/CrudTemp/AlphaManager'")
        ->assertSuccessful();

    expect(File::exists($alphaScreen))->toBeFalse();
    expect(File::isDirectory(app_path('UI/Screens/Testing/CrudTemp')))->toBeFalse();

    // 4. Third --undo with empty stack fails cleanly
    runCrudArtisan($this, 'usim:crud', ['--undo' => true])
        ->expectsOutputToContain('No usim:crud history found to undo.')
        ->assertFailed();
});

it('protects manually edited files on --undo unless --force and restores files overwritten via --force', function (): void {
    /** @var TestCase $this */
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/ProtectedManager',
        '--with-stack' => 'memory',
        '--fields' => 'name:string',
        '--visibility' => 'public',
    ])->assertSuccessful();

    $screenPath = app_path('UI/Screens/Testing/CrudTemp/ProtectedManager.php');
    $customContent = File::get($screenPath)."\n// custom developer note\n";
    File::put($screenPath, $customContent);

    // 1. --undo without --force refuses to delete manually edited file
    runCrudArtisan($this, 'usim:crud', ['--undo' => true])
        ->expectsOutputToContain('Undo aborted')
        ->expectsOutputToContain($screenPath)
        ->assertFailed();

    expect(File::get($screenPath))->toBe($customContent);

    // 2. Overwriting with --force backs up customContent, and --undo restores it!
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/ProtectedManager',
        '--with-stack' => 'memory',
        '--list' => 'grid',
        '--fields' => 'name:string',
        '--visibility' => 'public',
        '--force' => true,
    ])->assertSuccessful();

    expect(File::get($screenPath))->not->toContain('// custom developer note');

    runCrudArtisan($this, 'usim:crud', ['--undo' => true])
        ->expectsOutputToContain('Restored:')
        ->assertSuccessful();

    expect(File::exists($screenPath))->toBeTrue();
    expect(File::get($screenPath))->toBe($customContent);

    // 3. Now --undo --force discards manual edit and deletes the initial generation cleanly
    runCrudArtisan($this, 'usim:crud', ['--undo' => true, '--force' => true])
        ->expectsOutputToContain("Undid usim:crud generation for 'Testing/CrudTemp/ProtectedManager'")
        ->assertSuccessful();

    expect(File::exists($screenPath))->toBeFalse();
});

it('scaffolds a Table drill-down CRUD screen with --list=table using vendor-first ServiceTableModel and executes full lifecycle', function (): void {
    /** @var TestCase $this */
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/InvoiceLedger',
        '--with-stack' => 'memory',
        '--list' => 'table',
        '--fields' => 'code:string,customer:string,amount:float,notes:text?,active:bool',
        '--visibility' => 'public',
    ])
        ->expectsOutputToContain('Screen created:')
        ->expectsOutputToContain('Layout YAML created:')
        ->assertSuccessful();

    $dtoPath = app_path('DTOs/Testing/CrudTemp/InvoiceLedgerDTO.php');
    $repoInterfacePath = app_path('Contracts/Repositories/Testing/CrudTemp/InvoiceLedgerRepositoryInterface.php');
    $repoPath = app_path('Repositories/Testing/CrudTemp/MemoryInvoiceLedgerRepository.php');
    $servicePath = app_path('Services/Testing/CrudTemp/InvoiceLedgerService.php');
    $requestPath = app_path('UI/Requests/Testing/CrudTemp/SaveInvoiceLedgerRequest.php');
    $screenPath = app_path('UI/Screens/Testing/CrudTemp/InvoiceLedger.php');
    $yamlPath = app_path('UI/Screens/Testing/CrudTemp/invoice-ledger.layout.yaml');

    $yamlContent = File::get($yamlPath);
    expect($yamlContent)
        ->toContain('tbl_items:')
        ->toContain('on_row_click: item_selected')
        ->toContain('pagination: 10')
        ->toContain('icon: chevron-left')
        ->not->toContain('left_panel:');

    $serviceContent = File::get($servicePath);
    expect($serviceContent)
        ->toContain('TableListable')
        ->toContain('public function tableColumns(): array')
        ->toContain('public function queryTable(TableQuery $query): TablePageResult')
        ->toContain("'code' =>")
        ->not->toContain("'notes' =>");

    require_once $dtoPath;
    require_once $repoInterfacePath;
    require_once $repoPath;
    require_once $servicePath;
    require_once $requestPath;
    require_once $screenPath;

    /** @var class-string<Screen> $screenFqcn */
    $screenFqcn = 'App\\UI\\Screens\\Testing\\CrudTemp\\InvoiceLedger';

    // 1. Initial render -> Table + toolbar visible, detail form and btn_back hidden, btn_new visible
    $harness = ScreenTestHarness::for($screenFqcn)->render();
    $harness->assertComponentVisible('tbl_items');
    $harness->assertComponentVisible('cnt_table_toolbar');
    $harness->assertComponentHidden('cnt_detail_form');
    $harness->assertComponentHidden('btn_back');
    $harness->assertComponentVisible('btn_new');
    $harness->assertComponentHidden('btn_delete');

    $table = $harness->getComponent('tbl_items');
    assert($table instanceof Table);
    $model = $table->getModel();
    expect($model)->toBeInstanceOf(ServiceTableModel::class);
    $rows = $model->getPageData();
    expect($rows)->not->toBeEmpty();

    // 2. Sort & Search actions work via InteractsWithMasterDetail
    $harness->call('tbl_items_column_clicked', ['sort_by' => 'code']);
    $harness->call('table_search', ['value' => 'Code 2']);
    $tableAfterSearch = $harness->getComponent('tbl_items');
    assert($tableAfterSearch instanceof Table);
    expect($tableAfterSearch->getModel()?->getTotalItems())->toBe(1);
    $harness->call('table_search', ['value' => '']);
    $tableAfterClear = $harness->getComponent('tbl_items');
    assert($tableAfterClear instanceof Table);
    expect($tableAfterClear->getModel()?->getTotalItems())->toBeGreaterThanOrEqual(3);

    // 3. Click a table row -> drills down into detail form
    $firstId = $rows[0]['_model_id'];
    $harness->call('item_selected', ['model_id' => $firstId]);

    $harness->assertComponentHidden('tbl_items');
    $harness->assertComponentHidden('cnt_table_toolbar');
    $harness->assertComponentVisible('cnt_detail_form');
    $harness->assertComponentVisible('btn_back');
    $harness->assertComponentHidden('btn_new');
    $harness->assertComponentVisible('btn_delete');

    // 4. Click btn_back -> returns to Table listing
    $harness->click('btn_back');

    $harness->assertComponentVisible('tbl_items');
    $harness->assertComponentVisible('cnt_table_toolbar');
    $harness->assertComponentHidden('cnt_detail_form');
    $harness->assertComponentHidden('btn_back');
    $harness->assertComponentVisible('btn_new');

    // 5. Create + Save + Delete lifecycle
    $harness->click('btn_new');
    $harness->assertComponentHidden('tbl_items');
    $harness->assertComponentVisible('cnt_detail_form');

    $harness->call('save_detail', [
        'input_code' => 'INV-999',
        'input_customer' => 'Acme Corp',
        'input_amount' => 450.5,
        'txt_notes' => 'Net 30',
        'chk_active' => true,
    ]);

    $harness->assertComponentVisible('cnt_detail_form');
    $harness->assertComponentVisible('btn_delete');

    $harness->click('btn_delete');
    $harness->call('confirm_delete');

    $harness->assertComponentVisible('tbl_items');
    $harness->assertComponentHidden('cnt_detail_form');
    $harness->assertComponentHidden('btn_back');
});

it('supports Listable-only services as automatic fallback in Table::service() and --list=table', function (): void {
    /** @var TestCase $this */
    $repo = new InMemoryFixtureProductRepository;
    app()->instance(FixtureProductRepositoryInterface::class, $repo);

    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/LegacyTableProducts',
        '--service' => FixtureProductService::class,
        '--list' => 'table',
        '--visibility' => 'public',
    ])->assertSuccessful();

    require_once app_path('UI/Requests/Testing/CrudTemp/SaveLegacyTableProductsRequest.php');
    require_once app_path('UI/Screens/Testing/CrudTemp/LegacyTableProducts.php');

    /** @var class-string<Screen> $screenFqcn */
    $screenFqcn = 'App\\UI\\Screens\\Testing\\CrudTemp\\LegacyTableProducts';
    $harness = ScreenTestHarness::for($screenFqcn)->render();

    $harness->assertComponentVisible('tbl_items');
    $table = $harness->getComponent('tbl_items');
    assert($table instanceof Table);
    $rows = $table->getModel()?->getPageData() ?? [];
    expect($rows)->toHaveCount(2);
    expect($rows[0])->toHaveKeys(['_model_id', 'label', 'subtitle', 'badge']);
});

it('controls visible listing fields in exact order via --list-fields across table, grid, and panel modes while keeping all fields in detail form', function (): void {
    /** @var TestCase $this */
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/ScopedInvoice',
        '--with-stack' => 'memory',
        '--list' => 'table',
        '--fields' => 'code:string,taxId:string?,customer:string,amount:float,internalNotes:text?,active:bool',
        '--list-fields' => 'customer,code,active',
        '--visibility' => 'public',
    ])->assertSuccessful();

    $serviceContent = File::get(app_path('Services/Testing/CrudTemp/ScopedInvoiceService.php'));
    $yamlContent = File::get(app_path('UI/Screens/Testing/CrudTemp/scoped-invoice.layout.yaml'));

    // Detail form still contains ALL fields (including taxId and internalNotes)
    expect($yamlContent)
        ->toContain('input_tax_id:')
        ->toContain('txt_internal_notes:')
        ->toContain('input_amount:');

    // Service tableColumns() contains ONLY customer, code, active in exact requested order
    expect($serviceContent)
        ->toContain("'customer' =>")
        ->toContain("'code' =>")
        ->toContain("'active' =>")
        ->not->toContain("'tax_id' =>")
        ->not->toContain("'amount' =>")
        ->not->toContain("'internal_notes' =>");

    expect(strpos($serviceContent, "'customer' =>"))
        ->toBeLessThan(strpos($serviceContent, "'code' =>"));

    // toListItem / toCardItem also ignore excluded fields (taxId is never picked as subtitle)
    expect($serviceContent)->not->toContain('$dto->taxId');
});

it('respects #[CrudField(inList: false|true)] metadata in CrudStubRenderer::buildServiceReplacements', function (): void {
    $renderer = new CrudStubRenderer;
    $fields = [
        new CrudFieldDescriptor(
            property: 'secretCode',
            snakeName: 'secret_code',
            phpType: 'string',
            nullable: false,
            hasDefault: false,
            defaultValue: null,
            widget: 'text',
            componentName: 'input_secret_code',
            componentClass: Input::class,
            validationRules: 'required|string',
            inList: false,
        ),
        new CrudFieldDescriptor(
            property: 'title',
            snakeName: 'title',
            phpType: 'string',
            nullable: false,
            hasDefault: false,
            defaultValue: null,
            widget: 'text',
            componentName: 'input_title',
            componentClass: Input::class,
            validationRules: 'required|string',
            inList: null,
        ),
        new CrudFieldDescriptor(
            property: 'shortNote',
            snakeName: 'short_note',
            phpType: 'string',
            nullable: true,
            hasDefault: true,
            defaultValue: null,
            widget: 'textarea',
            componentName: 'txt_short_note',
            componentClass: Textarea::class,
            validationRules: 'nullable|string',
            inList: true,
        ),
    ];

    $replacements = $renderer->buildServiceReplacements(
        namespace: 'App\\Services\\Demo',
        serviceClass: 'DemoService',
        dtoFqcn: 'App\\DTOs\\Demo\\DemoDTO',
        repoInterfaceFqcn: 'App\\Contracts\\Repositories\\Demo\\DemoRepositoryInterface',
        defaultRepoFqcn: 'App\\Repositories\\Demo\\MemoryDemoRepository',
        fields: $fields,
    );

    expect($replacements['table_columns_body'])
        ->toContain("'title' =>")
        ->toContain("'short_note' =>")
        ->not->toContain("'secret_code' =>");
    expect($replacements['to_list_item_body'])
        ->toContain('$dto->title')
        ->not->toContain('$dto->secretCode');
});

it('rejects unknown field names in --list-fields', function (): void {
    /** @var TestCase $this */
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/BadListFields',
        '--with-stack' => 'memory',
        '--list' => 'table',
        '--fields' => 'code:string,name:string',
        '--list-fields' => 'code,nonExistentField',
    ])
        ->expectsOutputToContain('Unknown field(s) in --list-fields: nonExistentField')
        ->assertFailed();
});

it('displays rich options and practical command examples via usim:crud --help', function (): void {
    $exitCode = Artisan::call('help', ['command_name' => 'usim:crud']);
    $output = Artisan::output();

    expect($exitCode)->toBe(0);
    expect($output)
        ->toContain('--model')
        ->toContain('--list-fields')
        ->toContain('--dry-run')
        ->toContain('--undo')
        ->toContain('--show-command')
        ->toContain('Examples:')
        ->toContain('php artisan usim:crud --model=Product --discover')
        ->toContain('php artisan usim:crud --show-command')
        ->toContain('php artisan usim:crud --undo');
});

it('shows the equivalent non-interactive command in interactive mode with --show-command on usim:crud', function (): void {
    /** @var TestCase $this */
    runCrudArtisan($this, 'usim:crud', ['--show-command' => true, '--dry-run' => true])
        ->expectsQuestion('Screen name (e.g. Catalog/ProductManager)', 'Testing/CrudTemp/WizardItemManager')
        ->expectsChoice(
            'How should this Master-Detail screen connect to data?',
            'Scaffold a new DTO + Mock Repository + Service stack',
            ['Use an existing Service', 'Scaffold a new DTO + Mock Repository + Service stack'],
        )
        ->expectsChoice('Select mock persistence driver for the Repository', 'json', ['json', 'session', 'memory'])
        ->expectsQuestion('DTO fields (comma-separated, e.g. sku:string,name:string,price:float,active:bool)', 'sku:string,name:string,active:bool')
        ->expectsChoice('Master list presentation?', 'table', ['panel', 'grid', 'table'])
        ->expectsChoice('Screen visibility?', 'public', ['public', 'authenticated', 'guest'])
        ->expectsConfirmation('Generate i18n translation files?', 'no')
        ->expectsConfirmation('Generate a Pest feature test?', 'no')
        ->expectsConfirmation('Run php artisan usim:discover now?', 'no')
        ->expectsOutputToContain('Equivalent command:')
        ->expectsOutputToContain('php artisan usim:crud Testing/CrudTemp/WizardItemManager --with-stack=json --fields="sku:string,name:string,active:bool" --list=table --visibility=public --no-i18n --no-test --no-interaction')
        ->expectsOutputToContain('Dry-run mode enabled. Planned files:')
        ->assertSuccessful();

    expect(File::exists(app_path('UI/Screens/Testing/CrudTemp/WizardItemManager.php')))->toBeFalse();
});

it('refreshes panel CRUD via btn_refresh, protects unsaved edits on automatic timer refresh, and warns on external change', function (): void {
    /** @var TestCase $this */
    $repo = new InMemoryFixtureProductRepository;
    app()->instance(FixtureProductRepositoryInterface::class, $repo);

    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/RefreshPanelManager',
        '--service' => FixtureProductService::class,
        '--visibility' => 'public',
        '--no-test' => true,
    ])->assertSuccessful();

    $screenPath = app_path('UI/Screens/Testing/CrudTemp/RefreshPanelManager.php');
    $requestPath = app_path('UI/Requests/Testing/CrudTemp/SaveRefreshPanelManagerRequest.php');
    require_once $requestPath;
    require_once $screenPath;

    /** @var class-string<Screen> $screenFqcn */
    $screenFqcn = 'App\\UI\\Screens\\Testing\\CrudTemp\\RefreshPanelManager';

    $harness = ScreenTestHarness::for($screenFqcn)->render();
    $harness->assertComponentVisible('btn_refresh');

    // Select item #1 in editing mode
    $harness->call('item_selected', ['selected' => [1]]);
    expect($harness->getComponent('input_name')?->get('value'))->toBe('Industrial Sensor');

    // Simulate external update in repository (e.g. another user/process)
    $repo->update(1, new FixtureProductDTO(
        id: 1,
        sku: 'SKU-100',
        name: 'Industrial Sensor External V2',
        price: 159.90,
        active: true,
        notes: 'Updated externally',
        brandId: 'acme',
        tagIds: ['featured'],
    ));
    $repo->create(new FixtureProductDTO(
        id: null,
        sku: 'SKU-300',
        name: 'External New Item',
        price: 55.00,
        active: true,
    ));

    // Automatic timer refresh while editing -> master list updates, detail form is NOT overwritten, warning toast emitted
    $harness->call('refresh', ['timer_name' => 'tmr_auto_refresh']);
    $harness->assertToast(type: 'warning');

    $masterList = $harness->getComponent('lst_items');
    assert($masterList instanceof ItemList);
    expect($masterList->get('items'))->toHaveCount(3);
    expect($harness->getComponent('input_name')?->get('value'))->toBe('Industrial Sensor');

    // Manual btn_refresh click -> forces detail re-hydration with external update
    $harness->click('btn_refresh');
    $harness->assertToast(type: 'info');
    expect($harness->getComponent('input_name')?->get('value'))->toBe('Industrial Sensor External V2');
});

it('eliminates stale cache on cached re-render and supports refresh in grid and table CRUD modes', function (): void {
    /** @var TestCase $this */
    $repo = new InMemoryFixtureProductRepository;
    app()->instance(FixtureProductRepositoryInterface::class, $repo);

    // 1. Grid mode
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/RefreshGridManager',
        '--service' => FixtureProductService::class,
        '--list' => 'grid',
        '--visibility' => 'public',
        '--no-test' => true,
    ])->assertSuccessful();

    $gridScreenPath = app_path('UI/Screens/Testing/CrudTemp/RefreshGridManager.php');
    $gridRequestPath = app_path('UI/Requests/Testing/CrudTemp/SaveRefreshGridManagerRequest.php');
    require_once $gridRequestPath;
    require_once $gridScreenPath;

    /** @var class-string<Screen> $gridFqcn */
    $gridFqcn = 'App\\UI\\Screens\\Testing\\CrudTemp\\RefreshGridManager';

    $gridHarness = ScreenTestHarness::for($gridFqcn)->render();
    $grid = $gridHarness->getComponent('grd_items');
    assert($grid instanceof CardGrid);
    expect($grid->getCards())->toHaveCount(2);

    // External creation in repo
    $repo->create(new FixtureProductDTO(
        id: null,
        sku: 'SKU-GRID-NEW',
        name: 'Grid External Card',
        price: 75.00,
        active: true,
    ));

    // Re-render WITHOUT reset (simulating F5 / revisiting cached screen) -> postLoadUI refreshes CardGrid!
    $reloadedGridHarness = ScreenTestHarness::for($gridFqcn)->render();
    $reloadedGrid = $reloadedGridHarness->getComponent('grd_items');
    assert($reloadedGrid instanceof CardGrid);
    expect($reloadedGrid->getCards())->toHaveCount(3);

    // 2. Table mode
    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/RefreshTableManager',
        '--service' => FixtureProductService::class,
        '--list' => 'table',
        '--visibility' => 'public',
        '--no-test' => true,
    ])->assertSuccessful();

    $tableScreenPath = app_path('UI/Screens/Testing/CrudTemp/RefreshTableManager.php');
    $tableRequestPath = app_path('UI/Requests/Testing/CrudTemp/SaveRefreshTableManagerRequest.php');
    require_once $tableRequestPath;
    require_once $tableScreenPath;

    /** @var class-string<Screen> $tableFqcn */
    $tableFqcn = 'App\\UI\\Screens\\Testing\\CrudTemp\\RefreshTableManager';

    $tableHarness = ScreenTestHarness::for($tableFqcn)->render();
    $table = $tableHarness->getComponent('tbl_items');
    assert($table instanceof Table);
    expect($table->getModel()?->getPageData())->toHaveCount(3);

    $repo->create(new FixtureProductDTO(
        id: null,
        sku: 'SKU-TBL-NEW',
        name: 'Table External Row',
        price: 95.00,
        active: true,
    ));

    // Cached re-render without reset refreshes Table rows via postLoadUI()
    $reloadedTableHarness = ScreenTestHarness::for($tableFqcn)->render();
    $reloadedTable = $reloadedTableHarness->getComponent('tbl_items');
    assert($reloadedTable instanceof Table);
    expect($reloadedTable->getModel()?->getPageData())->toHaveCount(4);

    // Clicking btn_refresh also refreshes Table after further changes
    $repo->create(new FixtureProductDTO(
        id: null,
        sku: 'SKU-TBL-BTN',
        name: 'Table Refreshed Row',
        price: 105.00,
        active: true,
    ));
    $reloadedTableHarness->click('btn_refresh');
    $tableAfterBtn = $reloadedTableHarness->getComponent('tbl_items');
    assert($tableAfterBtn instanceof Table);
    expect($tableAfterBtn->getModel()?->getPageData())->toHaveCount(5);
});

it('auto-hydrates detail fields on automatic timer refresh when CRUD screen is in viewing (read-only) mode', function (): void {
    /** @var TestCase $this */
    $repo = new InMemoryFixtureProductRepository;
    $readOnlyService = new FixtureReadOnlyCatalogService;
    $repoProp = new ReflectionProperty(FixtureReadOnlyCatalogService::class, 'repository');
    $repoProp->setValue($readOnlyService, $repo);
    app()->instance(FixtureReadOnlyCatalogService::class, $readOnlyService);

    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/ReadOnlyViewingRefresh',
        '--service' => FixtureReadOnlyCatalogService::class,
        '--visibility' => 'public',
        '--no-test' => true,
    ])->assertSuccessful();

    $screenPath = app_path('UI/Screens/Testing/CrudTemp/ReadOnlyViewingRefresh.php');
    require_once $screenPath;

    /** @var class-string<Screen> $screenFqcn */
    $screenFqcn = 'App\\UI\\Screens\\Testing\\CrudTemp\\ReadOnlyViewingRefresh';

    $harness = ScreenTestHarness::for($screenFqcn)->render();
    $harness->call('item_selected', ['selected' => [1]]);

    expect($harness->getComponent('input_name')?->get('value'))->toBe('Industrial Sensor');

    // External update -> automatic refresh in viewing mode SHOULD auto-hydrate the detail field
    $repo->update(1, new FixtureProductDTO(
        id: 1,
        sku: 'SKU-100',
        name: 'Industrial Sensor Live Viewing',
        price: 149.90,
        active: true,
    ));

    $harness->call('refresh', ['timer_name' => 'tmr_auto_refresh']);
    expect($harness->getComponent('input_name')?->get('value'))->toBe('Industrial Sensor Live Viewing');
});

it('supports --poll and --no-refresh-button on usim:crud and validates invalid --poll intervals', function (): void {
    /** @var TestCase $this */
    $repo = new InMemoryFixtureProductRepository;
    app()->instance(FixtureProductRepositoryInterface::class, $repo);

    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/PolledCrudScreen',
        '--service' => FixtureProductService::class,
        '--poll' => '20',
        '--no-refresh-button' => true,
        '--visibility' => 'public',
        '--no-test' => true,
    ])->assertSuccessful();

    $screenContent = File::get(app_path('UI/Screens/Testing/CrudTemp/PolledCrudScreen.php'));
    $yamlPath = app_path('UI/Screens/Testing/CrudTemp/polled-crud-screen.layout.yaml');
    $yamlContent = File::get($yamlPath);
    $parsedYaml = Yaml::parseFile($yamlPath);

    expect($screenContent)
        ->toContain('protected Timer $tmr_auto_refresh;')
        ->not->toContain('protected Button $btn_refresh;');

    expect($yamlContent)->not->toContain('btn_refresh');
    expect($parsedYaml['refresh'] ?? null)->toBe([
        'action' => 'refresh',
        'on_focus' => true,
        'interval' => 20000,
        'pause_when_hidden' => true,
        'topics' => [
            Screen::resolveServiceTopic(FixtureProductService::class),
            Screen::resolveServiceTopic(FixtureBrandService::class),
        ],
    ]);

    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/BadPollCrud',
        '--service' => FixtureProductService::class,
        '--poll' => '-5',
    ])
        ->expectsOutputToContain("Invalid --poll interval '-5'")
        ->assertFailed();
});

it('automatically synchronizes open CRUD ScreenB when ScreenA mutates shared service without --poll, and emits broadcast_topics', function (): void {
    /** @var TestCase $this */
    $repo = new InMemoryFixtureProductRepository;
    app()->instance(FixtureProductRepositoryInterface::class, $repo);

    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/SyncPanelScreenA',
        '--service' => FixtureProductService::class,
        '--list' => 'panel',
        '--topics' => 'custom.alerts',
        '--visibility' => 'public',
        '--no-test' => true,
    ])->assertSuccessful();

    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/SyncGridScreenB',
        '--service' => FixtureProductService::class,
        '--list' => 'grid',
        '--visibility' => 'public',
        '--no-test' => true,
    ])->assertSuccessful();

    $screenAPath = app_path('UI/Screens/Testing/CrudTemp/SyncPanelScreenA.php');
    $requestAPath = app_path('UI/Requests/Testing/CrudTemp/SaveSyncPanelScreenARequest.php');
    $yamlAPath = app_path('UI/Screens/Testing/CrudTemp/sync-panel-screen-a.layout.yaml');
    $screenBPath = app_path('UI/Screens/Testing/CrudTemp/SyncGridScreenB.php');
    $requestBPath = app_path('UI/Requests/Testing/CrudTemp/SaveSyncGridScreenBRequest.php');

    foreach ([$requestAPath, $screenAPath, $requestBPath, $screenBPath] as $file) {
        require_once $file;
    }

    expect(File::get($screenAPath))->toContain('protected function relatedCrudTopics(): array');
    $parsedYamlA = Yaml::parseFile($yamlAPath);
    expect($parsedYamlA['refresh']['topics'] ?? [])->toContain('custom.alerts');

    /** @var class-string<Screen> $screenAFqcn */
    $screenAFqcn = 'App\\UI\\Screens\\Testing\\CrudTemp\\SyncPanelScreenA';
    /** @var class-string<Screen> $screenBFqcn */
    $screenBFqcn = 'App\\UI\\Screens\\Testing\\CrudTemp\\SyncGridScreenB';

    // Open ScreenB (grid) first, then ScreenA (panel) in the same client session
    $harnessB = ScreenTestHarness::for($screenBFqcn)->render();
    $gridBefore = $harnessB->getComponent('grd_items');
    assert($gridBefore instanceof CardGrid);
    expect($gridBefore->getCards())->toHaveCount(2);

    $harnessA = ScreenTestHarness::for($screenAFqcn)->render();
    $harnessA->click('btn_new');
    $harnessA->call('save_detail', [
        'input_sku' => 'SKU-SYNC-3',
        'input_name' => 'Cross-Screen Synced Product',
        'input_price' => '299.00',
        'chk_active' => true,
        'txt_notes' => 'Synced automatically',
        'sel_brand_id' => 'acme',
        'lst_tag_ids' => ['featured'],
    ]);

    $expectedTopic = Screen::resolveServiceTopic(FixtureProductService::class);

    // 1. Sibling browser tab signal queued in response meta-key
    expect($harnessA->getChanges()->getBroadcastTopics())->toContain($expectedTopic);

    // 2. Open ScreenB snapshot in the same tab was updated automatically during ScreenA save_detail (without polling or manual click)
    $cachedScreenB = UIStateManager::get($screenBFqcn);
    expect($cachedScreenB)->toBeArray();
    $itemCardsInCache = array_filter(
        $cachedScreenB ?? [],
        static fn (mixed $node): bool => is_array($node) && ($node['type'] ?? null) === 'item_card'
    );
    expect($itemCardsInCache)->toHaveCount(3);
});

it('dispatches Signal-then-Sync UsimTopicChanged broadcast event when usim.broadcasting.enabled is true', function (): void {
    /** @var TestCase $this */
    $repo = new InMemoryFixtureProductRepository;
    app()->instance(FixtureProductRepositoryInterface::class, $repo);

    config([
        'usim.broadcasting.enabled' => true,
        'usim.broadcasting.channel_prefix' => 'usim.topics',
        'usim.broadcasting.channel_type' => 'private',
    ]);

    Event::fake([UsimTopicChanged::class]);

    runCrudArtisan($this, 'usim:crud', [
        'name' => 'Testing/CrudTemp/BroadcastProductManager',
        '--service' => FixtureProductService::class,
        '--visibility' => 'public',
        '--no-test' => true,
    ])->assertSuccessful();

    require_once app_path('UI/Requests/Testing/CrudTemp/SaveBroadcastProductManagerRequest.php');
    require_once app_path('UI/Screens/Testing/CrudTemp/BroadcastProductManager.php');

    /** @var class-string<Screen> $screenFqcn */
    $screenFqcn = 'App\\UI\\Screens\\Testing\\CrudTemp\\BroadcastProductManager';
    $expectedTopic = Screen::resolveServiceTopic(FixtureProductService::class);

    $harness = ScreenTestHarness::for($screenFqcn)->render();
    $harness->click('btn_new');
    $harness->call('save_detail', [
        'input_sku' => 'SKU-BCAST-1',
        'input_name' => 'Broadcasted Item',
        'input_price' => '120.00',
        'chk_active' => true,
        'txt_notes' => '',
        'sel_brand_id' => 'acme',
        'lst_tag_ids' => ['featured'],
    ]);

    Event::assertDispatched(UsimTopicChanged::class, function (UsimTopicChanged $event) use ($expectedTopic): bool {
        $channels = $event->broadcastOn();

        return $event->topic === $expectedTopic
            && $event->broadcastAs() === 'usim.topic.changed'
            && count($channels) === 1
            && $channels[0] instanceof PrivateChannel
            && $channels[0]->name === 'private-'.UsimTopicChanged::channelNameFor($expectedTopic)
            && array_keys($event->broadcastWith()) === ['topic', 'version'];
    });

    config(['usim.broadcasting.channel_type' => 'public']);
    $publicEvent = new UsimTopicChanged('catalog.product', 'v1');
    expect($publicEvent->broadcastOn()[0])->toBeInstanceOf(Channel::class);
    expect($publicEvent->broadcastOn()[0])->not->toBeInstanceOf(PrivateChannel::class);
});
