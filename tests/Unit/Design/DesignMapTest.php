<?php

declare(strict_types=1);

use Idei\Usim\Design\DesignCodeLocator;
use Idei\Usim\Design\Map\DesignMapScaffolder;
use Idei\Usim\Design\Map\DesignMapScanner;
use Idei\Usim\Design\Map\DesignMapStore;
use Illuminate\Filesystem\Filesystem;

test('DesignMapScanner discovers layers, provider bindings, multi-backend data stores, and edges', function (): void {
    $fs = new Filesystem;
    $tmpApp = storage_path('framework/testing/design-map-scan-'.uniqid());
    $fs->ensureDirectoryExists($tmpApp.'/UI/Screens/Catalog');
    $fs->ensureDirectoryExists($tmpApp.'/UI/Requests/Catalog');
    $fs->ensureDirectoryExists($tmpApp.'/DTOs/Catalog');
    $fs->ensureDirectoryExists($tmpApp.'/Services/Catalog');
    $fs->ensureDirectoryExists($tmpApp.'/Repositories/Catalog');
    $fs->ensureDirectoryExists($tmpApp.'/Models');
    $fs->ensureDirectoryExists($tmpApp.'/Providers');

    $fs->put($tmpApp.'/UI/Screens/Catalog/ProductScreen.php', <<<'PHP'
<?php
namespace App\UI\Screens\Catalog;
use App\Services\Catalog\ProductService;
use App\UI\Requests\Catalog\ProductRequest;
use Idei\Usim\Screen;
class ProductScreen extends Screen {
    public function __construct(private ProductService $service) {}
    public function onSave(array $params = []): void {
        ProductRequest::validateData($params);
    }
}
PHP);

    $fs->put($tmpApp.'/UI/Requests/Catalog/ProductRequest.php', <<<'PHP'
<?php
namespace App\UI\Requests\Catalog;
use Idei\Usim\Http\Requests\UIRequest;
class ProductRequest extends UIRequest {
    public function rules(): array {
        return ['name' => ['required', 'string']];
    }
}
PHP);

    $fs->put($tmpApp.'/DTOs/Catalog/ProductDTO.php', <<<'PHP'
<?php
namespace App\DTOs\Catalog;
class ProductDTO {
    public function __construct(public string $name) {}
}
PHP);

    $fs->put($tmpApp.'/Services/Catalog/ProductService.php', <<<'PHP'
<?php
namespace App\Services\Catalog;
use App\DTOs\Catalog\ProductDTO;
use App\Repositories\Catalog\ProductRepositoryInterface;
class ProductService {
    public function __construct(private ProductRepositoryInterface $repo) {}
    public function save(ProductDTO $dto): void {}
}
PHP);

    $fs->put($tmpApp.'/Repositories/Catalog/EloquentProductRepository.php', <<<'PHP'
<?php
namespace App\Repositories\Catalog;
use App\Models\Product;
class EloquentProductRepository implements ProductRepositoryInterface {
    public function all(): array { return Product::all()->toArray(); }
}
PHP);

    $fs->put($tmpApp.'/Repositories/Catalog/SessionCartRepository.php', <<<'PHP'
<?php
namespace App\Repositories\Catalog;
class SessionCartRepository {
    public function get(): array { return session()->get('cart', []); }
}
PHP);

    $fs->put($tmpApp.'/Repositories/Catalog/InMemoryCacheRepository.php', <<<'PHP'
<?php
namespace App\Repositories\Catalog;
class InMemoryCacheRepository {
    public function all(): array { return []; }
}
PHP);

    $fs->put($tmpApp.'/Repositories/Catalog/JsonCatalogRepository.php', <<<'PHP'
<?php
namespace App\Repositories\Catalog;
use Illuminate\Support\Facades\Storage;
class JsonCatalogRepository {
    public function read(): string { return (string) Storage::disk('local')->get('catalog.json'); }
}
PHP);

    $fs->put($tmpApp.'/Models/Product.php', <<<'PHP'
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Product extends Model {}
PHP);

    $fs->put($tmpApp.'/Models/LegacyOrder.php', <<<'PHP'
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LegacyOrder extends Model {
    protected $connection = 'legacy_erp';
    protected $table = 'erp_orders';
}
PHP);

    $fs->put($tmpApp.'/Providers/AppServiceProvider.php', <<<'PHP'
<?php
namespace App\Providers;
use App\Repositories\Catalog\EloquentProductRepository;
use App\Repositories\Catalog\ProductRepositoryInterface;
use Illuminate\Support\ServiceProvider;
class AppServiceProvider extends ServiceProvider {
    public function register(): void {
        $this->app->singleton(ProductRepositoryInterface::class, EloquentProductRepository::class);
    }
}
PHP);

    try {
        $scanner = new DesignMapScanner($fs, $tmpApp);
        $graph = $scanner->scan();

        $nodeIds = array_column($graph['nodes'], 'id');
        expect($nodeIds)->toContain(
            'screen:App\\UI\\Screens\\Catalog\\ProductScreen',
            'request:App\\UI\\Requests\\Catalog\\ProductRequest',
            'dto:App\\DTOs\\Catalog\\ProductDTO',
            'service:App\\Services\\Catalog\\ProductService',
            'repository:App\\Repositories\\Catalog\\EloquentProductRepository',
            'repository:App\\Repositories\\Catalog\\SessionCartRepository',
            'repository:App\\Repositories\\Catalog\\InMemoryCacheRepository',
            'repository:App\\Repositories\\Catalog\\JsonCatalogRepository',
            'provider:App\\Providers\\AppServiceProvider',
            'datastore:db:default',
            'datastore:db:legacy_erp',
            'datastore:store:files',
            'datastore:store:session',
            'datastore:store:memory',
        );

        $legacyNode = collect($graph['nodes'])->firstWhere('id', 'datastore:db:legacy_erp');
        expect($legacyNode['meta']['offline'] ?? null)->toBeTrue()
            ->and($legacyNode['meta']['tables'] ?? null)->toBe(['erp_orders']);

        $memoryNode = collect($graph['nodes'])->firstWhere('id', 'datastore:store:memory');
        expect($memoryNode['meta']['ephemeral'] ?? null)->toBeTrue();

        $edges = collect($graph['edges']);
        expect($edges->contains(fn ($e) => $e['from'] === 'screen:App\\UI\\Screens\\Catalog\\ProductScreen' && $e['to'] === 'service:App\\Services\\Catalog\\ProductService'))->toBeTrue();
        expect($edges->contains(fn ($e) => $e['from'] === 'screen:App\\UI\\Screens\\Catalog\\ProductScreen' && $e['to'] === 'request:App\\UI\\Requests\\Catalog\\ProductRequest'))->toBeTrue();
        expect($edges->contains(fn ($e) => $e['from'] === 'service:App\\Services\\Catalog\\ProductService' && $e['to'] === 'repository:App\\Repositories\\Catalog\\EloquentProductRepository'))->toBeTrue();
        expect($edges->contains(fn ($e) => $e['from'] === 'provider:App\\Providers\\AppServiceProvider' && $e['to'] === 'repository:App\\Repositories\\Catalog\\EloquentProductRepository'))->toBeTrue();
    } finally {
        $fs->deleteDirectory($tmpApp);
    }
});

