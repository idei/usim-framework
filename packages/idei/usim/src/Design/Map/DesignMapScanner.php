<?php

declare(strict_types=1);

namespace Idei\Usim\Design\Map;

use Idei\Usim\Design\DesignScreenCatalog;
use Idei\Usim\Screen;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\EnumCase;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Use_;
use PhpParser\Node\UnionType;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\Finder;

/**
 * Discovers the application's architectural layers (Screens, UIRequests, DTOs,
 * Services, Repositories, ServiceProviders, and multi-backend Data Stores)
 * and their relationships directly from PHP AST and configuration.
 */
final class DesignMapScanner
{
    /** @var array<string, float> */
    private const COLUMN_X = [
        'screen' => 60.0,
        'request' => 400.0,
        'dto' => 400.0,
        'enum' => 400.0,
        'service' => 740.0,
        'provider' => 1080.0,
        'repository' => 1420.0,
        'datastore' => 1760.0,
    ];

    private const ROW_STEP_Y = 130.0;

    private const START_Y = 80.0;

    /** @var list<string> */
    private const VENDOR_SUBDIRS = ['Screens', 'Services', 'Persistence', 'Models', 'Http/Requests'];

    /** @var array<string, array{interface: string, eloquent: string, file: string, memory: string}> */
    private const USIM_REPO_MAP = [
        'languages' => [
            'interface' => 'Idei\\Usim\\Contracts\\Repositories\\LanguageRepositoryInterface',
            'eloquent' => 'Idei\\Usim\\Persistence\\Eloquent\\EloquentLanguageRepository',
            'file' => 'Idei\\Usim\\Persistence\\File\\PhpFileLanguageRepository',
            'memory' => 'Idei\\Usim\\Persistence\\Memory\\InMemoryLanguageRepository',
        ],
        'translations' => [
            'interface' => 'Idei\\Usim\\Contracts\\Repositories\\TranslationRepositoryInterface',
            'eloquent' => 'Idei\\Usim\\Persistence\\Eloquent\\EloquentTranslationRepository',
            'file' => 'Idei\\Usim\\Persistence\\File\\PhpFileTranslationRepository',
            'memory' => 'Idei\\Usim\\Persistence\\Memory\\InMemoryTranslationRepository',
        ],
        'units' => [
            'interface' => 'Idei\\Usim\\Contracts\\Repositories\\UnitRepositoryInterface',
            'eloquent' => 'Idei\\Usim\\Persistence\\Eloquent\\EloquentUnitRepository',
            'file' => 'Idei\\Usim\\Persistence\\File\\PhpFileUnitRepository',
            'memory' => 'Idei\\Usim\\Persistence\\Memory\\InMemoryUnitRepository',
        ],
        'permissions' => [
            'interface' => 'Idei\\Usim\\Contracts\\Repositories\\PermissionRepositoryInterface',
            'eloquent' => 'Idei\\Usim\\Persistence\\Eloquent\\EloquentPermissionRepository',
            'file' => 'Idei\\Usim\\Persistence\\File\\PhpFilePermissionRepository',
            'memory' => 'Idei\\Usim\\Persistence\\Memory\\InMemoryPermissionRepository',
        ],
        'roles' => [
            'interface' => 'Idei\\Usim\\Contracts\\Repositories\\RoleRepositoryInterface',
            'eloquent' => 'Idei\\Usim\\Persistence\\Eloquent\\EloquentRoleRepository',
            'file' => 'Idei\\Usim\\Persistence\\File\\PhpFileRoleRepository',
            'memory' => 'Idei\\Usim\\Persistence\\Memory\\InMemoryRoleRepository',
        ],
        'users' => [
            'interface' => 'Idei\\Usim\\Contracts\\Repositories\\UserRepositoryInterface',
            'eloquent' => 'Idei\\Usim\\Persistence\\Eloquent\\EloquentUserRepository',
            'file' => 'Idei\\Usim\\Persistence\\File\\PhpFileUserRepository',
            'memory' => 'Idei\\Usim\\Persistence\\Memory\\InMemoryUserRepository',
        ],
        'invitations' => [
            'interface' => 'Idei\\Usim\\Contracts\\Repositories\\UserInvitationRepositoryInterface',
            'eloquent' => 'Idei\\Usim\\Persistence\\Eloquent\\EloquentUserInvitationRepository',
            'file' => 'Idei\\Usim\\Persistence\\File\\PhpFileUserInvitationRepository',
            'memory' => 'Idei\\Usim\\Persistence\\Memory\\InMemoryUserInvitationRepository',
        ],
        'unit_invitations' => [
            'interface' => 'Idei\\Usim\\Contracts\\Repositories\\UnitInvitationRepositoryInterface',
            'eloquent' => 'Idei\\Usim\\Persistence\\Eloquent\\EloquentUnitInvitationRepository',
            'file' => 'Idei\\Usim\\Persistence\\File\\PhpFileUnitInvitationRepository',
            'memory' => 'Idei\\Usim\\Persistence\\Memory\\InMemoryUnitInvitationRepository',
        ],
        'username_reservations' => [
            'interface' => 'Idei\\Usim\\Contracts\\Repositories\\UsernameReservationRepositoryInterface',
            'eloquent' => 'Idei\\Usim\\Persistence\\Eloquent\\EloquentUsernameReservationRepository',
            'file' => 'Idei\\Usim\\Persistence\\File\\PhpFileUsernameReservationRepository',
            'memory' => 'Idei\\Usim\\Persistence\\Memory\\InMemoryUsernameReservationRepository',
        ],
        'devices' => [
            'interface' => 'Idei\\Usim\\Contracts\\Repositories\\DeviceRepositoryInterface',
            'eloquent' => 'Idei\\Usim\\Persistence\\Eloquent\\EloquentDeviceRepository',
            'file' => 'Idei\\Usim\\Persistence\\File\\PhpFileDeviceRepository',
            'memory' => 'Idei\\Usim\\Persistence\\Memory\\InMemoryDeviceRepository',
        ],
        'jobs' => [
            'interface' => 'Idei\\Usim\\Contracts\\Repositories\\JobRepositoryInterface',
            'eloquent' => 'Idei\\Usim\\Persistence\\Eloquent\\EloquentJobRepository',
            'file' => 'Idei\\Usim\\Persistence\\File\\PhpFileJobRepository',
            'memory' => 'Idei\\Usim\\Persistence\\Memory\\InMemoryJobRepository',
        ],
    ];

