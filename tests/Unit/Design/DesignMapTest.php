<?php

declare(strict_types=1);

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