test('DesignMapStore persists and merges positions, custom edge labels, manual edges, and manual stores', function (): void {
    $fs = new Filesystem;
    $tmpDir = storage_path('framework/testing/design-map-store-'.uniqid());
    $mapPath = $tmpDir.'/usim-map.yaml';

    try {
        $store = new DesignMapStore($fs, $mapPath);
        $store->save([
            'viewport' => ['x' => 120, 'y' => -40, 'zoom' => 0.85],
            'nodes' => ['node:a' => ['x' => 300, 'y' => 450]],
            'edge_labels' => ['auto:node:a-->node:b:calls' => 'invokes'],
            'manual_edges' => [
                ['id' => 'manual:1', 'from' => 'node:a', 'to' => 'datastore:manual:erp', 'label' => 'syncs ERP', 'kind' => 'manual'],
            ],
            'manual_stores' => [
                ['id' => 'datastore:manual:erp', 'label' => 'Legacy ERP', 'subtitle' => 'SOAP', 'store_kind' => 'api', 'connection' => 'erp', 'offline' => true, 'ephemeral' => false, 'x' => 900, 'y' => 200],
            ],
        ]);

        expect($fs->exists($mapPath))->toBeTrue();

        $loaded = $store->load();
        $merged = $store->mergeWithGraph([
            'nodes' => [
                ['id' => 'node:a', 'type' => 'screen', 'label' => 'A', 'x' => 10, 'y' => 20, 'meta' => []],
                ['id' => 'node:b', 'type' => 'service', 'label' => 'B', 'x' => 50, 'y' => 60, 'meta' => []],
            ],
            'edges' => [
                ['id' => 'auto:node:a-->node:b:calls', 'from' => 'node:a', 'to' => 'node:b', 'kind' => 'calls', 'label' => 'calls', 'default_label' => 'calls', 'manual' => false],
            ],
            'summary' => [],
        ], $loaded);

        $nodeA = collect($merged['nodes'])->firstWhere('id', 'node:a');
        $nodeB = collect($merged['nodes'])->firstWhere('id', 'node:b');
        $erp = collect($merged['nodes'])->firstWhere('id', 'datastore:manual:erp');
        $autoEdge = collect($merged['edges'])->firstWhere('id', 'auto:node:a-->node:b:calls');
        $manualEdge = collect($merged['edges'])->firstWhere('id', 'manual:1');

        expect($nodeA['x'])->toBe(300.0)->and($nodeA['y'])->toBe(450.0)
            ->and($nodeB['x'])->toBe(50)->and($nodeB['y'])->toBe(60)
            ->and($erp)->not->toBeNull()
            ->and($autoEdge['label'])->toBe('invokes')
            ->and($manualEdge['label'])->toBe('syncs ERP')
            ->and($merged['viewport']['zoom'])->toBe(0.85);
    } finally {
        $fs->deleteDirectory($tmpDir);
    }
});