    /** @var array<string, ?string> */
    private array $parsedExtendsMap = [];

    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem,
        private readonly ?string $appDir = null,
        private readonly ?DesignScreenCatalog $screenCatalog = null,
        private readonly ?string $vendorDir = null,
        private readonly DesignDataModelExtractor $dataModelExtractor = new DesignDataModelExtractor,
    ) {}

    /**
     * @return array{
     *     nodes: list<array<string, mixed>>,
     *     edges: list<array<string, mixed>>,
     *     models: list<array<string, mixed>>,
     *     data_model: array{tables: list<array<string, mixed>>, relations: list<array<string, mixed>>},
     *     summary: array<string, int>
     * }
     */
    public function scan(): array
    {
        $this->parsedExtendsMap = [];
        $baseDir = rtrim($this->appDir ?? app_path(), '/\\');
        if (! $this->filesystem->isDirectory($baseDir)) {
            return [
                'nodes' => [],
                'edges' => [],
                'models' => [],
                'data_model' => ['tables' => [], 'relations' => []],
                'summary' => [],
            ];
        }

        $parsedClasses = $this->parseAllClasses($baseDir, 'app');

        $resolvedVendorDir = $this->vendorDir !== null
            ? rtrim($this->vendorDir, '/\\')
            : ($this->appDir === null ? dirname(__DIR__, 2) : null);

        if ($resolvedVendorDir !== null && $this->filesystem->isDirectory($resolvedVendorDir)) {
            $vendorClasses = $this->parseAllClasses($resolvedVendorDir, 'vendor');
            foreach ($vendorClasses as $fqcn => $cls) {
                if (! isset($parsedClasses[$fqcn])) {
                    $parsedClasses[$fqcn] = $cls;
                }
            }
        }

        $screenCatalogMap = $this->loadScreenCatalogMap();

        /** @var array<string, array<string, mixed>> $nodesById */
        $nodesById = [];
        /** @var array<string, string> $interfaceToNodeId */
        $interfaceToNodeId = [];
        /** @var array<string, string> $fqcnToNodeId */
        $fqcnToNodeId = [];
        /** @var array<string, array{table: string, connection: string, model: string, file: string, relative_file: string, line: int, origin: string, relative_path: string, folder: string, extends: ?string, implements: list<string>, fillable: list<string>, casts: array<string, string>, properties: list<array{name: string, type: ?string, visibility: string, line: int}>, methods: list<array{name: string, visibility: string, params: string, return_type: ?string, line: int}>, relations: list<array{kind: string, method: string, target_fqcn: ?string, arg1: ?string, line: int}>}> $modelsByFqcn */
        $modelsByFqcn = [];
        /** @var array<string, array{fqcn: string, short_name: string, file: string, relative_file: string, line: int, origin: string, bindings: list<array{abstract: string, concrete: string, line: int}>}> $providers */
        $providers = [];

        $hasDefaultDb = false;
        $hasAppDefaultDb = false;
        /** @var list<string> $defaultTables */
        $defaultTables = [];
        /** @var array<string, list<string>> $secondaryConnections */
        $secondaryConnections = [];
        $hasFileStore = false;
        $hasAppFileStore = false;
        /** @var list<string> $fileStoreDetails */
        $fileStoreDetails = [];
        $hasSessionStore = false;
        $hasAppSessionStore = false;
        $hasMemoryStore = false;
        $hasAppMemoryStore = false;

        // Pass 1: Classify classes into nodes
        foreach ($parsedClasses as $cls) {
            $relPath = $cls['relative_path'];
            $fqcn = $cls['fqcn'];
            $origin = $cls['origin'];

            if ($this->isModelPath($relPath, $cls['extends'], $origin)) {
                $table = $this->extractStringPropertyDefault($cls['properties'], 'table')
                    ?? Str::snake(Str::pluralStudly($cls['short_name']));
                $conn = $this->extractStringPropertyDefault($cls['properties'], 'connection') ?? 'default';
                $modelSub = str_starts_with(str_replace('\\', '/', $relPath), 'Models/')
                    ? substr(str_replace('\\', '/', $relPath), strlen('Models/'))
                    : str_replace('\\', '/', $relPath);
                $modelDir = dirname($modelSub);
                $modelFolder = ($modelDir === '.' || $modelDir === '/' || $modelDir === '') ? '' : trim($modelDir, '/');

                $modelsByFqcn[$fqcn] = [
                    'table' => $table,
                    'connection' => $conn,
                    'model' => $cls['short_name'],
                    'file' => $cls['file'],
                    'relative_file' => $cls['relative_file'],
                    'line' => $cls['line'],
                    'origin' => $origin,
                    'relative_path' => $relPath,
                    'folder' => $modelFolder,
                    'extends' => $cls['extends'],
                    'implements' => $cls['implements'],
                    'fillable' => $cls['fillable'],
                    'casts' => $cls['casts'],
                    'properties' => array_map(
                        static fn (array $p): array => [
                            'name' => $p['name'],
                            'type' => $p['type'],
                            'visibility' => $p['visibility'],
                            'line' => $p['line'],
                        ],
                        $cls['properties'],
                    ),
                    'methods' => $cls['methods'],
                    'relations' => $cls['eloquent_relations'],
                ];

                if ($origin === 'app') {
                    if ($conn === 'default') {
                        $hasDefaultDb = true;
                        $hasAppDefaultDb = true;
                        $defaultTables[] = $table;
                    } else {
                        $secondaryConnections[$conn] ??= [];
                        $secondaryConnections[$conn][] = $table;
                    }
                }

                continue;
            }

            if ($this->isProviderPath($relPath, $cls['extends'], $origin)) {
                $providers[$fqcn] = [
                    'fqcn' => $fqcn,
                    'short_name' => $cls['short_name'],
                    'file' => $cls['file'],
                    'relative_file' => $cls['relative_file'],
                    'line' => $cls['line'],
                    'origin' => $origin,
                    'bindings' => $cls['bindings'],
                ];

                foreach ($cls['bindings'] as $binding) {
                    $abstractFqcn = $binding['abstract'];
                    $concreteFqcn = $binding['concrete'];
                    if (isset($parsedClasses[$concreteFqcn])) {
                        $interfaceToNodeId[$abstractFqcn] = $this->determineNodeId($parsedClasses[$concreteFqcn]);
                    }
                }

                $folder = $this->extractFolder($relPath, 'provider', $origin);
                $groupId = $folder !== '' ? "group:{$origin}:provider:{$folder}" : null;
                $isTesting = $this->isTestingFolder($folder);

                $nodeId = "provider:{$fqcn}";
                $fqcnToNodeId[$fqcn] = $nodeId;
                $nodesById[$nodeId] = [
                    'id' => $nodeId,
                    'type' => 'provider',
                    'label' => $cls['short_name'],
                    'subtitle' => count($cls['bindings']).' binding(s)',
                    'file' => $cls['file'],
                    'relative_file' => $cls['relative_file'],
                    'line' => $cls['line'],
                    'origin' => $origin,
                    'folder' => $folder,
                    'group_id' => $groupId,
                    'is_testing' => $isTesting,
                    'x' => 0.0,
                    'y' => 0.0,
                    'meta' => [
                        'fqcn' => $fqcn,
                        'origin' => $origin,
                        'read_only' => $origin === 'vendor',
                        'bindings' => $cls['bindings'],
                        'methods' => $cls['methods'],
                    ],
                ];

                continue;
            }

            $nodeType = $this->classifyNodeType($relPath, $cls['extends'], $origin, $fqcn, $cls['is_enum']);
            if ($nodeType === null) {
                continue;
            }

            $folder = $this->extractFolder($relPath, $nodeType, $origin);
            $groupId = $folder !== '' ? "group:{$origin}:{$nodeType}:{$folder}" : null;
            $isTesting = $this->isTestingFolder($folder);

            $nodeId = "{$nodeType}:{$fqcn}";
            $fqcnToNodeId[$fqcn] = $nodeId;
            foreach ($cls['implements'] as $iface) {
                if ($origin === 'app' || ! isset($interfaceToNodeId[$iface])) {
                    $interfaceToNodeId[$iface] ??= $nodeId;
                }
            }

            $meta = [
                'fqcn' => $fqcn,
                'origin' => $origin,
                'read_only' => $origin === 'vendor',
                'extends' => $cls['extends'],
                'implements' => $cls['implements'],
                'methods' => $cls['methods'],
                'properties' => array_map(
                    static fn (array $p): array => [
                        'name' => $p['name'],
                        'type' => $p['type'],
                        'visibility' => $p['visibility'],
                        'line' => $p['line'],
                    ],
                    $cls['properties'],
                ),
            ];

            $subtitle = $this->buildSubtitle($nodeType, $cls);

            if ($nodeType === 'screen') {
                $cat = $screenCatalogMap[strtolower($fqcn)] ?? null;
                $meta['has_layout'] = $cat !== null;
                $meta['screen_id'] = $cat['id'] ?? null;
                $meta['slug'] = $cat['slug'] ?? null;
                $meta['layout_path'] = $cat['layout_path'] ?? null;
                $meta['request_class'] = $cat['request_class'] ?? null;
                $meta['editable'] = $origin === 'vendor' ? false : ($cat['editable'] ?? true);
                if ($cat !== null) {
                    $subtitle = $cat['slug'];
                }
            } elseif ($nodeType === 'request') {
                $meta['rules'] = $cls['rule_keys'];
                if ($cls['rule_keys'] !== []) {
                    $subtitle = count($cls['rule_keys']).' rule(s)';
                }
            } elseif ($nodeType === 'dto') {
                $subtitle = count($cls['properties']).' field(s)';
            } elseif ($nodeType === 'enum') {
                $meta['backing_type'] = $cls['backing_type'];
                $meta['cases'] = $cls['enum_cases'];
                $caseCount = count($cls['enum_cases']);
                $backingLabel = $cls['backing_type'] ?? 'unit';
                $subtitle = "{$backingLabel} · {$caseCount} case(s)";
            } elseif ($nodeType === 'repository') {
                $meta['drivers'] = $this->detectRepositoryDrivers($cls);
                $meta['connections'] = $cls['db_connections'];
                $meta['storage_disks'] = $cls['storage_disks'];
                if ($meta['drivers'] !== []) {
                    $subtitle = implode(', ', $meta['drivers']);
                }
                if ($origin === 'app') {
                    if (in_array('eloquent', $meta['drivers'], true)) {
                        $hasDefaultDb = true;
                        $hasAppDefaultDb = true;
                    }
                    if (in_array('file', $meta['drivers'], true)) {
                        $hasFileStore = true;
                        $hasAppFileStore = true;
                    }
                    if (in_array('session', $meta['drivers'], true)) {
                        $hasSessionStore = true;
                        $hasAppSessionStore = true;
                    }
                    if (in_array('memory', $meta['drivers'], true)) {
                        $hasMemoryStore = true;
                        $hasAppMemoryStore = true;
                    }
                }
            }

            if ($origin === 'app') {
                foreach ($cls['db_connections'] as $conn) {
                    if ($conn === 'default') {
                        $hasDefaultDb = true;
                        $hasAppDefaultDb = true;
                    } else {
                        $secondaryConnections[$conn] ??= [];
                    }
                }
                if ($cls['uses_db_default']) {
                    $hasDefaultDb = true;
                    $hasAppDefaultDb = true;
                }
                if ($cls['storage_disks'] !== [] || $cls['uses_file_io']) {
                    $hasFileStore = true;
                    $hasAppFileStore = true;
                    foreach ($cls['storage_disks'] as $disk) {
                        $fileStoreDetails[] = "disk:{$disk}";
                    }
                }
                if ($cls['uses_session']) {
                    $hasSessionStore = true;
                    $hasAppSessionStore = true;
                }
            }

            $nodesById[$nodeId] = [
                'id' => $nodeId,
                'type' => $nodeType,
                'label' => $cls['short_name'],
                'subtitle' => $subtitle,
                'file' => $cls['file'],
                'relative_file' => $cls['relative_file'],
                'line' => $cls['line'],
                'origin' => $origin,
                'folder' => $folder,
                'group_id' => $groupId,
                'is_testing' => $isTesting,
                'x' => 0.0,
                'y' => 0.0,
                'meta' => $meta,
            ];
        }

        // Cross-link app overrides with vendor counterparts sharing (type, folder, short_name)
        /** @var array<string, string> $vendorBySignature */
        $vendorBySignature = [];
        foreach ($nodesById as $nid => $node) {
            if (($node['origin'] ?? 'app') === 'vendor') {
                $t = is_string($node['type'] ?? null) ? $node['type'] : '';
                $f = is_string($node['folder'] ?? null) ? $node['folder'] : '';
                $l = is_string($node['label'] ?? null) ? $node['label'] : '';
                $vendorBySignature[strtolower("{$t}|{$f}|{$l}")] = $nid;
            }
        }
        foreach ($nodesById as $nid => &$node) {
            if (($node['origin'] ?? 'app') !== 'app') {
                continue;
            }
            $t = is_string($node['type'] ?? null) ? $node['type'] : '';
            $f = is_string($node['folder'] ?? null) ? $node['folder'] : '';
            $l = is_string($node['label'] ?? null) ? $node['label'] : '';
            $sig = strtolower("{$t}|{$f}|{$l}");
            if (isset($vendorBySignature[$sig])) {
                $vId = $vendorBySignature[$sig];
                $nodeMeta = is_array($node['meta'] ?? null) ? $node['meta'] : [];
                $nodeMeta['vendor_counterpart'] = $vId;
                $node['meta'] = $nodeMeta;

                if (isset($nodesById[$vId])) {
                    $vMeta = is_array($nodesById[$vId]['meta'] ?? null) ? $nodesById[$vId]['meta'] : [];
                    $vMeta['overridden_by'] = $nid;
                    $nodesById[$vId]['meta'] = $vMeta;
                }
            }
        }
        unset($node);

        // Virtual USIM persistence config provider node (only when scanning the real app dir)
        $usimRepoBindings = [];
        $usimRepoHasAppTarget = false;
        /** @var list<array{key: string, driver: string, concrete_node_id: string}> $activeUsimRepoLinks */
        $activeUsimRepoLinks = [];
        if ($this->appDir === null) {
            $rawRepos = config('usim.repositories', []);
            if (is_array($rawRepos)) {
                foreach ($rawRepos as $repoKey => $driver) {
                    if (! is_string($repoKey) || ! is_string($driver)) {
                        continue;
                    }
                    $normalizedDriver = strtolower(trim($driver));
                    $usimRepoBindings[] = [
                        'abstract' => $repoKey,
                        'concrete' => $normalizedDriver,
                        'line' => 0,
                    ];

                    $concreteOrigin = 'vendor';
                    $mapEntry = self::USIM_REPO_MAP[$repoKey] ?? null;
                    if ($mapEntry !== null) {
                        $driverKey = $normalizedDriver === 'php' ? 'file' : $normalizedDriver;
                        $concreteFqcn = $mapEntry[$driverKey] ?? (class_exists($driver) ? ltrim($driver, '\\') : null);
                        if (is_string($concreteFqcn) && isset($fqcnToNodeId[$concreteFqcn])) {
                            $concreteNodeId = $fqcnToNodeId[$concreteFqcn];
                            $concreteOrigin = is_string($nodesById[$concreteNodeId]['origin'] ?? null)
                                ? $nodesById[$concreteNodeId]['origin']
                                : 'vendor';
                            if ($concreteOrigin === 'app') {
                                $usimRepoHasAppTarget = true;
                            }
                            $interfaceToNodeId[$mapEntry['interface']] = $concreteNodeId;
                            $activeUsimRepoLinks[] = [
                                'key' => $repoKey,
                                'driver' => $normalizedDriver,
                                'concrete_node_id' => $concreteNodeId,
                            ];
                        }
                    }

                    if ($normalizedDriver === 'eloquent') {
                        $hasDefaultDb = true;
                        if ($concreteOrigin === 'app') {
                            $hasAppDefaultDb = true;
                        }
                    } elseif ($normalizedDriver === 'file' || $normalizedDriver === 'php') {
                        $hasFileStore = true;
                        $fileStoreDetails[] = "usim:{$repoKey}";
                        if ($concreteOrigin === 'app') {
                            $hasAppFileStore = true;
                        }
                    } elseif ($normalizedDriver === 'session') {
                        $hasSessionStore = true;
                        if ($concreteOrigin === 'app') {
                            $hasAppSessionStore = true;
                        }
                    } elseif ($normalizedDriver === 'memory') {
                        $hasMemoryStore = true;
                        if ($concreteOrigin === 'app') {
                            $hasAppMemoryStore = true;
                        }
                    }
                }
            }
        }

        if ($usimRepoBindings !== []) {
            $configFile = config_path('usim.php');
            $nodesById['provider:usim_repositories'] = [
                'id' => 'provider:usim_repositories',
                'type' => 'provider',
                'label' => 'USIM Persistence Config',
                'subtitle' => 'config/usim.php',
                'file' => $this->filesystem->exists($configFile) ? $configFile : '',
                'relative_file' => 'config/usim.php',
                'line' => 1,
                'origin' => 'app',
                'folder' => '',
                'group_id' => null,
                'is_testing' => false,
                'x' => 0.0,
                'y' => 0.0,
                'meta' => [
                    'virtual' => true,
                    'synthetic' => true,
                    'vendor_only' => ! $usimRepoHasAppTarget,
                    'origin' => 'app',
                    'read_only' => false,
                    'bindings' => $usimRepoBindings,
                    'methods' => [],
                ],
            ];
        }

        // Emit Data Store nodes
        if ($hasDefaultDb) {
            $defaultConnName = config('database.default', 'sqlite');
            $connName = is_string($defaultConnName) ? $defaultConnName : 'sqlite';
            $driverCfg = config("database.connections.{$connName}.driver", $connName);
            $driver = is_string($driverCfg) ? $driverCfg : $connName;

            $tables = array_values(array_unique($defaultTables));
            if ($this->appDir === null) {
                try {
                    /** @var list<string> $liveTables */
                    $liveTables = Schema::getTableListing(schemaQualified: false);
                    foreach ($liveTables as $tbl) {
                        if (is_string($tbl) && $tbl !== '' && ! in_array($tbl, $tables, true)) {
                            $tables[] = $tbl;
                        }
                    }
                } catch (\Throwable) {
                    // DB may be offline in isolated contexts
                }
            }
            sort($tables);

            $nodesById['datastore:db:default'] = [
                'id' => 'datastore:db:default',
                'type' => 'datastore',
                'label' => "Database ({$driver})",
                'subtitle' => $connName.' · '.count($tables).' table(s)',
                'file' => config_path('database.php'),
                'relative_file' => 'config/database.php',
                'line' => 1,
                'origin' => 'app',
                'folder' => '',
                'group_id' => null,
                'is_testing' => false,
                'x' => 0.0,
                'y' => 0.0,
                'meta' => [
                    'synthetic' => true,
                    'vendor_only' => ! $hasAppDefaultDb,
                    'store_kind' => 'database',
                    'connection' => $connName,
                    'driver' => $driver,
                    'offline' => false,
                    'ephemeral' => false,
                    'tables' => $tables,
                    'models' => array_values(array_map(
                        static fn (array $m): string => "{$m['model']} ({$m['table']})",
                        array_filter($modelsByFqcn, static fn (array $m): bool => $m['connection'] === 'default'),
                    )),
                ],
            ];
        }

        $configuredConns = config('database.connections', []);
        $configuredConnKeys = is_array($configuredConns) ? array_keys($configuredConns) : [];

        foreach ($secondaryConnections as $connName => $connTables) {
            $isConfigured = in_array($connName, $configuredConnKeys, true);
            $driverCfg = $isConfigured ? config("database.connections.{$connName}.driver", $connName) : 'external';
            $driver = is_string($driverCfg) ? $driverCfg : 'external';
            $tables = array_values(array_unique($connTables));
            sort($tables);

            $id = "datastore:db:{$connName}";
            $nodesById[$id] = [
                'id' => $id,
                'type' => 'datastore',
                'label' => "Database: {$connName}",
                'subtitle' => $isConfigured ? $driver.' · '.count($tables).' table(s)' : 'offline / external',
                'file' => config_path('database.php'),
                'relative_file' => 'config/database.php',
                'line' => 1,
                'origin' => 'app',
                'folder' => '',
                'group_id' => null,
                'is_testing' => false,
                'x' => 0.0,
                'y' => 0.0,
                'meta' => [
                    'store_kind' => 'database',
                    'connection' => $connName,
                    'driver' => $driver,
                    'offline' => ! $isConfigured,
                    'ephemeral' => false,
                    'tables' => $tables,
                    'models' => array_values(array_map(
                        static fn (array $m): string => "{$m['model']} ({$m['table']})",
                        array_filter($modelsByFqcn, static fn (array $m): bool => $m['connection'] === $connName),
                    )),
                ],
            ];
        }

        if ($hasFileStore) {
            $details = array_values(array_unique($fileStoreDetails));
            sort($details);
            $nodesById['datastore:store:files'] = [
                'id' => 'datastore:store:files',
                'type' => 'datastore',
                'label' => 'File Storage (JSON/PHP)',
                'subtitle' => $details !== [] ? implode(', ', array_slice($details, 0, 2)) : 'storage/',
                'file' => '',
                'relative_file' => 'storage/',
                'line' => 1,
                'origin' => 'app',
                'folder' => '',
                'group_id' => null,
                'is_testing' => false,
                'x' => 0.0,
                'y' => 0.0,
                'meta' => [
                    'synthetic' => true,
                    'vendor_only' => ! $hasAppFileStore,
                    'store_kind' => 'file',
                    'driver' => 'file',
                    'offline' => false,
                    'ephemeral' => false,
                    'tables' => $details,
                ],
            ];
        }

        if ($hasSessionStore) {
            $sessionDriverCfg = config('session.driver', 'file');
            $sessionDriver = is_string($sessionDriverCfg) ? $sessionDriverCfg : 'file';
            $nodesById['datastore:store:session'] = [
                'id' => 'datastore:store:session',
                'type' => 'datastore',
                'label' => 'Session Store',
                'subtitle' => "driver: {$sessionDriver}",
                'file' => config_path('session.php'),
                'relative_file' => 'config/session.php',
                'line' => 1,
                'origin' => 'app',
                'folder' => '',
                'group_id' => null,
                'is_testing' => false,
                'x' => 0.0,
                'y' => 0.0,
                'meta' => [
                    'synthetic' => true,
                    'vendor_only' => ! $hasAppSessionStore,
                    'store_kind' => 'session',
                    'driver' => $sessionDriver,
                    'offline' => false,
                    'ephemeral' => false,
                    'tables' => [],
                ],
            ];
        }

        if ($hasMemoryStore) {
            $nodesById['datastore:store:memory'] = [
                'id' => 'datastore:store:memory',
                'type' => 'datastore',
                'label' => 'In-Memory Store',
                'subtitle' => 'ephemeral (non-persistent)',
                'file' => '',
                'relative_file' => 'memory',
                'line' => 1,
                'origin' => 'app',
                'folder' => '',
                'group_id' => null,
                'is_testing' => false,
                'x' => 0.0,
                'y' => 0.0,
                'meta' => [
                    'synthetic' => true,
                    'vendor_only' => ! $hasAppMemoryStore,
                    'store_kind' => 'memory',
                    'driver' => 'memory',
                    'offline' => false,
                    'ephemeral' => true,
                    'tables' => [],
                ],
            ];
        }

        // Pass 2: Detect edges
        /** @var array<string, array<string, mixed>> $edgesById */
        $edgesById = [];
        $addEdge = static function (string $from, string $to, string $kind, string $label) use (&$edgesById, &$nodesById): void {
            if ($from === $to || ! isset($nodesById[$from], $nodesById[$to])) {
                return;
            }
            $id = "auto:{$from}-->{$to}:{$kind}";
            if (! isset($edgesById[$id])) {
                $edgesById[$id] = [
                    'id' => $id,
                    'from' => $from,
                    'to' => $to,
                    'kind' => $kind,
                    'label' => $label,
                    'default_label' => $label,
                    'manual' => false,
                ];
            }
        };

        $resolveTargetNodeId = static function (string $fqcn) use ($fqcnToNodeId, $interfaceToNodeId): ?string {
            return $fqcnToNodeId[$fqcn] ?? $interfaceToNodeId[$fqcn] ?? null;
        };

        foreach ($parsedClasses as $cls) {
            $fromId = $fqcnToNodeId[$cls['fqcn']] ?? null;
            if ($fromId === null) {
                continue;
            }

            $fromType = is_string($nodesById[$fromId]['type'] ?? null) ? $nodesById[$fromId]['type'] : '';

            // Inheritance edge (`extends`)
            if ($cls['extends'] !== null) {
                $parentTargetId = $resolveTargetNodeId($cls['extends']);
                if ($parentTargetId !== null) {
                    $addEdge($fromId, $parentTargetId, 'extends', 'extends');
                }
            }

            // Constructor dependencies
            foreach ($cls['constructor_deps'] as $depFqcn) {
                $targetId = $resolveTargetNodeId($depFqcn);
                if ($targetId === null) {
                    continue;
                }
                $targetType = is_string($nodesById[$targetId]['type'] ?? null) ? $nodesById[$targetId]['type'] : '';
                if ($fromType === 'screen' && $targetType === 'service') {
                    $addEdge($fromId, $targetId, 'calls', 'calls');
                } elseif ($fromType === 'service' && $targetType === 'repository') {
                    $addEdge($fromId, $targetId, 'persists', 'persists via');
                } elseif ($targetType === 'dto') {
                    $addEdge($fromId, $targetId, 'uses_dto', 'uses DTO');
                } elseif ($targetType === 'enum') {
                    $addEdge($fromId, $targetId, 'uses_enum', 'uses Enum');
                } elseif ($fromType === 'screen' && $targetType === 'repository') {
                    $addEdge($fromId, $targetId, 'persists', 'persists via');
                } elseif ($fromType === 'service' && $targetType === 'service') {
                    $addEdge($fromId, $targetId, 'calls', 'uses');
                }
            }

            // Referenced classes (UIRequest, DTO, Screen navigation, Models)
            foreach ($cls['referenced_classes'] as $refFqcn) {
                if (isset($modelsByFqcn[$refFqcn])) {
                    $conn = $modelsByFqcn[$refFqcn]['connection'];
                    $storeId = $conn === 'default' ? 'datastore:db:default' : "datastore:db:{$conn}";
                    $addEdge($fromId, $storeId, 'queries', $modelsByFqcn[$refFqcn]['table']);

                    continue;
                }

                $targetId = $resolveTargetNodeId($refFqcn);
                if ($targetId === null) {
                    continue;
                }
                $targetType = is_string($nodesById[$targetId]['type'] ?? null) ? $nodesById[$targetId]['type'] : '';
                if ($fromType === 'screen' && $targetType === 'request') {
                    $addEdge($fromId, $targetId, 'validates', 'validates');
                } elseif ($targetType === 'dto') {
                    $addEdge($fromId, $targetId, 'uses_dto', 'uses DTO');
                } elseif ($targetType === 'enum') {
                    $addEdge($fromId, $targetId, 'uses_enum', 'uses Enum');
                } elseif ($fromType === 'screen' && $targetType === 'screen') {
                    $addEdge($fromId, $targetId, 'navigates', 'navigates');
                }
            }

            foreach ($cls['navigation_targets'] as $navTarget) {
                $targetId = $resolveTargetNodeId($navTarget['fqcn']);
                if ($targetId !== null) {
                    $addEdge($fromId, $targetId, $navTarget['kind'], $navTarget['kind']);
                }
            }

            // Direct data store links from repository / service
            if ($fromType === 'repository' || $fromType === 'service') {
                foreach ($cls['db_connections'] as $conn) {
                    $storeId = $conn === 'default' ? 'datastore:db:default' : "datastore:db:{$conn}";
                    $addEdge($fromId, $storeId, 'connection', $conn === 'default' ? 'eloquent' : $conn);
                }
                if ($fromType === 'repository') {
                    $nodeMeta = is_array($nodesById[$fromId]['meta'] ?? null) ? $nodesById[$fromId]['meta'] : [];
                    /** @var list<string> $drivers */
                    $drivers = is_array($nodeMeta['drivers'] ?? null) ? $nodeMeta['drivers'] : [];
                    if (in_array('eloquent', $drivers, true)) {
                        $addEdge($fromId, 'datastore:db:default', 'driver', 'eloquent');
                    }
                    if (in_array('file', $drivers, true)) {
                        $addEdge($fromId, 'datastore:store:files', 'driver', 'file/json');
                    }
                    if (in_array('session', $drivers, true)) {
                        $addEdge($fromId, 'datastore:store:session', 'driver', 'session');
                    }
                    if (in_array('memory', $drivers, true)) {
                        $addEdge($fromId, 'datastore:store:memory', 'driver', 'memory');
                    }
                }
                if ($cls['storage_disks'] !== [] || $cls['uses_file_io']) {
                    $addEdge($fromId, 'datastore:store:files', 'storage', 'files');
                }
                if ($cls['uses_session']) {
                    $addEdge($fromId, 'datastore:store:session', 'session', 'session');
                }
            }
        }

        // Provider bindings -> Services / Repositories
        foreach ($providers as $provider) {
            $fromId = "provider:{$provider['fqcn']}";
            foreach ($provider['bindings'] as $binding) {
                $targetId = $fqcnToNodeId[$binding['concrete']] ?? null;
                if ($targetId !== null) {
                    $addEdge($fromId, $targetId, 'binds', 'binds '.class_basename($binding['abstract']));
                }
            }
        }

        // Virtual USIM repository config -> active concrete repositories + Data Stores
        if (isset($nodesById['provider:usim_repositories'])) {
            foreach ($activeUsimRepoLinks as $link) {
                $addEdge('provider:usim_repositories', $link['concrete_node_id'], 'binds', "{$link['key']} · {$link['driver']}");
            }

            $driverCounts = [];
            foreach ($usimRepoBindings as $b) {
                $d = $b['concrete'] === 'php' ? 'file' : $b['concrete'];
                $driverCounts[$d] = ($driverCounts[$d] ?? 0) + 1;
            }
            $driverToStore = [
                'eloquent' => 'datastore:db:default',
                'file' => 'datastore:store:files',
                'session' => 'datastore:store:session',
                'memory' => 'datastore:store:memory',
            ];
            foreach ($driverCounts as $driver => $count) {
                $storeId = $driverToStore[$driver] ?? null;
                if ($storeId !== null) {
                    $addEdge('provider:usim_repositories', $storeId, 'configures', "{$count} repo(s) · {$driver}");
                }
            }
        }

        // Assign clean column-based initial 2D coordinates
        $nodes = array_values($nodesById);
        $this->assignDefaultCoordinates($nodes);

        $summary = [];
        $vendorCount = 0;
        $testingCount = 0;
        foreach ($nodes as $n) {
            $t = is_string($n['type'] ?? null) ? $n['type'] : '';
            $summary[$t] = ($summary[$t] ?? 0) + 1;
            if (($n['origin'] ?? 'app') === 'vendor') {
                $vendorCount++;
            }
            if (! empty($n['is_testing'])) {
                $testingCount++;
            }
        }
        $summary['vendor'] = $vendorCount;
        $summary['testing'] = $testingCount;
        $summary['edges'] = count($edgesById);

        $appModels = $this->buildAppModelsCatalog($modelsByFqcn, $nodesById);
        $dataModel = $this->dataModelExtractor->extract($modelsByFqcn, introspectLiveDb: $this->appDir === null);

        return [
            'nodes' => $nodes,
            'edges' => array_values($edgesById),
            'models' => $appModels,
            'data_model' => $dataModel,
            'summary' => $summary,
        ];
    }

    /**
     * Build a sorted catalog of application Eloquent Models for the Architecture Map CRUD relation picker
     * and UML Class Diagram view.
     *
     * @param  array<string, array{table: string, connection: string, model: string, file: string, relative_file: string, line: int, origin: string, relative_path: string, folder: string, extends: ?string, implements: list<string>, fillable: list<string>, casts: array<string, string>, properties: list<array{name: string, type: ?string, visibility: string, line: int}>, methods: list<array{name: string, visibility: string, params: string, return_type: ?string, line: int}>, relations: list<array{kind: string, method: string, target_fqcn: ?string, arg1: ?string, line: int}>}>  $modelsByFqcn
     * @param  array<string, array<string, mixed>>  $nodesById
     * @return list<array<string, mixed>>
     */
    private function buildAppModelsCatalog(array $modelsByFqcn, array $nodesById): array
    {
        /** @var array<string, string> $servicesByLowerRef */
        $servicesByLowerRef = [];
        foreach ($nodesById as $node) {
            if (($node['type'] ?? null) !== 'service' || ($node['origin'] ?? 'app') !== 'app') {
                continue;
            }
            $label = is_string($node['label'] ?? null) ? $node['label'] : '';
            $folder = is_string($node['folder'] ?? null) ? $node['folder'] : '';
            if ($label === '' || $this->isTestingFolder($folder)) {
                continue;
            }
            $ref = $folder !== '' ? "{$folder}/{$label}" : $label;
            $servicesByLowerRef[strtolower($ref)] = $ref;
            $servicesByLowerRef[strtolower($label)] ??= $ref;
        }

        $catalog = [];
        foreach ($modelsByFqcn as $fqcn => $info) {
            if ($info['origin'] !== 'app') {
                continue;
            }

            $folder = $info['folder'];
            if ($this->isTestingFolder($folder)) {
                continue;
            }

            $short = $info['model'];
            $ref = $folder !== '' ? "{$folder}/{$short}" : $short;

            $serviceCandidates = array_filter([
                $folder !== '' ? "{$folder}/{$short}Service" : null,
                "{$short}Service",
                $folder !== '' ? "{$folder}/{$short}LookupService" : null,
                "{$short}LookupService",
            ]);

            $matchedService = null;
            foreach ($serviceCandidates as $candidate) {
                $key = strtolower($candidate);
                if (isset($servicesByLowerRef[$key])) {
                    $matchedService = $servicesByLowerRef[$key];
                    break;
                }
            }

            $catalog[] = [
                'fqcn' => $fqcn,
                'name' => $short,
                'folder' => $folder,
                'ref' => $ref,
                'table' => $info['table'],
                'service_ref' => $matchedService,
                'file' => $info['file'],
                'relative_file' => $info['relative_file'],
                'line' => $info['line'],
                'extends' => $info['extends'],
                'implements' => $info['implements'],
                'fillable' => $info['fillable'],
                'casts' => $info['casts'],
                'properties' => $info['properties'],
                'methods' => $info['methods'],
                'relations' => $info['relations'],
            ];
        }

        usort($catalog, static fn (array $a, array $b): int => strnatcasecmp((string) $a['ref'], (string) $b['ref']));

        return $catalog;
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     */
    private function assignDefaultCoordinates(array &$nodes): void
    {
        $rowIndices = [];
        foreach ($nodes as &$node) {
            $type = is_string($node['type'] ?? null) ? $node['type'] : '';
            $columnKey = $type === 'dto' ? 'dto' : $type;
            $x = self::COLUMN_X[$columnKey] ?? 740.0;
            $idx = $rowIndices[$columnKey] ?? 0;
            $rowIndices[$columnKey] = $idx + 1;

            $node['x'] = $x;
            $node['y'] = self::START_Y + ($idx * self::ROW_STEP_Y);
        }
        unset($node);
    }

    /**
     * @return array<string, array{
     *     fqcn: string,
     *     short_name: string,
     *     file: string,
     *     relative_file: string,
     *     relative_path: string,
     *     origin: string,
     *     line: int,
     *     is_enum: bool,
     *     backing_type: ?string,
     *     enum_cases: list<array{name: string, value: string|int|null, line: int}>,
     *     extends: ?string,
     *     implements: list<string>,
     *     constructor_deps: list<string>,
     *     properties: list<array{name: string, type: ?string, visibility: string, line: int, default_string: ?string}>,
     *     methods: list<array{name: string, visibility: string, params: string, return_type: ?string, line: int}>,
     *     fillable: list<string>,
     *     casts: array<string, string>,
     *     eloquent_relations: list<array{kind: string, method: string, target_fqcn: ?string, arg1: ?string, line: int}>,
     *     referenced_classes: list<string>,
     *     navigation_targets: list<array{fqcn: string, kind: string}>,
     *     bindings: list<array{abstract: string, concrete: string, line: int}>,
     *     rule_keys: list<string>,
     *     db_connections: list<string>,
     *     uses_db_default: bool,
     *     storage_disks: list<string>,
     *     uses_file_io: bool,
     *     uses_session: bool
     * }>
     */
    private function parseAllClasses(string $baseDir, string $origin = 'app'): array
    {
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $nodeFinder = new NodeFinder;
        $filesToScan = [];

        if ($origin === 'vendor') {
            $dirs = [];
            foreach (self::VENDOR_SUBDIRS as $sub) {
                $candidate = "{$baseDir}/{$sub}";
                if ($this->filesystem->isDirectory($candidate)) {
                    $dirs[] = $candidate;
                }
            }
            if ($dirs !== []) {
                $finder = (new Finder)->files()->in($dirs)->name('*.php')->sortByName();
                foreach ($finder as $fileInfo) {
                    $rp = $fileInfo->getRealPath();
                    if (is_string($rp)) {
                        $filesToScan[] = $rp;
                    }
                }
            }
            $providerFile = "{$baseDir}/UsimServiceProvider.php";
            if ($this->filesystem->isFile($providerFile)) {
                $rp = realpath($providerFile);
                $filesToScan[] = $rp !== false ? $rp : $providerFile;
            }
        } else {
            $finder = (new Finder)->files()->in($baseDir)->name('*.php')->sortByName();
            foreach ($finder as $fileInfo) {
                $rp = $fileInfo->getRealPath();
                if (is_string($rp)) {
                    $filesToScan[] = $rp;
                }
            }
        }

        $resolvedBaseDir = realpath($baseDir);
        $canonicalBaseDir = $resolvedBaseDir !== false ? $resolvedBaseDir : $baseDir;
        $results = [];

        foreach ($filesToScan as $realPath) {
            $relWithinApp = DesignScreenCatalog::extractRelativePath($canonicalBaseDir, $realPath)
                ?? ($canonicalBaseDir !== $baseDir ? DesignScreenCatalog::extractRelativePath($baseDir, $realPath) : null)
                ?? basename(str_replace('\\', '/', $realPath));
            $source = $this->filesystem->get($realPath);

            try {
                $stmts = $parser->parse($source);
            } catch (\Throwable) {
                continue;
            }

            if ($stmts === null) {
                continue;
            }

            foreach ($stmts as $stmt) {
                $namespace = $stmt instanceof Namespace_ && $stmt->name !== null ? $stmt->name->toString() : '';
                $innerNodes = $stmt instanceof Namespace_ ? $stmt->stmts : [$stmt];

                /** @var array<string, string> $importMap */
                $importMap = [];
                foreach ($innerNodes as $n) {
                    if ($n instanceof Use_) {
                        foreach ($n->uses as $use) {
                            $importMap[$use->getAlias()->toString()] = $use->name->toString();
                        }
                    }
                }

                foreach ($innerNodes as $n) {
                    if ($n instanceof Enum_ && $n->name !== null) {
                        $shortName = $n->name->toString();
                        $fqcn = $namespace !== '' ? "{$namespace}\\{$shortName}" : $shortName;
                        $implements = [];
                        foreach ($n->implements as $impl) {
                            $implements[] = $this->resolveName($impl, $importMap, $namespace);
                        }

                        $enumCases = [];
                        $methods = [];
                        foreach ($n->stmts as $member) {
                            if ($member instanceof EnumCase) {
                                $val = null;
                                if ($member->expr instanceof String_) {
                                    $val = $member->expr->value;
                                } elseif ($member->expr instanceof Int_) {
                                    $val = $member->expr->value;
                                } elseif ($member->expr instanceof Node\Expr\UnaryMinus && $member->expr->expr instanceof Int_) {
                                    $val = -$member->expr->expr->value;
                                }
                                $enumCases[] = [
                                    'name' => $member->name->toString(),
                                    'value' => $val,
                                    'line' => $member->getStartLine(),
                                ];
                            } elseif ($member instanceof ClassMethod && ! str_starts_with($member->name->toString(), '__') && ($member->isPublic() || $member->isProtected())) {
                                $methods[] = [
                                    'name' => $member->name->toString(),
                                    'visibility' => $member->isPublic() ? 'public' : 'protected',
                                    'params' => $this->formatParams($member->params),
                                    'return_type' => $this->formatType($member->returnType, $importMap, $namespace),
                                    'line' => $member->getStartLine(),
                                ];
                            }
                        }

                        $results[$fqcn] = [
                            'fqcn' => $fqcn,
                            'short_name' => $shortName,
                            'file' => $realPath,
                            'relative_file' => $this->toRelativePath($realPath),
                            'relative_path' => $relWithinApp,
                            'origin' => $origin,
                            'line' => $n->getStartLine(),
                            'is_enum' => true,
                            'backing_type' => $n->scalarType?->toString(),
                            'enum_cases' => $enumCases,
                            'extends' => null,
                            'implements' => array_values(array_unique($implements)),
                            'constructor_deps' => [],
                            'properties' => [],
                            'methods' => $methods,
                            'fillable' => [],
                            'casts' => [],
                            'eloquent_relations' => [],
                            'referenced_classes' => [],
                            'navigation_targets' => [],
                            'bindings' => [],
                            'rule_keys' => [],
                            'db_connections' => [],
                            'uses_db_default' => false,
                            'storage_disks' => [],
                            'uses_file_io' => false,
                            'uses_session' => false,
                        ];

                        continue;
                    }

                    if (! $n instanceof Class_ || $n->name === null) {
                        continue;
                    }

                    $shortName = $n->name->toString();
                    $fqcn = $namespace !== '' ? "{$namespace}\\{$shortName}" : $shortName;
                    $extends = $n->extends !== null ? $this->resolveName($n->extends, $importMap, $namespace) : null;
                    $this->parsedExtendsMap[ltrim($fqcn, '\\')] = $extends !== null ? ltrim($extends, '\\') : null;

                    if ($n->isAbstract()) {
                        continue;
                    }
                    $implements = [];
                    foreach ($n->implements as $impl) {
                        $implements[] = $this->resolveName($impl, $importMap, $namespace);
                    }

                    $constructorDeps = [];
                    $properties = [];
                    $methods = [];
                    $fillable = [];
                    $casts = [];
                    $eloquentRelations = [];
                    $ruleKeys = [];
                    $bindings = [];
                    $referencedClasses = [];
                    $navigationTargets = [];
                    $dbConnections = [];
                    $usesDbDefault = false;
                    $storageDisks = [];
                    $usesFileIo = false;
                    $usesSession = false;

                    foreach ($nodeFinder->findInstanceOf($n->attrGroups, ClassConstFetch::class) as $attrCc) {
                        if ($attrCc->class instanceof Name && ! in_array(strtolower($attrCc->class->toString()), ['self', 'static', 'parent'], true)) {
                            $referencedClasses[] = $this->resolveName($attrCc->class, $importMap, $namespace);
                        }
                    }

                    foreach ($n->stmts as $member) {
                        if ($member instanceof Property) {
                            $typeStr = $this->formatType($member->type, $importMap, $namespace);
                            foreach ($this->extractTypeFqcns($member->type, $importMap, $namespace) as $propTypeFqcn) {
                                $referencedClasses[] = $propTypeFqcn;
                            }
                            foreach ($nodeFinder->findInstanceOf($member->attrGroups, ClassConstFetch::class) as $attrCc) {
                                if ($attrCc->class instanceof Name && ! in_array(strtolower($attrCc->class->toString()), ['self', 'static', 'parent'], true)) {
                                    $referencedClasses[] = $this->resolveName($attrCc->class, $importMap, $namespace);
                                }
                            }
                            $propVisibility = $member->isPublic() ? 'public' : ($member->isProtected() ? 'protected' : 'private');
                            foreach ($member->props as $prop) {
                                $propName = $prop->name->toString();
                                $defaultString = $prop->default instanceof String_ ? $prop->default->value : null;
                                if ($propName === 'fillable' && $prop->default instanceof Array_) {
                                    foreach ($prop->default->items as $arrItem) {
                                        if ($arrItem instanceof ArrayItem && $arrItem->value instanceof String_) {
                                            $fillable[] = $arrItem->value->value;
                                        }
                                    }
                                } elseif ($propName === 'casts' && $prop->default instanceof Array_) {
                                    foreach ($prop->default->items as $arrItem) {
                                        if ($arrItem instanceof ArrayItem && $arrItem->key instanceof String_) {
                                            $castVal = $this->extractCastValue($arrItem->value, $importMap, $namespace);
                                            if ($castVal !== null) {
                                                $casts[$arrItem->key->value] = $castVal;
                                            }
                                        }
                                    }
                                }
                                $properties[] = [
                                    'name' => $propName,
                                    'type' => $typeStr,
                                    'visibility' => $propVisibility,
                                    'line' => $member->getStartLine(),
                                    'default_string' => $defaultString,
                                ];
                            }
                        } elseif ($member instanceof ClassMethod) {
                            $methodName = $member->name->toString();
                            if ($methodName === '__construct') {
                                foreach ($member->params as $param) {
                                    foreach ($this->extractTypeFqcns($param->type, $importMap, $namespace) as $dep) {
                                        $constructorDeps[] = $dep;
                                    }
                                    foreach ($nodeFinder->findInstanceOf($param->attrGroups, ClassConstFetch::class) as $attrCc) {
                                        if ($attrCc->class instanceof Name && ! in_array(strtolower($attrCc->class->toString()), ['self', 'static', 'parent'], true)) {
                                            $referencedClasses[] = $this->resolveName($attrCc->class, $importMap, $namespace);
                                        }
                                    }
                                    if ($param->flags !== 0 && $param->var instanceof Node\Expr\Variable && is_string($param->var->name)) {
                                        $paramVisibility = ($param->flags & Class_::MODIFIER_PRIVATE) !== 0
                                            ? 'private'
                                            : (($param->flags & Class_::MODIFIER_PROTECTED) !== 0 ? 'protected' : 'public');
                                        $properties[] = [
                                            'name' => $param->var->name,
                                            'type' => $this->formatType($param->type, $importMap, $namespace),
                                            'visibility' => $paramVisibility,
                                            'line' => $param->getStartLine(),
                                            'default_string' => null,
                                        ];
                                    }
                                }
                            } elseif (! str_starts_with($methodName, '__') && ($member->isPublic() || $member->isProtected())) {
                                $methods[] = [
                                    'name' => $methodName,
                                    'visibility' => $member->isPublic() ? 'public' : 'protected',
                                    'params' => $this->formatParams($member->params),
                                    'return_type' => $this->formatType($member->returnType, $importMap, $namespace),
                                    'line' => $member->getStartLine(),
                                ];
                            }

                            if ($member->stmts === null) {
                                continue;
                            }

                            if (strtolower($methodName) === 'rules') {
                                foreach ($nodeFinder->findInstanceOf($member->stmts, ArrayItem::class) as $item) {
                                    if ($item->key instanceof String_) {
                                        $ruleKeys[] = $item->key->value;
                                    }
                                }
                            } elseif (strtolower($methodName) === 'casts') {
                                foreach ($nodeFinder->findInstanceOf($member->stmts, ArrayItem::class) as $item) {
                                    if ($item->key instanceof String_) {
                                        $castVal = $this->extractCastValue($item->value, $importMap, $namespace);
                                        if ($castVal !== null) {
                                            $casts[$item->key->value] = $castVal;
                                        }
                                    }
                                }
                            }

                            // ServiceProvider bindings & Eloquent relations
                            foreach ($nodeFinder->findInstanceOf($member->stmts, MethodCall::class) as $call) {
                                if (! $call->name instanceof Identifier) {
                                    continue;
                                }
                                $callName = $call->name->toString();
                                if (in_array($callName, ['belongsTo', 'hasMany', 'hasOne', 'belongsToMany'], true) && count($call->args) >= 1) {
                                    $targetRel = $this->extractClassConstFqcn($call->args[0], $importMap, $namespace);
                                    $arg1 = (isset($call->args[1]) && $call->args[1] instanceof Arg && $call->args[1]->value instanceof String_)
                                        ? $call->args[1]->value->value
                                        : null;
                                    $relKind = match ($callName) {
                                        'belongsTo' => 'belongs_to',
                                        'hasMany' => 'has_many',
                                        'hasOne' => 'has_one',
                                        default => 'belongs_to_many',
                                    };
                                    $eloquentRelations[] = [
                                        'kind' => $relKind,
                                        'method' => $methodName,
                                        'target_fqcn' => $targetRel,
                                        'arg1' => $arg1,
                                        'line' => $member->getStartLine(),
                                    ];
                                } elseif (in_array($callName, ['bind', 'bindIf', 'singleton', 'scoped', 'alias'], true) && count($call->args) >= 2) {
                                    $abs = $this->extractClassConstFqcn($call->args[0], $importMap, $namespace);
                                    $con = $this->extractClassConstFqcn($call->args[1], $importMap, $namespace);
                                    if ($abs !== null && $con !== null) {
                                        $bindings[] = [
                                            'abstract' => $abs,
                                            'concrete' => $con,
                                            'line' => $call->getStartLine(),
                                        ];
                                    }
                                } elseif (in_array($callName, ['showInto', 'openModal', 'closeModalAndNavigate'], true) && count($call->args) >= 1) {
                                    $target = $this->extractClassConstFqcn($call->args[0], $importMap, $namespace);
                                    if ($target !== null) {
                                        $navigationTargets[] = [
                                            'fqcn' => $target,
                                            'kind' => $callName === 'openModal' ? 'modal' : 'navigates',
                                        ];
                                    }
                                } elseif ($callName === 'session') {
                                    $usesSession = true;
                                }
                            }

                            // Static calls: DB::connection, DB::table, Storage::disk, Session::*, validateData
                            foreach ($nodeFinder->findInstanceOf($member->stmts, StaticCall::class) as $sCall) {
                                if (! $sCall->class instanceof Name || ! $sCall->name instanceof Identifier) {
                                    continue;
                                }
                                $classFqcn = $this->resolveName($sCall->class, $importMap, $namespace);
                                $shortCls = class_basename($classFqcn);
                                $mName = $sCall->name->toString();

                                if ($shortCls === 'DB') {
                                    if ($mName === 'connection' && isset($sCall->args[0]) && $sCall->args[0] instanceof Arg && $sCall->args[0]->value instanceof String_) {
                                        $dbConnections[] = $sCall->args[0]->value->value;
                                    } elseif ($mName === 'table') {
                                        $usesDbDefault = true;
                                    }
                                } elseif ($shortCls === 'Storage') {
                                    if ($mName === 'disk' && isset($sCall->args[0]) && $sCall->args[0] instanceof Arg && $sCall->args[0]->value instanceof String_) {
                                        $storageDisks[] = $sCall->args[0]->value->value;
                                    } else {
                                        $usesFileIo = true;
                                    }
                                } elseif ($shortCls === 'Session') {
                                    $usesSession = true;
                                } elseif ($shortCls === 'PhpArrayFileExporter') {
                                    $usesFileIo = true;
                                } else {
                                    $referencedClasses[] = $classFqcn;
                                }
                            }

                            // `new FooDTO(...)`
                            foreach ($nodeFinder->findInstanceOf($member->stmts, New_::class) as $newNode) {
                                if ($newNode->class instanceof Name) {
                                    $referencedClasses[] = $this->resolveName($newNode->class, $importMap, $namespace);
                                }
                            }

                            // `session()` helper calls
                            foreach ($nodeFinder->findInstanceOf($member->stmts, FuncCall::class) as $fCall) {
                                if ($fCall->name instanceof Name) {
                                    $fn = strtolower($fCall->name->toString());
                                    if ($fn === 'session') {
                                        $usesSession = true;
                                    } elseif ($fn === 'file_get_contents' || $fn === 'file_put_contents') {
                                        $usesFileIo = true;
                                    }
                                }
                            }

                            // Class/enum constant references inside arrays/methods (`Foo::class`, `ArticleStatus::DRAFT`)
                            foreach ($nodeFinder->findInstanceOf($member->stmts, ClassConstFetch::class) as $cc) {
                                if ($cc->class instanceof Name && ! in_array(strtolower($cc->class->toString()), ['self', 'static', 'parent'], true)) {
                                    $referencedClasses[] = $this->resolveName($cc->class, $importMap, $namespace);
                                }
                            }
                        }
                    }

                    $results[$fqcn] = [
                        'fqcn' => $fqcn,
                        'short_name' => $shortName,
                        'file' => $realPath,
                        'relative_file' => $this->toRelativePath($realPath),
                        'relative_path' => $relWithinApp,
                        'origin' => $origin,
                        'line' => $n->getStartLine(),
                        'is_enum' => false,
                        'backing_type' => null,
                        'enum_cases' => [],
                        'extends' => $extends,
                        'implements' => array_values(array_unique($implements)),
                        'constructor_deps' => array_values(array_unique($constructorDeps)),
                        'properties' => $properties,
                        'methods' => $methods,
                        'fillable' => array_values(array_unique($fillable)),
                        'casts' => $casts,
                        'eloquent_relations' => $eloquentRelations,
                        'referenced_classes' => array_values(array_unique($referencedClasses)),
                        'navigation_targets' => $navigationTargets,
                        'bindings' => $bindings,
                        'rule_keys' => array_values(array_unique($ruleKeys)),
                        'db_connections' => array_values(array_unique($dbConnections)),
                        'uses_db_default' => $usesDbDefault,
                        'storage_disks' => array_values(array_unique($storageDisks)),
                        'uses_file_io' => $usesFileIo,
                        'uses_session' => $usesSession,
                    ];
                }
            }
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $cls
     */
    private function determineNodeId(array $cls): string
    {
        $relPath = is_string($cls['relative_path'] ?? null) ? $cls['relative_path'] : '';
        $extends = is_string($cls['extends'] ?? null) ? $cls['extends'] : null;
        $fqcn = is_string($cls['fqcn'] ?? null) ? $cls['fqcn'] : '';
        $origin = is_string($cls['origin'] ?? null) ? $cls['origin'] : 'app';
        $type = $this->classifyNodeType($relPath, $extends, $origin, $fqcn) ?? 'service';

        return "{$type}:{$fqcn}";
    }

    private function isModelPath(string $relPath, ?string $extends, string $origin = 'app'): bool
    {
        if (str_starts_with($relPath, 'Models/')) {
            return ! str_contains($relPath, '/Concerns/');
        }

        return $origin === 'app' && $extends !== null && str_ends_with($extends, '\\Model');
    }

    private function isProviderPath(string $relPath, ?string $extends, string $origin = 'app'): bool
    {
        if ($origin === 'vendor') {
            return $relPath === 'UsimServiceProvider.php';
        }
        if (str_starts_with($relPath, 'Providers/')) {
            return true;
        }

        return $extends !== null && str_ends_with($extends, '\\ServiceProvider');
    }

    private function classifyNodeType(string $relPath, ?string $extends, string $origin = 'app', string $fqcn = '', bool $isEnum = false): ?string
    {
        if ($origin === 'vendor') {
            if ($isEnum) {
                return null;
            }
            if (str_starts_with($relPath, 'Screens/')) {
                if (str_contains($relPath, '/Concerns/') || str_contains($relPath, '/TableModels/')) {
                    return null;
                }

                return $this->inheritsFromScreen($fqcn, $extends) ? 'screen' : null;
            }
            if (str_starts_with($relPath, 'Http/Requests/')) {
                return 'request';
            }
            if (str_starts_with($relPath, 'Services/')) {
                return 'service';
            }
            if (str_starts_with($relPath, 'Persistence/')) {
                return str_contains($relPath, '/Support/') ? null : 'repository';
            }

            return null;
        }

        if ($isEnum || str_starts_with($relPath, 'Enums/')) {
            return 'enum';
        }
        if (str_starts_with($relPath, 'UI/Screens/')) {
            if (str_contains($relPath, '/Concerns/') || str_contains($relPath, '/TableModels/')) {
                return null;
            }

            return $this->inheritsFromScreen($fqcn, $extends) ? 'screen' : null;
        }
        if (str_starts_with($relPath, 'UI/Requests/') || str_starts_with($relPath, 'Http/Requests/')) {
            return 'request';
        }
        if (str_starts_with($relPath, 'DTOs/')) {
            return 'dto';
        }
        if (str_starts_with($relPath, 'Services/')) {
            return 'service';
        }
        if (str_starts_with($relPath, 'Repositories/')) {
            return 'repository';
        }

        return null;
    }

    private function inheritsFromScreen(string $fqcn, ?string $extends): bool
    {
        $normalizedFqcn = ltrim($fqcn, '\\');
        if ($normalizedFqcn !== '' && class_exists($normalizedFqcn) && is_subclass_of($normalizedFqcn, Screen::class)) {
            return true;
        }

        $visited = [];
        $current = $extends;
        while ($current !== null && $current !== '' && ! isset($visited[$current])) {
            $visited[$current] = true;
            $norm = ltrim($current, '\\');

            if ($norm === Screen::class || $norm === 'Idei\\Usim\\Screens\\MasterDetailScreen' || str_ends_with($norm, '\\MasterDetailScreen')) {
                return true;
            }

            if (class_exists($norm) && ($norm === Screen::class || is_subclass_of($norm, Screen::class))) {
                return true;
            }

            $current = $this->parsedExtendsMap[$norm] ?? null;
        }

        return false;
    }

    private function extractFolder(string $relPath, string $type, string $origin): string
    {
        $prefixes = $origin === 'vendor'
            ? match ($type) {
                'screen' => ['Screens/'],
                'request' => ['Http/Requests/'],
                'service' => ['Services/'],
                'repository' => ['Persistence/'],
                default => [],
            }
            : match ($type) {
                'screen' => ['UI/Screens/'],
                'request' => ['UI/Requests/', 'Http/Requests/'],
                'dto' => ['DTOs/'],
                'enum' => ['Enums/'],
                'service' => ['Services/'],
                'repository' => ['Repositories/'],
                'provider' => ['Providers/'],
                default => [],
            };

        $subPath = $relPath;
        foreach ($prefixes as $prefix) {
            if (str_starts_with($relPath, $prefix)) {
                $subPath = substr($relPath, strlen($prefix));
                break;
            }
        }

        $dir = str_replace('\\', '/', dirname($subPath));

        return ($dir === '.' || $dir === '' || $dir === '/') ? '' : trim($dir, '/');
    }

    private function isTestingFolder(string $folder): bool
    {
        if ($folder === '') {
            return false;
        }
        $segments = array_map('strtolower', explode('/', $folder));

        return in_array('testing', $segments, true);
    }

    /**
     * @param  array<string, mixed>  $cls
     */
    private function buildSubtitle(string $type, array $cls): string
    {
        $relPath = is_string($cls['relative_path'] ?? null) ? $cls['relative_path'] : '';
        $dir = dirname($relPath);

        return $dir !== '.' && $dir !== '' ? $dir : $type;
    }

    /**
     * @param  array<string, mixed>  $cls
     * @return list<string>
     */
    private function detectRepositoryDrivers(array $cls): array
    {
        $drivers = [];
        $short = strtolower(is_string($cls['short_name'] ?? null) ? $cls['short_name'] : '');
        $rel = strtolower(is_string($cls['relative_path'] ?? null) ? $cls['relative_path'] : '');

        if (str_contains($short, 'eloquent') || str_contains($rel, '/eloquent/') || $cls['uses_db_default']) {
            $drivers[] = 'eloquent';
        }
        if (str_contains($short, 'memory') || str_contains($rel, '/memory/')) {
            $drivers[] = 'memory';
        }
        if (str_contains($short, 'file') || str_contains($short, 'json') || str_contains($rel, '/file/') || $cls['uses_file_io'] || $cls['storage_disks'] !== []) {
            $drivers[] = 'file';
        }
        if (str_contains($short, 'session') || str_contains($rel, '/session/') || $cls['uses_session']) {
            $drivers[] = 'session';
        }

        return array_values(array_unique($drivers));
    }

    /**
     * @param  list<array{name: string, type: ?string, line: int, default_string: ?string}>  $properties
     */
    private function extractStringPropertyDefault(array $properties, string $name): ?string
    {
        foreach ($properties as $prop) {
            if ($prop['name'] === $name && $prop['default_string'] !== null && $prop['default_string'] !== '') {
                return $prop['default_string'];
            }
        }

        return null;
    }

    /**
     * @return array<string, array{id: string, slug: string, layout_path: string, request_class: ?string, editable: bool}>
     */
    private function loadScreenCatalogMap(): array
    {
        if ($this->appDir !== null) {
            return [];
        }

        $map = [];
        try {
            $catalog = $this->screenCatalog ?? new DesignScreenCatalog($this->filesystem);
            foreach ($catalog->listScreens(includeVendor: true) as $item) {
                $map[strtolower($item['screen_class'])] = [
                    'id' => $item['id'],
                    'slug' => $item['slug'],
                    'layout_path' => $item['layout_path'],
                    'request_class' => $item['request_class'],
                    'editable' => $item['editable'],
                ];
            }
        } catch (\Throwable) {
            // Skip in isolated environments
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $importMap
     */
    private function resolveName(Name $name, array $importMap, string $namespace): string
    {
        if ($name->isFullyQualified()) {
            return ltrim($name->toString(), '\\');
        }

        $parts = $name->getParts();
        $first = $parts[0] ?? '';
        if ($first !== '' && isset($importMap[$first])) {
            $rest = array_slice($parts, 1);

            return $rest === [] ? $importMap[$first] : $importMap[$first].'\\'.implode('\\', $rest);
        }

        return $namespace !== '' ? "{$namespace}\\{$name->toString()}" : $name->toString();
    }

    /**
     * @param  array<string, string>  $importMap
     * @return list<string>
     */
    private function extractTypeFqcns(mixed $type, array $importMap, string $namespace): array
    {
        if ($type instanceof NullableType) {
            return $this->extractTypeFqcns($type->type, $importMap, $namespace);
        }
        if ($type instanceof UnionType) {
            $all = [];
            foreach ($type->types as $sub) {
                foreach ($this->extractTypeFqcns($sub, $importMap, $namespace) as $fqcn) {
                    $all[] = $fqcn;
                }
            }

            return $all;
        }
        if ($type instanceof Name) {
            return [$this->resolveName($type, $importMap, $namespace)];
        }

        return [];
    }

    /**
     * @param  array<string, string>  $importMap
     */
    private function formatType(mixed $type, array $importMap, string $namespace): ?string
    {
        if ($type instanceof NullableType) {
            $inner = $this->formatType($type->type, $importMap, $namespace);

            return $inner !== null ? "?{$inner}" : null;
        }
        if ($type instanceof UnionType) {
            $parts = [];
            foreach ($type->types as $sub) {
                $formatted = $this->formatType($sub, $importMap, $namespace);
                if ($formatted !== null) {
                    $parts[] = $formatted;
                }
            }

            return $parts !== [] ? implode('|', $parts) : null;
        }
        if ($type instanceof Name) {
            return class_basename($this->resolveName($type, $importMap, $namespace));
        }
        if ($type instanceof Identifier) {
            return $type->toString();
        }

        return null;
    }

    /**
     * @param  array<Param>  $params
     */
    private function formatParams(array $params): string
    {
        $parts = [];
        foreach ($params as $param) {
            $name = $param->var instanceof Node\Expr\Variable && is_string($param->var->name)
                ? '$'.$param->var->name
                : '';
            $parts[] = $name;
        }

        return implode(', ', array_filter($parts));
    }

    /**
     * @param  array<string, string>  $importMap
     */
    private function extractCastValue(mixed $expr, array $importMap, string $namespace): ?string
    {
        if ($expr instanceof String_) {
            return $expr->value;
        }
        if ($expr instanceof ClassConstFetch && $expr->class instanceof Name && $expr->name instanceof Identifier && $expr->name->toString() === 'class') {
            return class_basename($this->resolveName($expr->class, $importMap, $namespace));
        }

        return null;
    }

    /**
     * @param  array<string, string>  $importMap
     */
    private function extractClassConstFqcn(mixed $arg, array $importMap, string $namespace): ?string
    {
        if (! $arg instanceof Arg) {
            return null;
        }
        $expr = $arg->value;
        if ($expr instanceof ClassConstFetch && $expr->class instanceof Name && $expr->name instanceof Identifier && $expr->name->toString() === 'class') {
            return $this->resolveName($expr->class, $importMap, $namespace);
        }

        return null;
    }

    private function toRelativePath(string $absolutePath): string
    {
        try {
            $base = base_path();
            $resolvedBase = realpath($base);
            $relative = ($resolvedBase !== false ? DesignScreenCatalog::extractRelativePath($resolvedBase, $absolutePath) : null)
                ?? DesignScreenCatalog::extractRelativePath($base, $absolutePath);
            if ($relative !== null) {
                return $relative;
            }
        } catch (\Throwable) {
            // ignore
        }

        return basename(str_replace('\\', '/', $absolutePath));
    }
}
