<?php

declare(strict_types=1);

use Database\Seeders\Testing\EloquentStackTemp\UsimEsCategorySeeder;
use Database\Seeders\Testing\EloquentStackTemp\UsimEsProductSeeder;
use Database\Seeders\Testing\EloquentStackTemp\UsimEsTagSeeder;
use Idei\Usim\Console\Commands\Support\Crud\CrudDomainResolver;
use Idei\Usim\Design\Map\DesignMapStore;
use Idei\Usim\Enums\Style;
use Idei\Usim\Screen;
use Idei\Usim\Testing\ScreenTestHarness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Seeder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

function runEloquentStackArtisan(TestCase $test, string $command, array $parameters = []): PendingCommand
{
    $pending = $test->artisan($command, $parameters);
    assert($pending instanceof PendingCommand);

    return $pending;
}

function cleanupEloquentStackTempArtifacts(): void
{
    $dirs = [
        app_path('UI/Screens/Testing/EloquentStackTemp'),
        app_path('UI/Requests/Testing/EloquentStackTemp'),
        app_path('DTOs/Testing/EloquentStackTemp'),
        app_path('Contracts/Repositories/Testing/EloquentStackTemp'),
        app_path('Repositories/Testing/EloquentStackTemp'),
        app_path('Services/Testing/EloquentStackTemp'),
        app_path('Models/Testing/EloquentStackTemp'),
        database_path('seeders/Testing/EloquentStackTemp'),
        base_path('lang/es/screens/testing/eloquent_stack_temp'),
        base_path('lang/en/screens/testing/eloquent_stack_temp'),
        base_path('lang/es/requests/testing/eloquent_stack_temp'),
        base_path('lang/en/requests/testing/eloquent_stack_temp'),
        base_path('tests/Feature/Testing/EloquentStackTemp'),
    ];

    foreach ($dirs as $dir) {
        if (File::isDirectory($dir)) {
            File::deleteDirectory($dir);
        }
    }

    foreach (['usim_es_widgets', 'usim_es_categories', 'usim_es_tags', 'usim_es_products'] as $tbl) {
        $matches = glob(database_path("migrations/*_create_{$tbl}_table.php")) ?: [];
        foreach ($matches as $file) {
            @unlink($file);
        }
    }

    Schema::dropIfExists('usim_es_product_usim_es_tag');
    Schema::dropIfExists('usim_es_products');
    Schema::dropIfExists('usim_es_tags');
    Schema::dropIfExists('usim_es_categories');
    Schema::dropIfExists('usim_es_widgets');

    @unlink(storage_path('framework/cache/.usim-crud-history.json'));
}

beforeEach(function (): void {
    cleanupEloquentStackTempArtifacts();
});

afterEach(function (): void {
    cleanupEloquentStackTempArtifacts();
});