test('DesignMapScaffolder creates standalone services and repositories and rejects invalid names', function (): void {
    $fs = new Filesystem;
    $tmpApp = storage_path('framework/testing/design-map-scaf-'.uniqid());
    $fs->ensureDirectoryExists($tmpApp);

    try {
        $scaffolder = new DesignMapScaffolder($fs, $tmpApp);

        $svc = $scaffolder->create('service', ['name' => 'Billing/Invoice']);
        expect($svc['created'])->toBeTrue()
            ->and($fs->exists($tmpApp.'/Services/Billing/InvoiceService.php'))->toBeTrue();

        $repoElo = $scaffolder->create('repository', ['name' => 'Billing/Invoice', 'driver' => 'eloquent', 'connection' => 'legacy_db']);
        expect($repoElo['created'])->toBeTrue()
            ->and($fs->exists($tmpApp.'/Contracts/Repositories/Billing/InvoiceRepositoryInterface.php'))->toBeTrue()
            ->and($fs->get($tmpApp.'/Repositories/Billing/EloquentInvoiceRepository.php'))->toContain("DB::connection('legacy_db')");

        $repoSess = $scaffolder->create('repository', ['name' => 'Cart', 'driver' => 'session']);
        expect($fs->get($tmpApp.'/Repositories/SessionCartRepository.php'))->toContain('session()->get');

        $repoMem = $scaffolder->create('repository', ['name' => 'Cache', 'driver' => 'memory']);
        expect($fs->get($tmpApp.'/Repositories/InMemoryCacheRepository.php'))->toContain('private array $items = []');

        expect(fn () => $scaffolder->create('service', ['name' => '../Escape']))->toThrow(InvalidArgumentException::class);

        $targets = $scaffolder->availableExtendTargets();
        expect(array_column($targets, 'id'))->toContain('user');
        expect(fn () => $scaffolder->create('extend', ['target' => '../bad']))->toThrow(InvalidArgumentException::class);
    } finally {
        $fs->deleteDirectory($tmpApp);
    }
});

test('DesignMapScanner discovers vendor classes, folder metadata, testing flags, and extends edges', function (): void {
    $fs = new Filesystem;
    $tmpApp = storage_path('framework/testing/design-map-app-'.uniqid());
    $tmpVendor = storage_path('framework/testing/design-map-vendor-'.uniqid());

    $fs->ensureDirectoryExists($tmpApp.'/UI/Screens/Testing');
    $fs->ensureDirectoryExists($tmpApp.'/Services/Account');
    $fs->ensureDirectoryExists($tmpVendor.'/Services/Auth');
    $fs->ensureDirectoryExists($tmpVendor.'/Screens/Admin');

    $fs->put($tmpVendor.'/Services/Auth/BaseAuthService.php', <<<'PHP'
<?php
namespace Idei\Usim\Services\Auth;
class BaseAuthService {
    public function verify(): bool { return true; }
}
PHP);

    $fs->put($tmpVendor.'/Screens/Admin/UsersManager.php', <<<'PHP'
<?php
namespace Idei\Usim\Screens\Admin;
use Idei\Usim\Screen;
class UsersManager extends Screen {}
PHP);

    $fs->put($tmpApp.'/Services/Account/CustomAuthService.php', <<<'PHP'
<?php
namespace App\Services\Account;
use Idei\Usim\Services\Auth\BaseAuthService;
class CustomAuthService extends BaseAuthService {}
PHP);

    $fs->put($tmpApp.'/UI/Screens/Testing/SandboxScreen.php', <<<'PHP'
<?php
namespace App\UI\Screens\Testing;
use Idei\Usim\Screen;
class SandboxScreen extends Screen {}
PHP);

    try {
        $scanner = new DesignMapScanner($fs, $tmpApp, null, $tmpVendor);
        $graph = $scanner->scan();
        $nodes = collect($graph['nodes']);

        $vendorSvc = $nodes->firstWhere('id', 'service:Idei\\Usim\\Services\\Auth\\BaseAuthService');
        $vendorScr = $nodes->firstWhere('id', 'screen:Idei\\Usim\\Screens\\Admin\\UsersManager');
        $appSvc = $nodes->firstWhere('id', 'service:App\\Services\\Account\\CustomAuthService');
        $testScr = $nodes->firstWhere('id', 'screen:App\\UI\\Screens\\Testing\\SandboxScreen');

        expect($vendorSvc['origin'])->toBe('vendor')
            ->and($vendorSvc['folder'])->toBe('Auth')
            ->and($vendorSvc['group_id'])->toBe('group:vendor:service:Auth')
            ->and($vendorSvc['meta']['read_only'])->toBeTrue()
            ->and($vendorScr['meta']['editable'])->toBeFalse()
            ->and($appSvc['origin'])->toBe('app')
            ->and($appSvc['folder'])->toBe('Account')
            ->and($testScr['is_testing'])->toBeTrue()
            ->and($graph['summary']['vendor'])->toBe(2)
            ->and($graph['summary']['testing'])->toBe(1);

        $edges = collect($graph['edges']);
        expect($edges->contains(fn ($e) => $e['from'] === $appSvc['id'] && $e['to'] === $vendorSvc['id'] && $e['kind'] === 'extends'))->toBeTrue();
    } finally {
        $fs->deleteDirectory($tmpApp);
        $fs->deleteDirectory($tmpVendor);
    }
});

test('DesignMapStore persists and reloads view preferences and UML group state', function (): void {
    $fs = new Filesystem;
    $tmpDir = storage_path('framework/testing/design-map-view-'.uniqid());
    $mapPath = $tmpDir.'/usim-map.yaml';

    try {
        $store = new DesignMapStore($fs, $mapPath);
        $store->save([
            'viewport' => ['x' => 10, 'y' => 20, 'zoom' => 0.75],
            'view' => [
                'vendor_mode' => 'hidden',
                'group_by_folder' => false,
                'show_testing' => true,
                'spotlight' => false,
            ],
            'groups' => [
                'group:app:screen:Demo' => ['collapsed' => false, 'x' => 100, 'y' => 200],
            ],
            'nodes' => [],
            'edge_labels' => [],
            'manual_edges' => [],
            'manual_stores' => [],
        ]);

        $loaded = $store->load();
        expect($loaded['view'])->toBe([
            'vendor_mode' => 'hidden',
            'group_by_folder' => false,
            'show_testing' => true,
            'spotlight' => false,
        ])->and($loaded['groups']['group:app:screen:Demo'])->toBe([
            'collapsed' => false,
            'x' => 100.0,
            'y' => 200.0,
        ]);
    } finally {
        $fs->deleteDirectory($tmpDir);
    }
});

test('DesignMapScanner only classifies classes that inherit from Screen as screen nodes', function (): void {
    $fs = new Filesystem;
    $tmpApp = storage_path('framework/testing/design-map-screens-only-'.uniqid());
    $fs->ensureDirectoryExists($tmpApp.'/UI/Screens/Demo/TableModels');

    $fs->put($tmpApp.'/UI/Screens/Demo/CalendarHelper.php', <<<'PHP'
<?php
namespace App\UI\Screens\Demo;
class CalendarHelper {
    public static function getMonthEvents(int $year, int $month): array { return []; }
}
PHP);

    $fs->put($tmpApp.'/UI/Screens/Demo/TableModels/MovieTableModel.php', <<<'PHP'
<?php
namespace App\UI\Screens\Demo\TableModels;
use Idei\Usim\DataTable\AbstractTableModel;
class MovieTableModel extends AbstractTableModel {}
PHP);

    $fs->put($tmpApp.'/UI/Screens/Demo/AbstractDemoScreen.php', <<<'PHP'
<?php
namespace App\UI\Screens\Demo;
use Idei\Usim\Screen;
abstract class AbstractDemoScreen extends Screen {}
PHP);

    $fs->put($tmpApp.'/UI/Screens/Demo/ValidDemoScreen.php', <<<'PHP'
<?php
namespace App\UI\Screens\Demo;
class ValidDemoScreen extends AbstractDemoScreen {}
PHP);

    try {
        $scanner = new DesignMapScanner($fs, $tmpApp);
        $graph = $scanner->scan();
        $nodeIds = array_column($graph['nodes'], 'id');

        expect($nodeIds)->toContain('screen:App\\UI\\Screens\\Demo\\ValidDemoScreen')
            ->and($nodeIds)->not->toContain('screen:App\\UI\\Screens\\Demo\\CalendarHelper')
            ->and($nodeIds)->not->toContain('screen:App\\UI\\Screens\\Demo\\TableModels\\MovieTableModel')
            ->and($nodeIds)->not->toContain('screen:App\\UI\\Screens\\Demo\\AbstractDemoScreen');
    } finally {
        $fs->deleteDirectory($tmpApp);
    }

    // Real workspace scan must also exclude helper classes and TableModels from Screens
    $realScanner = new DesignMapScanner;
    $realGraph = $realScanner->scan();
    $realNodeIds = array_column($realGraph['nodes'], 'id');

    expect($realNodeIds)->not->toContain('screen:App\\UI\\Screens\\Demo\\CalendarioAcadémico')
        ->and($realNodeIds)->not->toContain('screen:App\\UI\\Screens\\Demo\\TableModels\\MovieTableModel');
});

test('DesignMapScanner resolves clean relative_path when appPath is a symlink', function (): void {
    $fs = new Filesystem;
    $suffix = uniqid();
    $realAppDir = storage_path('framework/testing/design-map-real-'.$suffix);
    $symlinkAppDir = storage_path('framework/testing/design-map-link-'.$suffix);
    $fs->ensureDirectoryExists($realAppDir.'/UI/Screens/Catalog');

    $fs->put($realAppDir.'/UI/Screens/Catalog/SymlinkMapScreen.php', <<<'PHP'
<?php
namespace App\UI\Screens\Catalog;
use Idei\Usim\Screen;
class SymlinkMapScreen extends Screen {}
PHP);

    if (! @symlink($realAppDir, $symlinkAppDir)) {
        $fs->deleteDirectory($realAppDir);
        $this->markTestSkipped('Symlinks are not supported on this filesystem.');
    }

    try {
        $scanner = new DesignMapScanner($fs, $symlinkAppDir);
        $graph = $scanner->scan();
        $node = null;
        foreach ($graph['nodes'] as $candidate) {
            if ($candidate['id'] === 'screen:App\\UI\\Screens\\Catalog\\SymlinkMapScreen') {
                $node = $candidate;
                break;
            }
        }

        expect($node)->not->toBeNull()
            ->and($node['folder'] ?? null)->toBe('Catalog')
            ->and($node['group_id'] ?? null)->toBe('group:app:screen:Catalog')
            ->and($node['subtitle'] ?? null)->toBe('UI/Screens/Catalog')
            ->and($node['relative_file'] ?? null)->toBe('storage/framework/testing/design-map-real-'.$suffix.'/UI/Screens/Catalog/SymlinkMapScreen.php');
    } finally {
        if (is_link($symlinkAppDir)) {
            @unlink($symlinkAppDir);
        }
        $fs->deleteDirectory($realAppDir);
    }
});