it('scaffolds a full Eloquent stack (Model + Migration + Seeder + DTO + Repo + Service + UI), migrates, seeds idempotently, runs end-to-end CRUD, and reverts via --undo', function (): void {
    /** @var TestCase $this */
    runEloquentStackArtisan($this, 'usim:crud', [
        'name' => 'UsimEsWidgetManager',
        '--domain' => 'Testing/EloquentStackTemp',
        '--with-stack' => 'eloquent',
        '--fields' => 'code:string(32):unique,name:string,price:float,publishedAt:date?,tone:enum('.Style::class.'),statusBadge:badge,notes:text?,active:bool',
        '--visibility' => 'public',
        '--no-test' => true,
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('Eloquent Model created:')
        ->expectsOutputToContain('Migration created:')
        ->expectsOutputToContain('Seeder created:')
        ->expectsOutputToContain('Eloquent Repository created:')
        ->expectsOutputToContain('php artisan migrate')
        ->expectsOutputToContain('php artisan db:seed --class="Database\\Seeders\\Testing\\EloquentStackTemp\\UsimEsWidgetSeeder"')
        ->assertSuccessful();

    $modelPath = app_path('Models/Testing/EloquentStackTemp/UsimEsWidget.php');
    $seederPath = database_path('seeders/Testing/EloquentStackTemp/UsimEsWidgetSeeder.php');
    $dtoPath = app_path('DTOs/Testing/EloquentStackTemp/UsimEsWidgetDTO.php');
    $contractPath = app_path('Contracts/Repositories/Testing/EloquentStackTemp/UsimEsWidgetRepositoryInterface.php');
    $repoPath = app_path('Repositories/Testing/EloquentStackTemp/EloquentUsimEsWidgetRepository.php');
    $servicePath = app_path('Services/Testing/EloquentStackTemp/UsimEsWidgetService.php');
    $requestPath = app_path('UI/Requests/Testing/EloquentStackTemp/SaveUsimEsWidgetManagerRequest.php');
    $screenPath = app_path('UI/Screens/Testing/EloquentStackTemp/UsimEsWidgetManager.php');
    $migrations = glob(database_path('migrations/*_create_usim_es_widgets_table.php')) ?: [];

    expect(File::exists($modelPath))->toBeTrue()
        ->and(File::exists($seederPath))->toBeTrue()
        ->and($migrations)->toHaveCount(1)
        ->and(File::exists($dtoPath))->toBeTrue()
        ->and(File::exists($contractPath))->toBeTrue()
        ->and(File::exists($repoPath))->toBeTrue()
        ->and(File::exists($servicePath))->toBeTrue()
        ->and(File::exists($requestPath))->toBeTrue()
        ->and(File::exists($screenPath))->toBeTrue();

    $migrationPath = $migrations[0];
    $modelCode = File::get($modelPath);
    $migrationCode = File::get($migrationPath);
    $seederCode = File::get($seederPath);

    expect($modelCode)
        ->toContain('namespace App\\Models\\Testing\\EloquentStackTemp;')
        ->toContain("protected \$table = 'usim_es_widgets';")
        ->toContain("'code',")
        ->toContain("'published_at' => 'date',")
        ->toContain("'tone' => Style::class,")
        ->toContain("'active' => 'boolean',")
        ->not->toContain("'status_badge'");

    expect($migrationCode)
        ->toContain("Schema::create('usim_es_widgets'")
        ->toContain("\$table->string('code', 32)->unique();")
        ->toContain("\$table->decimal('price', 12, 2)->default(0);")
        ->toContain("\$table->date('published_at')->nullable();")
        ->toContain("\$table->text('notes')->nullable();")
        ->toContain("\$table->boolean('active')->default(true);")
        ->not->toContain('status_badge');

    expect($seederCode)
        ->toContain('namespace Database\\Seeders\\Testing\\EloquentStackTemp;')
        ->toContain('use App\\Models\\Testing\\EloquentStackTemp\\UsimEsWidget;')
        ->toContain("updateOrCreate(\n                ['code' => \$record['code']]");

    // Execute generated migration and seeder against the live test database
    $migration = require $migrationPath;
    expect($migration)->toBeInstanceOf(Migration::class);
    $migration->up();

    expect(Schema::hasTable('usim_es_widgets'))->toBeTrue();

    require_once $modelPath;
    require_once $seederPath;
    require_once $dtoPath;
    require_once $contractPath;
    require_once $repoPath;
    require_once $servicePath;
    require_once $requestPath;
    require_once $screenPath;

    /** @var class-string<Seeder> $seederFqcn */
    $seederFqcn = 'Database\\Seeders\\Testing\\EloquentStackTemp\\UsimEsWidgetSeeder';
    $seeder = new $seederFqcn;
    $seeder->run();
    $seeder->run(); // Idempotent second run must not duplicate rows or fail on unique constraint

    /** @var class-string<Model> $modelFqcn */
    $modelFqcn = 'App\\Models\\Testing\\EloquentStackTemp\\UsimEsWidget';
    expect($modelFqcn::query()->count())->toBe(3);

    // Run full Screen Master-Detail workflow backed by Eloquent
    /** @var class-string<Screen> $screenFqcn */
    $screenFqcn = 'App\\UI\\Screens\\Testing\\EloquentStackTemp\\UsimEsWidgetManager';
    $harness = ScreenTestHarness::for($screenFqcn)->render();
    $harness->assertComponentVisible('cnt_empty_state');

    $firstId = (int) $modelFqcn::query()->orderBy('id')->value('id');
    $harness->call('item_selected', ['selected' => [$firstId]]);
    $harness->assertComponentVisible('cnt_detail_form');
    expect($harness->getComponent('input_code')?->get('value'))->toBe('Code 1');

    // Create a 4th record through the UI
    $harness->call('start_create');
    $harness->call('save_detail', [
        'code' => 'WDG-999',
        'name' => 'Hydraulic Valve',
        'price' => '199.50',
        'published_at' => '2026-05-12',
        'tone' => Style::SUCCESS->value,
        'notes' => 'Precision component',
        'active' => true,
    ]);
    expect($modelFqcn::query()->where('code', 'WDG-999')->exists())->toBeTrue()
        ->and($modelFqcn::query()->count())->toBe(4);

    // Roll back migration cleanly
    $migration->down();
    expect(Schema::hasTable('usim_es_widgets'))->toBeFalse();

    // Undo removes Model, Migration, Seeder, and all stack/UI files without pruning app/Models or database/migrations
    runEloquentStackArtisan($this, 'usim:crud', ['--undo' => true, '--no-interaction' => true])
        ->expectsOutputToContain("Undid usim:crud generation for 'Testing/EloquentStackTemp/UsimEsWidgetManager'")
        ->assertSuccessful();

    expect(File::exists($modelPath))->toBeFalse()
        ->and(File::exists($migrationPath))->toBeFalse()
        ->and(File::exists($seederPath))->toBeFalse()
        ->and(File::exists($screenPath))->toBeFalse()
        ->and(File::isDirectory(app_path('Models')))->toBeTrue()
        ->and(File::isDirectory(database_path('migrations')))->toBeTrue()
        ->and(File::isDirectory(database_path('seeders')))->toBeTrue();
});

it('scaffolds BelongsTo and BelongsToMany relations in Model, Migration (with pivot), and Seeder under --with-stack=eloquent', function (): void {
    /** @var TestCase $this */
    runEloquentStackArtisan($this, 'usim:crud', [
        'name' => 'UsimEsCategoryManager',
        '--domain' => 'Testing/EloquentStackTemp',
        '--with-stack' => 'eloquent',
        '--fields' => 'code:string:unique,name:string,active:bool',
        '--visibility' => 'public',
        '--no-test' => true,
        '--no-i18n' => true,
        '--no-interaction' => true,
    ])->assertSuccessful();

    runEloquentStackArtisan($this, 'usim:crud', [
        'name' => 'UsimEsTagManager',
        '--domain' => 'Testing/EloquentStackTemp',
        '--with-stack' => 'eloquent',
        '--fields' => 'slug:string:unique,name:string',
        '--visibility' => 'public',
        '--no-test' => true,
        '--no-i18n' => true,
        '--no-interaction' => true,
    ])->assertSuccessful();

    runEloquentStackArtisan($this, 'usim:crud', [
        'name' => 'UsimEsProductManager',
        '--domain' => 'Testing/EloquentStackTemp',
        '--with-stack' => 'eloquent',
        '--fields' => 'sku:string(40):unique,name:string,usimEsCategoryId:one(Testing/EloquentStackTemp/UsimEsCategoryService),usimEsTagIds:many(Testing/EloquentStackTemp/UsimEsTagService)',
        '--visibility' => 'public',
        '--no-test' => true,
        '--no-i18n' => true,
        '--no-interaction' => true,
    ])->assertSuccessful();

    $productModelPath = app_path('Models/Testing/EloquentStackTemp/UsimEsProduct.php');
    $productSeederPath = database_path('seeders/Testing/EloquentStackTemp/UsimEsProductSeeder.php');
    $productMigrations = glob(database_path('migrations/*_create_usim_es_products_table.php')) ?: [];
    $catMigrations = glob(database_path('migrations/*_create_usim_es_categories_table.php')) ?: [];
    $tagMigrations = glob(database_path('migrations/*_create_usim_es_tags_table.php')) ?: [];

    expect($productMigrations)->toHaveCount(1)
        ->and($catMigrations)->toHaveCount(1)
        ->and($tagMigrations)->toHaveCount(1);

    $productModelCode = File::get($productModelPath);
    $productMigrationCode = File::get($productMigrations[0]);
    $productSeederCode = File::get($productSeederPath);

    expect($productModelCode)
        ->toContain('public function usimEsCategory(): BelongsTo')
        ->toContain('public function usimEsTags(): BelongsToMany')
        ->toContain("'usim_es_product_usim_es_tag'");

    expect($productMigrationCode)
        ->toContain("\$table->foreignId('usim_es_category_id')->constrained('usim_es_categories')->cascadeOnDelete();")
        ->toContain("Schema::create('usim_es_product_usim_es_tag'")
        ->toContain("Schema::dropIfExists('usim_es_product_usim_es_tag');");

    expect($productSeederCode)
        ->toContain('UsimEsCategory::query()->pluck(\'id\')->all()')
        ->toContain('UsimEsTag::query()->pluck(\'id\')->all()')
        ->toContain('syncWithoutDetaching');

    // Run all 3 migrations and seeders in order and verify pivot rows are created
    $mCat = require $catMigrations[0];
    $mTag = require $tagMigrations[0];
    $mProd = require $productMigrations[0];
    assert($mCat instanceof Migration && $mTag instanceof Migration && $mProd instanceof Migration);

    $mCat->up();
    $mTag->up();
    $mProd->up();

    require_once app_path('Models/Testing/EloquentStackTemp/UsimEsCategory.php');
    require_once app_path('Models/Testing/EloquentStackTemp/UsimEsTag.php');
    require_once $productModelPath;
    require_once database_path('seeders/Testing/EloquentStackTemp/UsimEsCategorySeeder.php');
    require_once database_path('seeders/Testing/EloquentStackTemp/UsimEsTagSeeder.php');
    require_once $productSeederPath;

    (new UsimEsCategorySeeder)->run();
    (new UsimEsTagSeeder)->run();
    (new UsimEsProductSeeder)->run();

    /** @var class-string<Model> $prodClass */
    $prodClass = 'App\\Models\\Testing\\EloquentStackTemp\\UsimEsProduct';
    $firstProduct = $prodClass::query()->with('usimEsTags')->first();
    expect($firstProduct)->not->toBeNull()
        ->and($firstProduct->getAttribute('usim_es_category_id'))->not->toBeNull()
        ->and($firstProduct->getRelation('usimEsTags')->count())->toBe(1);

    $mProd->down();
    $mTag->down();
    $mCat->down();
});

it('requires a domain for --with-stack and detects conflicting --domain vs name prefix', function (): void {
    /** @var TestCase $this */
    runEloquentStackArtisan($this, 'usim:crud', [
        'name' => 'OrphanProductManager',
        '--with-stack' => 'eloquent',
        '--fields' => 'name:string',
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('A domain is required when scaffolding a new stack (--with-stack)')
        ->assertFailed();

    runEloquentStackArtisan($this, 'usim:crud', [
        'name' => 'Sales/ProductManager',
        '--domain' => 'Catalog',
        '--with-stack' => 'eloquent',
        '--fields' => 'name:string',
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('Conflicting domain')
        ->assertFailed();

    // Matching prefix + --domain (case-insensitive) succeeds in dry-run
    runEloquentStackArtisan($this, 'usim:crud', [
        'name' => 'Catalog/ProductManager',
        '--domain' => 'catalog',
        '--with-stack' => 'eloquent',
        '--fields' => 'sku:string:unique,name:string',
        '--dry-run' => true,
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('[Eloquent Model]')
        ->expectsOutputToContain('[Migration]')
        ->expectsOutputToContain('[Seeder]')
        ->expectsOutputToContain("Register domain 'Catalog' in usim-map.yaml")
        ->assertSuccessful();
});

it('normalizes, detects similar domains, and registers new domains in DesignMapStore without registering Testing folders', function (): void {
    $tempMap = sys_get_temp_dir().'/usim_domain_map_'.uniqid('', true).'.yaml';
    try {
        $fs = new Filesystem;
        $store = new DesignMapStore($fs, $tempMap);
        $resolver = new CrudDomainResolver($fs, $store);

        expect($resolver->normalizeDomain('sales/order-items'))->toBe('Sales/OrderItems')
            ->and($resolver->registerDomainInMap('Testing/TempDomain'))->toBeFalse()
            ->and(File::exists($tempMap))->toBeFalse();

        expect($resolver->registerDomainInMap('Orders'))->toBeTrue()
            ->and($resolver->registerDomainInMap('orders'))->toBeFalse()
            ->and($resolver->hasDomainInMap('Orders'))->toBeTrue();

        $similar = $resolver->findSimilarDomain('Order', $store->load()['folders']);
        expect($similar)->toBe(['kind' => 'similar', 'match' => 'Orders']);

        $resolved = $resolver->resolveScreenAndDomain('InvoiceManager', 'billing', requireDomain: true);
        expect($resolved)->toBe([
            'name' => 'Billing/InvoiceManager',
            'domain' => 'Billing',
            'screenLeaf' => 'InvoiceManager',
        ]);
    } finally {
        @unlink($tempMap);
    }
});

it('exposes --domain and --with-stack=eloquent in usim:crud --help', function (): void {
    $exitCode = Artisan::call('help', ['command_name' => 'usim:crud']);
    $output = Artisan::output();

    expect($exitCode)->toBe(0)
        ->and($output)
        ->toContain('--domain')
        ->toContain('--with-stack=eloquent');
});

it('emits minlength, maxlength, pattern, and auto-generates LookupService when relating to an existing Model without a Service', function (): void {
    /** @var TestCase $this */
    $lookupPath = app_path('Services/UserLookupService.php');
    $hadLookupBefore = File::exists($lookupPath);

    try {
        runEloquentStackArtisan($this, 'usim:crud', [
            'name' => 'UsimEsWidgetManager',
            '--domain' => 'Testing/EloquentStackTemp',
            '--with-stack' => 'eloquent',
            '--fields' => 'cover:image(16:9)?,sku:string(24):min(4):pattern(^[A-Z0-9-]+$):unique,ownerId:one(User)',
            '--visibility' => 'public',
            '--no-test' => true,
            '--no-i18n' => true,
            '--no-interaction' => true,
        ])
            ->expectsOutputToContain('Lookup Service created:')
            ->assertSuccessful();

        $yamlPath = app_path('UI/Screens/Testing/EloquentStackTemp/usim-es-widget-manager.layout.yaml');
        $requestPath = app_path('UI/Requests/Testing/EloquentStackTemp/SaveUsimEsWidgetManagerRequest.php');
        $modelPath = app_path('Models/Testing/EloquentStackTemp/UsimEsWidget.php');

        expect(File::get($yamlPath))
            ->toContain('aspect: "16:9"')
            ->toContain('minlength: 4')
            ->toContain('maxlength: 24')
            ->toContain("pattern: '^[A-Z0-9-]+$'");

        expect(File::get($requestPath))
            ->toContain("'min:4'")
            ->toContain("'max:24'")
            ->toContain("'regex:/^[A-Z0-9-]+$/u'");

        expect(File::get($modelPath))
            ->toContain('use App\\Models\\User;')
            ->toContain('public function owner(): BelongsTo');

        expect(File::exists($lookupPath))->toBeTrue();
    } finally {
        runEloquentStackArtisan($this, 'usim:crud', ['--undo' => true, '--no-interaction' => true]);
        if (! $hadLookupBefore && File::exists($lookupPath)) {
            @unlink($lookupPath);
        }
    }
});