test('DesignMapStore defaults vendor_mode to hidden when usim-map.yaml does not exist', function (): void {
    $fs = new Filesystem;
    $store = new DesignMapStore($fs, storage_path('framework/testing/nonexistent-map-'.uniqid().'.yaml'));
    $loaded = $store->load();

    expect($loaded['view']['vendor_mode'])->toBe('hidden');
});

test('DesignMapScanner excludes vendor DTOs from scanned graph', function (): void {
    $fs = new Filesystem;
    $tmpApp = storage_path('framework/testing/design-map-vdto-app-'.uniqid());
    $tmpVendor = storage_path('framework/testing/design-map-vdto-vendor-'.uniqid());

    $fs->ensureDirectoryExists($tmpApp.'/DTOs/Editorial');
    $fs->ensureDirectoryExists($tmpVendor.'/DTOs');
    $fs->ensureDirectoryExists($tmpVendor.'/Services/Auth');

    $fs->put($tmpApp.'/DTOs/Editorial/ArticleDTO.php', <<<'PHP'
<?php
namespace App\DTOs\Editorial;
class ArticleDTO {}
PHP);

    $fs->put($tmpVendor.'/DTOs/CardPageResult.php', <<<'PHP'
<?php
namespace Idei\Usim\DTOs;
class CardPageResult {}
PHP);

    $fs->put($tmpVendor.'/Services/Auth/LoginService.php', <<<'PHP'
<?php
namespace Idei\Usim\Services\Auth;
use Idei\Usim\DTOs\CardPageResult;
class LoginService {
    public function list(): ?CardPageResult { return null; }
}
PHP);

    try {
        $scanner = new DesignMapScanner($fs, $tmpApp, null, $tmpVendor);
        $graph = $scanner->scan();
        $nodeIds = array_column($graph['nodes'], 'id');

        expect($nodeIds)->toContain('dto:App\\DTOs\\Editorial\\ArticleDTO')
            ->and($nodeIds)->not->toContain('dto:Idei\\Usim\\DTOs\\CardPageResult');
    } finally {
        $fs->deleteDirectory($tmpApp);
        $fs->deleteDirectory($tmpVendor);
    }

    // Real workspace scan must also exclude Idei\Usim\DTOs\* nodes
    $realGraph = (new DesignMapScanner)->scan();
    $vendorDtoIds = array_filter(
        array_column($realGraph['nodes'], 'id'),
        static fn (string $id): bool => str_starts_with($id, 'dto:Idei\\Usim\\DTOs\\'),
    );
    expect($vendorDtoIds)->toBe([]);
});

test('DesignMapScanner marks synthetic datastores and virtual config provider as vendor_only when unused by app code', function (): void {
    $fs = new Filesystem;
    $tmpApp = storage_path('framework/testing/design-map-synth-app-'.uniqid());
    $tmpVendor = storage_path('framework/testing/design-map-synth-vendor-'.uniqid());

    $fs->ensureDirectoryExists($tmpApp.'/Repositories/Editorial');
    $fs->ensureDirectoryExists($tmpVendor.'/Persistence/Eloquent');

    $fs->put($tmpApp.'/Repositories/Editorial/JsonArticleRepository.php', <<<'PHP'
<?php
namespace App\Repositories\Editorial;
use Illuminate\Support\Facades\Storage;
class JsonArticleRepository {
    public function read(): string { return (string) Storage::disk('local')->get('articles.json'); }
}
PHP);

    $fs->put($tmpVendor.'/Persistence/Eloquent/EloquentUserRepository.php', <<<'PHP'
<?php
namespace Idei\Usim\Persistence\Eloquent;
class EloquentUserRepository {
    public function find(): void {}
}
PHP);

    try {
        $scanner = new DesignMapScanner($fs, $tmpApp, null, $tmpVendor);
        $graph = $scanner->scan();
        $nodes = collect($graph['nodes']);

        $fileStore = $nodes->firstWhere('id', 'datastore:store:files');
        expect($fileStore)->not->toBeNull()
            ->and($fileStore['meta']['synthetic'] ?? null)->toBeTrue()
            ->and($fileStore['meta']['vendor_only'] ?? null)->toBeFalse();
    } finally {
        $fs->deleteDirectory($tmpApp);
        $fs->deleteDirectory($tmpVendor);
    }

    // Real scan also annotates synthetic metadata cleanly on built-in nodes
    $realNodes = collect((new DesignMapScanner)->scan()['nodes']);
    $usimProvider = $realNodes->firstWhere('id', 'provider:usim_repositories');
    $defaultDb = $realNodes->firstWhere('id', 'datastore:db:default');
    expect($usimProvider)->not->toBeNull()
        ->and($usimProvider['meta']['synthetic'] ?? null)->toBeTrue()
        ->and($usimProvider['meta']['vendor_only'] ?? null)->toBeBool();
    expect($defaultDb)->not->toBeNull()
        ->and($defaultDb['meta']['synthetic'] ?? null)->toBeTrue()
        ->and($defaultDb['meta']['vendor_only'] ?? null)->toBeBool();
});

test('DesignMapStore persists, normalizes, and merges edge_ports onto auto and manual edges', function (): void {
    $fs = new Filesystem;
    $tmpDir = storage_path('framework/testing/design-map-ports-'.uniqid());
    $mapPath = $tmpDir.'/usim-map.yaml';

    try {
        $store = new DesignMapStore($fs, $mapPath);
        $store->save([
            'viewport' => ['x' => 10, 'y' => 20, 'zoom' => 1.0],
            'nodes' => [],
            'edge_labels' => [],
            'edge_ports' => [
                'auto:a-->b:calls' => ['source_port' => 'bottom-2', 'target_port' => 'top-1'],
                'manual:1' => ['source_port' => 'right-2', 'target_port' => 'invalid-port'],
                'bad:edge' => ['source_port' => 'center', 'target_port' => 'nope'],
            ],
            'manual_edges' => [
                ['id' => 'manual:1', 'from' => 'node:a', 'to' => 'node:b', 'label' => 'syncs', 'kind' => 'manual'],
            ],
            'manual_stores' => [],
        ]);

        $loaded = $store->load();
        expect($loaded['edge_ports'])->toBe([
            'auto:a-->b:calls' => ['source_port' => 'bottom-2', 'target_port' => 'top-1'],
            'manual:1' => ['source_port' => 'right-2'],
        ]);

        $merged = $store->mergeWithGraph([
            'nodes' => [
                ['id' => 'node:a', 'type' => 'screen', 'label' => 'A', 'x' => 0, 'y' => 0, 'meta' => []],
                ['id' => 'node:b', 'type' => 'service', 'label' => 'B', 'x' => 240, 'y' => 240, 'meta' => []],
            ],
            'edges' => [
                ['id' => 'auto:a-->b:calls', 'from' => 'node:a', 'to' => 'node:b', 'kind' => 'calls', 'label' => 'calls', 'default_label' => 'calls', 'manual' => false],
            ],
            'summary' => [],
        ], $loaded);

        $autoEdge = collect($merged['edges'])->firstWhere('id', 'auto:a-->b:calls');
        $manualEdge = collect($merged['edges'])->firstWhere('id', 'manual:1');

        expect($autoEdge['source_port'])->toBe('bottom-2')
            ->and($autoEdge['target_port'])->toBe('top-1')
            ->and($manualEdge['source_port'])->toBe('right-2')
            ->and(isset($manualEdge['target_port']))->toBeFalse()
            ->and($merged['edge_ports'])->toBe($loaded['edge_ports']);
    } finally {
        $fs->deleteDirectory($tmpDir);
    }
});

test('DesignMapScanner discovers app Enums, cases, methods, and uses_enum edges while excluding vendor enums', function (): void {
    $fs = new Filesystem;
    $tmpApp = storage_path('framework/testing/design-map-enum-app-'.uniqid());
    $tmpVendor = storage_path('framework/testing/design-map-enum-vendor-'.uniqid());

    $fs->ensureDirectoryExists($tmpApp.'/Enums/Editorial');
    $fs->ensureDirectoryExists($tmpApp.'/DTOs/Editorial');
    $fs->ensureDirectoryExists($tmpApp.'/UI/Requests/Editorial');
    $fs->ensureDirectoryExists($tmpApp.'/UI/Screens/Editorial');
    $fs->ensureDirectoryExists($tmpVendor.'/Enums');

    $fs->put($tmpApp.'/Enums/Editorial/ArticleStatus.php', <<<'PHP'
<?php
declare(strict_types=1);
namespace App\Enums\Editorial;

enum ArticleStatus: string
{
    case DRAFT = 'draft';
    case PUBLISHED = 'published';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Borrador',
            self::PUBLISHED => 'Publicado',
        };
    }

    public static function options(): array
    {
        return [];
    }
}
PHP);

    $fs->put($tmpVendor.'/Enums/Style.php', <<<'PHP'
<?php
namespace Idei\Usim\Enums;
enum Style: string { case PRIMARY = 'primary'; }
PHP);

    $fs->put($tmpApp.'/DTOs/Editorial/ArticleDTO.php', <<<'PHP'
<?php
namespace App\DTOs\Editorial;
use App\Enums\Editorial\ArticleStatus;
use Idei\Usim\Attributes\Crud\CrudField;
class ArticleDTO {
    public function __construct(
        #[CrudField(type: 'enum', enum: ArticleStatus::class)]
        public ArticleStatus $status,
    ) {}
}
PHP);

    $fs->put($tmpApp.'/UI/Requests/Editorial/ArticleRequest.php', <<<'PHP'
<?php
namespace App\UI\Requests\Editorial;
use App\Enums\Editorial\ArticleStatus;
use Idei\Usim\Http\Requests\UIRequest;
use Illuminate\Validation\Rule;
class ArticleRequest extends UIRequest {
    public function rules(): array {
        return ['status' => ['required', Rule::enum(ArticleStatus::class)]];
    }
}
PHP);

    $fs->put($tmpApp.'/UI/Screens/Editorial/ArticleScreen.php', <<<'PHP'
<?php
namespace App\UI\Screens\Editorial;
use App\Enums\Editorial\ArticleStatus;
use Idei\Usim\Screen;
class ArticleScreen extends Screen {
    public function init(): void {
        $opts = ArticleStatus::options();
        $default = ArticleStatus::DRAFT;
    }
}
PHP);

    try {
        $scanner = new DesignMapScanner($fs, $tmpApp, null, $tmpVendor);
        $graph = $scanner->scan();
        $nodes = collect($graph['nodes']);
        $edges = collect($graph['edges']);

        $enumNode = $nodes->firstWhere('id', 'enum:App\\Enums\\Editorial\\ArticleStatus');
        expect($enumNode)->not->toBeNull()
            ->and($enumNode['type'])->toBe('enum')
            ->and($enumNode['folder'])->toBe('Editorial')
            ->and($enumNode['group_id'])->toBe('group:app:enum:Editorial')
            ->and($enumNode['subtitle'])->toBe('string · 2 case(s)')
            ->and($enumNode['meta']['backing_type'])->toBe('string')
            ->and(array_column($enumNode['meta']['cases'], 'name'))->toBe(['DRAFT', 'PUBLISHED'])
            ->and(array_column($enumNode['meta']['cases'], 'value'))->toBe(['draft', 'published'])
            ->and(array_column($enumNode['meta']['methods'], 'name'))->toContain('label', 'options');

        expect($nodes->firstWhere('id', 'enum:Idei\\Usim\\Enums\\Style'))->toBeNull();

        expect($edges->contains(fn ($e) => $e['from'] === 'dto:App\\DTOs\\Editorial\\ArticleDTO' && $e['to'] === 'enum:App\\Enums\\Editorial\\ArticleStatus' && $e['kind'] === 'uses_enum'))->toBeTrue();
        expect($edges->contains(fn ($e) => $e['from'] === 'request:App\\UI\\Requests\\Editorial\\ArticleRequest' && $e['to'] === 'enum:App\\Enums\\Editorial\\ArticleStatus' && $e['kind'] === 'uses_enum'))->toBeTrue();
        expect($edges->contains(fn ($e) => $e['from'] === 'screen:App\\UI\\Screens\\Editorial\\ArticleScreen' && $e['to'] === 'enum:App\\Enums\\Editorial\\ArticleStatus' && $e['kind'] === 'uses_enum'))->toBeTrue();
    } finally {
        $fs->deleteDirectory($tmpApp);
        $fs->deleteDirectory($tmpVendor);
    }
});

test('DesignMapScaffolder creates selection-ready string and int Enums and DesignMapStore persists folders', function (): void {
    $fs = new Filesystem;
    $tmpApp = storage_path('framework/testing/design-map-enum-scaf-'.uniqid());
    $tmpMap = $tmpApp.'/usim-map.yaml';
    $fs->ensureDirectoryExists($tmpApp);

    try {
        $scaffolder = new DesignMapScaffolder($fs, $tmpApp);

        $strEnum = $scaffolder->create('enum', [
            'name' => 'Editorial/ArticleStatus',
            'backing_type' => 'string',
            'cases' => [
                ['name' => 'DRAFT', 'value' => 'draft', 'label' => 'Borrador'],
                ['name' => 'REVIEW', 'value' => 'review', 'label' => 'En revisión'],
            ],
        ]);

        $strPath = $tmpApp.'/Enums/Editorial/ArticleStatus.php';
        expect($strEnum['created'])->toBeTrue()
            ->and($fs->exists($strPath))->toBeTrue();

        $code = $fs->get($strPath);
        expect($code)->toContain('namespace App\\Enums\\Editorial;')
            ->and($code)->toContain('enum ArticleStatus: string')
            ->and($code)->toContain("case DRAFT = 'draft';")
            ->and($code)->toContain("case REVIEW = 'review';")
            ->and($code)->toContain("self::DRAFT => 'Borrador',")
            ->and($code)->toContain("self::REVIEW => 'En revisión',")
            ->and($code)->toContain('public static function options(): array');

        $locator = new DesignCodeLocator($fs);
        expect($locator->locateClass($strPath))->not->toBeNull()
            ->and($locator->locateMethod($strPath, 'label'))->not->toBeNull()
            ->and($locator->locateMethod($strPath, 'options'))->not->toBeNull();

        $intEnum = $scaffolder->create('enum', [
            'name' => 'Priority',
            'backing_type' => 'int',
            'cases' => 'LOW=1:Baja,HIGH=3:Alta',
        ]);
        $intCode = $fs->get($tmpApp.'/Enums/Priority.php');
        expect($intEnum['created'])->toBeTrue()
            ->and($intCode)->toContain('enum Priority: int')
            ->and($intCode)->toContain('case LOW = 1;')
            ->and($intCode)->toContain('case HIGH = 3;')
            ->and($intCode)->toContain("self::LOW => 'Baja',");

        expect(fn () => $scaffolder->create('enum', [
            'name' => 'Priority',
            'backing_type' => 'float',
        ]))->toThrow(InvalidArgumentException::class);

        $store = new DesignMapStore($fs, $tmpMap);
        $store->save([
            'viewport' => ['x' => 0, 'y' => 0, 'zoom' => 1],
            'folders' => ['Sales/Orders', 'Catalog', 'catalog', '../Bad', 'Billing'],
            'nodes' => [],
            'edge_labels' => [],
            'manual_edges' => [],
            'manual_stores' => [],
        ]);
        $loaded = $store->load();
        expect($loaded['folders'])->toBe(['Billing', 'Catalog', 'Sales/Orders']);

        $merged = $store->mergeWithGraph(['nodes' => [], 'edges' => [], 'summary' => []], $loaded);
        expect($merged['folders'])->toBe(['Billing', 'Catalog', 'Sales/Orders']);
    } finally {
        $fs->deleteDirectory($tmpApp);
    }
});

test('DesignMapScanner extracts rich Model class metadata and relational Data Model (ERD) tables, FKs, and pivot relations', function (): void {
    $fs = new Filesystem;
    $tmpApp = storage_path('framework/testing/design-map-erd-'.uniqid());
    $fs->ensureDirectoryExists($tmpApp.'/Models/Catalog');
    $fs->ensureDirectoryExists($tmpApp.'/Services/Catalog');

    $fs->put($tmpApp.'/Models/Catalog/Category.php', <<<'PHP'
<?php
namespace App\Models\Catalog;
use Illuminate\Database\Eloquent\Model;
class Category extends Model {
    protected $table = 'categories';
    protected $fillable = ['code', 'name', 'active'];
    protected function casts(): array { return ['active' => 'boolean']; }
}
PHP);

    $fs->put($tmpApp.'/Models/Catalog/Tag.php', <<<'PHP'
<?php
namespace App\Models\Catalog;
use Illuminate\Database\Eloquent\Model;
class Tag extends Model {
    protected $table = 'tags';
    protected $fillable = ['slug', 'name'];
}
PHP);

    $fs->put($tmpApp.'/Models/Catalog/Product.php', <<<'PHP'
<?php
namespace App\Models\Catalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
class Product extends Model {
    protected $table = 'products';
    protected $fillable = ['sku', 'name', 'price', 'category_id'];
    protected function casts(): array { return ['price' => 'float']; }
    public function category(): BelongsTo { return $this->belongsTo(Category::class, 'category_id'); }
    public function tags(): BelongsToMany { return $this->belongsToMany(Tag::class, 'product_tag'); }
}
PHP);

    $fs->put($tmpApp.'/Services/Catalog/CategoryService.php', <<<'PHP'
<?php
namespace App\Services\Catalog;
class CategoryService {
    private string $secret = '';
    public function list(): array { return []; }
}
PHP);

    try {
        $scanner = new DesignMapScanner($fs, $tmpApp);
        $graph = $scanner->scan();

        // Rich model catalog for UML Class Diagram & CRUD relation picker
        $models = collect($graph['models']);
        $catModel = $models->firstWhere('ref', 'Catalog/Category');
        $prodModel = $models->firstWhere('ref', 'Catalog/Product');
        expect($catModel)->not->toBeNull()
            ->and($catModel['service_ref'])->toBe('Catalog/CategoryService')
            ->and($prodModel['fillable'])->toContain('sku', 'category_id')
            ->and($prodModel['casts'])->toBe(['price' => 'float'])
            ->and($prodModel['relations'])->toHaveCount(2);

        // Property visibility extracted for UML Class Diagram
        $catSvcNode = collect($graph['nodes'])->firstWhere('id', 'service:App\\Services\\Catalog\\CategoryService');
        expect($catSvcNode['meta']['properties'][0]['visibility'] ?? null)->toBe('private');

        // Data Model (ERD) tables + pivot + relations
        $tables = collect($graph['data_model']['tables']);
        $rels = collect($graph['data_model']['relations']);
        expect($tables->pluck('table')->all())->toContain('categories', 'products', 'tags', 'product_tag');

        $pivot = $tables->firstWhere('table', 'product_tag');
        expect($pivot['is_pivot'])->toBeTrue();

        $fkRel = $rels->firstWhere('from', 'table:products');
        expect($fkRel)->not->toBeNull()
            ->and($rels->contains(fn (array $r): bool => $r['from'] === 'table:products' && $r['to'] === 'table:categories' && $r['kind'] === 'many_to_one'))->toBeTrue()
            ->and($rels->contains(fn (array $r): bool => $r['kind'] === 'many_to_many' && $r['pivot_table'] === 'product_tag'))->toBeTrue();
    } finally {
        $fs->deleteDirectory($tmpApp);
    }

    // Real app scan also populates live DB tables (including users)
    $realGraph = (new DesignMapScanner)->scan();
    $realTables = collect($realGraph['data_model']['tables']);
    expect($realTables->firstWhere('table', 'users'))->not->toBeNull();
});
