<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands;

use Idei\Usim\Console\Commands\Support\BaseScaffoldCommand;
use Idei\Usim\Console\Commands\Support\Crud\CrudCommandLineSpec;
use Idei\Usim\Console\Commands\Support\Crud\CrudDomainResolver;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\CrudHistoryManager;
use Idei\Usim\Console\Commands\Support\Crud\CrudSchemaInspector;
use Idei\Usim\Console\Commands\Support\Crud\CrudServiceMetadata;
use Idei\Usim\Console\Commands\Support\Crud\CrudStubRenderer;
use Idei\Usim\Console\Commands\Support\Crud\Eloquent\EloquentModelInspector;
use Idei\Usim\Console\Commands\Support\Crud\Eloquent\EloquentRepositoryRenderer;
use Idei\Usim\Console\Commands\Support\Crud\Eloquent\EloquentStackRenderer;
use Idei\Usim\Console\Commands\Support\DeclarativeScreenGenerator;
use Idei\Usim\Console\Commands\Support\ScaffoldCommandLineBuilder;
use Idei\Usim\Console\Commands\Support\ScaffoldHelpBuilder;
use Idei\Usim\Console\Commands\Support\ScaffoldUndoRunner;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Scaffolds capability-driven Master-Detail USIM Screens backed by DTO-oriented Services.
 *
 * Supports three workflows:
 * 1. Existing Service (`--service=...`): inspects capabilities (`Listable`, `Detailable`,
 *    `CreatableDetail`, `UpdatableDetail`, `DeletableDetail`) and DTO properties/relations via Reflection.
 * 2. Existing Eloquent Model (`--model=...`): inspects table schema, `$casts`, and relations to generate
 *    `DTO + RepositoryInterface + EloquentRepository + Service + LookupServices + UI`.
 * 3. Full Stack from Scratch (`--with-stack=eloquent|json|session|memory --domain=... --fields=...`):
 *    generates the clean `DTO + RepositoryInterface + Persistence Stack + Service + UI` (plus Model,
 *    Migration, and generic Seeder when using `eloquent`).
 */
class UsimCrudScaffoldCommand extends BaseScaffoldCommand
{
    private const SUPPORTED_STACK_DRIVERS = ['eloquent', 'json', 'session', 'memory'];

    private const SUPPORTED_LIST_MODES = ['panel', 'grid', 'table'];

    protected $signature = 'usim:crud
        {name? : The name of the Master-Detail screen to scaffold (e.g. Catalog/ProductManager or ProductManager with --domain=Catalog; inferred from --model if omitted)}
        {--domain= : Domain / UML package folder (e.g. Catalog or Sales/B2b; auto-registered in usim-map.yaml; required for --with-stack unless prefixed in name)}
        {--model= : Existing Eloquent Model class (e.g. Product, Catalog/Product, or App\\Models\\Product) to scaffold DTO + Eloquent Repository + Service + UI}
        {--service= : Existing Service class (FQCN or relative to App\\Services, e.g. Catalog/ProductService)}
        {--with-stack= : Scaffold DTO + Repository contract + Persistence Stack + Service (eloquent, json, session, memory)}
        {--fields= : Comma-separated DTO fields (--with-stack spec, or partial widget overrides when combined with --model)}
        {--list-fields= : Comma-separated field names to display in the master listing (panel, grid, or table) in exact order}
        {--except= : Comma-separated model columns/fields to exclude when using --model}
        {--list=panel : Master list presentation mode (panel = left_panel ItemList, grid = main CardGrid, table = main Table with drill-down)}
        {--layout=workbench : Page layout to wrap this screen (workbench, default, main, none, or FQCN)}
        {--visibility=authenticated : Screen visibility (public, authenticated, guest)}
        {--no-i18n : Skip generating translation files in lang/}
        {--no-test : Skip generating a sibling Pest feature test}
        {--poll= : Auto-refresh interval in seconds (adds a declarative Timer in .layout.yaml calling action: refresh)}
        {--topics= : Additional comma-separated domain topics to subscribe to for live refresh}
        {--no-refresh-button : Omit the manual Refresh button from the generated layout}
        {--jobs : Enable vendor-first inline async job status per row/card/item, detail trigger, email opt-in, and live job topic}
        {--package-stubs : Ignore published overrides in stubs/usim/ and use built-in package stubs}
        {--discover : Run php artisan usim:discover immediately after scaffolding}
        {--dry-run : Preview detected capabilities and planned files without writing to disk}
        {--undo : Undo the last usim:crud generation (supports --dry-run and --force; repeatable LIFO stack)}
        {--show-command : Display the equivalent non-interactive Artisan command when running in interactive mode}
        {--interactive : Launch guided interactive wizard}
        {--force : Overwrite existing files if they exist}';

    protected $description = 'Scaffold a capability-driven Master-Detail USIM screen from an Eloquent stack (with Model, Migration & Seeder), existing Model/Service, or mock Repository stack.';

    public function __construct(
        UsimConfig $config,
        Filesystem $filesystem,
        protected CrudSchemaInspector $inspector = new CrudSchemaInspector,
        protected CrudStubRenderer $renderer = new CrudStubRenderer,
        protected DeclarativeScreenGenerator $layoutHelper = new DeclarativeScreenGenerator,
        protected EloquentModelInspector $modelInspector = new EloquentModelInspector,
        protected EloquentRepositoryRenderer $eloquentRenderer = new EloquentRepositoryRenderer,
        protected EloquentStackRenderer $eloquentStackRenderer = new EloquentStackRenderer,
        protected CrudDomainResolver $domainResolver = new CrudDomainResolver,
        protected CrudHistoryManager $history = new CrudHistoryManager,
        protected ScaffoldUndoRunner $undoRunner = new ScaffoldUndoRunner,
        protected ScaffoldCommandLineBuilder $commandLineBuilder = new ScaffoldCommandLineBuilder,
    ) {
        parent::__construct($config, $filesystem);
        $this->setHelp(ScaffoldHelpBuilder::forCrud());
    }

    public function handle(): int
    {
        $this->usePackageStubsOnly = (bool) $this->option('package-stubs');

        if ((bool) $this->option('undo')) {
            return $this->handleUndo(
                dryRun: (bool) $this->option('dry-run'),
                force: (bool) $this->option('force'),
            );
        }

        $rawModel = $this->option('model');
        $modelOption = is_string($rawModel) && trim($rawModel) !== '' ? trim($rawModel) : null;

        $rawDomain = $this->option('domain');
        $domainOption = is_string($rawDomain) && trim($rawDomain) !== '' ? trim($rawDomain) : null;

        $rawName = $this->argument('name');
        $name = is_string($rawName) ? trim($rawName) : '';
        if ($name === '' && $modelOption !== null) {
            $name = $this->inferScreenNameFromModel($modelOption);
        }

        $interactive = ((bool) $this->option('interactive') || ($name === '' && $modelOption === null)) && ! (bool) $this->option('no-interaction');

        $rawService = $this->option('service');
        $serviceOption = is_string($rawService) && trim($rawService) !== '' ? trim($rawService) : null;

        $rawStack = $this->option('with-stack');
        $stackDriver = is_string($rawStack) && trim($rawStack) !== '' ? strtolower(trim($rawStack)) : null;

        $rawFields = $this->option('fields');
        $fieldsOption = is_string($rawFields) ? $rawFields : null;

        $rawListFields = $this->option('list-fields');
        $listFieldsOption = $this->parseListFieldsOption(is_string($rawListFields) ? $rawListFields : null);

        $rawExcept = $this->option('except');
        $exceptOption = is_string($rawExcept) && trim($rawExcept) !== '' ? trim($rawExcept) : null;

        $rawList = $this->option('list');
        $listMode = is_string($rawList) && trim($rawList) !== '' ? strtolower(trim($rawList)) : 'panel';

        $rawLayout = $this->option('layout');
        $layoutOption = is_string($rawLayout) && trim($rawLayout) !== '' ? trim($rawLayout) : 'workbench';

        $visibility = strtolower(trim((string) $this->option('visibility')));
        $i18n = ! (bool) $this->option('no-i18n');
        $withTest = ! (bool) $this->option('no-test');
        $withRefreshButton = ! (bool) $this->option('no-refresh-button');
        $withJobs = (bool) $this->option('jobs');
        $rawPoll = $this->option('poll');
        $pollTrimmed = is_string($rawPoll) ? trim($rawPoll) : '';
        $pollSeconds = null;
        if ($pollTrimmed !== '') {
            if (! ctype_digit($pollTrimmed) || (int) $pollTrimmed < 1) {
                $this->error("Invalid --poll interval '{$pollTrimmed}'. Must be a positive integer (seconds).");

                return self::FAILURE;
            }
            $pollSeconds = (int) $pollTrimmed;
        }
        $rawTopics = $this->option('topics');
        $topicsOption = is_string($rawTopics) && trim($rawTopics) !== '' ? trim($rawTopics) : null;
        $extraTopics = $this->parseListFieldsOption($topicsOption) ?? [];
        $runDiscover = (bool) $this->option('discover');
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        if ($interactive) {
            [$name, $domainOption, $serviceOption, $stackDriver, $fieldsOption, $listMode, $visibility, $i18n, $withTest, $runDiscover] = $this->runInteractiveWizard(
                $name,
                $domainOption,
                $serviceOption,
                $stackDriver,
                $fieldsOption,
                $listMode,
                $visibility,
                $i18n,
                $withTest,
                $runDiscover,
            );

            if ((bool) $this->option('show-command') && $name !== '') {
                $showDomain = $domainOption !== null && ! str_contains(str_replace('\\', '/', $name), '/')
                    ? $domainOption
                    : null;
                $this->displayEquivalentCommand($this->commandLineBuilder->forCrud(new CrudCommandLineSpec(
                    name: $name,
                    domainOption: $showDomain,
                    modelOption: $modelOption,
                    serviceOption: $serviceOption,
                    stackDriver: $stackDriver,
                    fieldsOption: $fieldsOption,
                    listFieldsOption: is_string($rawListFields) && trim($rawListFields) !== '' ? trim($rawListFields) : null,
                    exceptOption: $exceptOption,
                    listMode: $listMode,
                    layoutOption: $layoutOption,
                    visibility: $visibility,
                    i18n: $i18n,
                    withTest: $withTest,
                    packageStubs: $this->usePackageStubsOnly,
                    runDiscover: $runDiscover,
                    force: $force,
                    pollSeconds: $pollSeconds,
                    withRefreshButton: $withRefreshButton,
                    topicsOption: $topicsOption,
                    withJobs: $withJobs,
                )));
            }
        }

        if ($name === '') {
            $this->error('A screen name is required (e.g. php artisan usim:crud Catalog/ProductManager --with-stack=eloquent or --model=Product).');

            return self::FAILURE;
        }

        if (! in_array($listMode, self::SUPPORTED_LIST_MODES, true)) {
            $this->error("Invalid --list mode '{$listMode}'. Allowed values: ".implode(', ', self::SUPPORTED_LIST_MODES).'.');

            return self::FAILURE;
        }

        if (! isset(DeclarativeScreenGenerator::VISIBILITY_ENUM_MAP[$visibility])) {
            $this->error("Invalid visibility '{$visibility}'. Allowed values: public, authenticated, guest.");

            return self::FAILURE;
        }
        $visibilityEnum = DeclarativeScreenGenerator::VISIBILITY_ENUM_MAP[$visibility];

        if ($modelOption !== null && $stackDriver !== null) {
            $this->error('Options --model and --with-stack cannot be combined; --model inspects an existing Eloquent Model while --with-stack=eloquent generates a new one.');

            return self::FAILURE;
        }

        if ($stackDriver !== null && ! in_array($stackDriver, self::SUPPORTED_STACK_DRIVERS, true)) {
            $this->error("Invalid --with-stack driver '{$stackDriver}'. Allowed values: ".implode(', ', self::SUPPORTED_STACK_DRIVERS).'.');

            return self::FAILURE;
        }

        if ($modelOption === null && $serviceOption === null && $stackDriver === null) {
            $this->error('Either --model=<Model>, --service=<ServiceClass>, or --with-stack=<eloquent|json|session|memory> must be provided.');

            return self::FAILURE;
        }

        try {
            $resolvedDomainInfo = $this->domainResolver->resolveScreenAndDomain(
                rawName: $name,
                rawDomain: $domainOption,
                requireDomain: $stackDriver !== null,
            );
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $name = $resolvedDomainInfo['name'];
        $resolvedDomain = $resolvedDomainInfo['domain'];

        if ($resolvedDomain !== null && ! $this->domainResolver->isTestingDomain($resolvedDomain)) {
            $similar = $this->domainResolver->findSimilarDomain($resolvedDomain, $this->domainResolver->discoverDomains());
            if ($similar !== null && $similar['kind'] === 'similar') {
                $this->warn("Note: Domain '{$resolvedDomain}' is very similar to existing domain '{$similar['match']}'.");
            }
        }

        $screenTarget = $this->resolveTarget($name, $this->config->screensNamespace, $this->config->screensPath);
        $screenLangTarget = $this->resolveLangTarget('screens', $name);
        $layoutInfo = $this->layoutHelper->resolveLayoutDeclaration($layoutOption, 'workspace');

        /** @var list<array{label: string, path: string, content: string}> $plannedFiles */
        $plannedFiles = [];
        $bindingHint = null;
        /** @var list<string> $postHints */
        $postHints = [];

        try {
            if ($modelOption !== null) {
                [$meta, $stackFiles, $bindingHint] = $this->planEloquentStackScaffolding(
                    screenName: $name,
                    screenTarget: $screenTarget,
                    modelOption: $modelOption,
                    serviceOption: $serviceOption,
                    overrideFields: $fieldsOption,
                    exceptSpec: $exceptOption,
                    listFields: $listFieldsOption,
                    force: $force,
                );
                $plannedFiles = array_merge($plannedFiles, $stackFiles);
            } elseif ($stackDriver === 'eloquent') {
                [$meta, $stackFiles, $bindingHint, $postHints] = $this->planEloquentNewStackScaffolding(
                    screenName: $name,
                    serviceOption: $serviceOption,
                    rawFields: $fieldsOption,
                    listFields: $listFieldsOption,
                    force: $force,
                );
                $plannedFiles = array_merge($plannedFiles, $stackFiles);
            } elseif ($stackDriver !== null) {
                [$meta, $stackFiles, $bindingHint] = $this->planStackScaffolding(
                    screenName: $name,
                    serviceOption: $serviceOption,
                    driver: $stackDriver,
                    rawFields: $fieldsOption,
                    listFields: $listFieldsOption,
                );
                $plannedFiles = array_merge($plannedFiles, $stackFiles);
            } else {
                /** @var string $serviceOption */
                $serviceFqcn = $this->inspector->resolveServiceFqcn($serviceOption);
                $overrideFields = $fieldsOption !== null
                    ? $this->inspector->parseFieldsSpecification($fieldsOption)
                    : null;
                $meta = $this->inspector->inspectService($serviceFqcn, $overrideFields);
                $this->validateListFields($meta->fields, $listFieldsOption);
            }
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $uiFiles = $this->planUiScaffolding(
            rawScreenName: $name,
            screenTarget: $screenTarget,
            screenLangTarget: $screenLangTarget,
            visibilityEnum: $visibilityEnum,
            layoutInfo: $layoutInfo,
            meta: $meta,
            listMode: $listMode,
            i18n: $i18n,
            withTest: $withTest,
            withRefreshButton: $withRefreshButton,
            pollSeconds: $pollSeconds,
            extraTopics: $extraTopics,
            withJobs: $withJobs,
        );
        $plannedFiles = array_merge($plannedFiles, $uiFiles);

        $this->renderCapabilitiesSummary($meta);

        if ($dryRun) {
            $this->info('Dry-run mode enabled. Planned files:');
            foreach ($plannedFiles as $planned) {
                $this->line("  • [{$planned['label']}] {$planned['path']}");
            }
            if (
                $resolvedDomain !== null
                && ! $this->domainResolver->isTestingDomain($resolvedDomain)
                && ! $this->domainResolver->hasDomainInMap($resolvedDomain)
            ) {
                $this->line("  • [Architecture Map] Register domain '{$resolvedDomain}' in usim-map.yaml");
            }

            return self::SUCCESS;
        }

        if (! $force) {
            foreach ($plannedFiles as $planned) {
                if ($this->filesystem->exists($planned['path'])) {
                    $this->error("File '{$planned['path']}' already exists. Use --force to overwrite.");

                    return self::FAILURE;
                }
            }
        }

        $fileRecords = [];
        foreach ($plannedFiles as $planned) {
            $existedBefore = $this->filesystem->exists($planned['path']);
            $previousContent = $existedBefore ? $this->filesystem->get($planned['path']) : null;

            $this->writePlannedFile($planned['path'], $planned['content']);
            $this->info("{$planned['label']} created: '{$planned['path']}'");

            $fileRecords[] = $this->history->buildFileRecord(
                label: $planned['label'],
                path: $planned['path'],
                writtenContent: $planned['content'],
                existedBefore: $existedBefore,
                previousContent: $previousContent,
            );
        }

        $registeredDomain = null;
        if ($resolvedDomain !== null && $this->domainResolver->registerDomainInMap($resolvedDomain)) {
            $registeredDomain = $resolvedDomain;
            $this->info("Domain '{$resolvedDomain}' registered in usim-map.yaml");
        }

        $this->history->record($name, $fileRecords, $runDiscover, $registeredDomain);

        if ($bindingHint !== null) {
            $this->line("Repository binding tip: {$bindingHint}");
        }

        foreach ($postHints as $hint) {
            $this->line($hint);
        }

        $routePath = '/'.implode('/', array_filter([
            $screenTarget['subPath'] !== '' ? implode('/', array_map(static fn (string $seg): string => Str::kebab($seg), explode('/', $screenTarget['subPath']))) : '',
            Str::kebab($screenTarget['className']),
        ]));
        $this->line("Route path: {$routePath}");

        if ($runDiscover) {
            $this->call('usim:discover');
        } else {
            $this->info("Don't forget to run php artisan usim:discover to register the new screen.");
        }

        return self::SUCCESS;
    }

    /**
     * @param  list<string>|null  $listFields
     * @return array{0: CrudServiceMetadata, 1: list<array{label: string, path: string, content: string}>, 2: string}
     */
    protected function planStackScaffolding(
        string $screenName,
        ?string $serviceOption,
        string $driver,
        ?string $rawFields,
        ?array $listFields = null,
    ): array {
        $entityPath = $this->inferEntityBaseName($screenName, $serviceOption);
        $fields = $this->inspector->parseFieldsSpecification($rawFields);
        $this->validateListFields($fields, $listFields);

        $dtoTarget = $this->resolveTarget(
            $entityPath,
            $this->config->dtosNamespace,
            $this->config->dtosPath,
            forceSuffix: 'DTO',
        );
        $repoInterfaceTarget = $this->resolveTarget($entityPath, 'App\\Contracts\\Repositories', app_path('Contracts/Repositories'), forceSuffix: 'RepositoryInterface');

        $driverPrefix = ucfirst($driver);
        $normalizedParts = array_values(array_filter(explode('/', str_replace('\\', '/', $entityPath))));
        $entityShort = $this->pascalize((string) array_pop($normalizedParts));
        $subPrefix = $normalizedParts !== [] ? implode('/', $normalizedParts).'/' : '';
        $repoConcreteName = $subPrefix.$driverPrefix.$entityShort.'Repository';
        $repoConcreteTarget = $this->resolveTarget($repoConcreteName, 'App\\Repositories', app_path('Repositories'));

        $serviceTargetName = $serviceOption ?? $entityPath;
        $serviceTarget = $this->resolveTarget($serviceTargetName, 'App\\Services', app_path('Services'), forceSuffix: 'Service');

        /** @var class-string $dtoFqcn */
        $dtoFqcn = $dtoTarget['fullNamespace'].'\\'.$dtoTarget['className'];
        $repoInterfaceFqcn = $repoInterfaceTarget['fullNamespace'].'\\'.$repoInterfaceTarget['className'];
        $repoConcreteFqcn = $repoConcreteTarget['fullNamespace'].'\\'.$repoConcreteTarget['className'];
        /** @var class-string $serviceFqcn */
        $serviceFqcn = $serviceTarget['fullNamespace'].'\\'.$serviceTarget['className'];

        $entitySlug = Str::snake(Str::pluralStudly($entityShort));

        $dtoContent = $this->renderStubFile(
            'scaffolding/crud/dto.php.stub',
            $this->renderer->buildDtoReplacements($dtoTarget['fullNamespace'], $dtoTarget['className'], $fields)
        );

        $repoInterfaceContent = $this->renderStubFile(
            'scaffolding/crud/repository_interface.php.stub',
            [
                'namespace' => $repoInterfaceTarget['fullNamespace'],
                'class' => $repoInterfaceTarget['className'],
                'dto_import' => "use {$dtoFqcn};",
                'dto_class' => $dtoTarget['className'],
            ]
        );

        $repoMockContent = $this->renderStubFile(
            "scaffolding/crud/repository_{$driver}.php.stub",
            $this->renderer->buildRepositoryMockReplacements(
                namespace: $repoConcreteTarget['fullNamespace'],
                repoClass: $repoConcreteTarget['className'],
                interfaceFqcn: $repoInterfaceFqcn,
                dtoFqcn: $dtoFqcn,
                entitySlug: $entitySlug,
                fields: $fields,
            )
        );

        $serviceContent = $this->renderStubFile(
            'scaffolding/crud/service.php.stub',
            $this->renderer->buildServiceReplacements(
                namespace: $serviceTarget['fullNamespace'],
                serviceClass: $serviceTarget['className'],
                dtoFqcn: $dtoFqcn,
                repoInterfaceFqcn: $repoInterfaceFqcn,
                defaultRepoFqcn: $repoConcreteFqcn,
                fields: $fields,
                listFields: $listFields,
            )
        );

        $meta = new CrudServiceMetadata(
            serviceFqcn: $serviceFqcn,
            dtoFqcn: $dtoFqcn,
            isListable: true,
            isDetailable: true,
            isCreatable: true,
            isUpdatable: true,
            isDeletable: true,
            fields: $fields,
        );

        $files = [
            ['label' => 'DTO', 'path' => $dtoTarget['filePath'], 'content' => $dtoContent],
            ['label' => 'Repository Contract', 'path' => $repoInterfaceTarget['filePath'], 'content' => $repoInterfaceContent],
            ['label' => ucfirst($driver).' Repository', 'path' => $repoConcreteTarget['filePath'], 'content' => $repoMockContent],
            ['label' => 'Service', 'path' => $serviceTarget['filePath'], 'content' => $serviceContent],
        ];

        $bindingHint = "\$this->app->bind(\\{$repoInterfaceFqcn}::class, \\{$repoConcreteFqcn}::class);";

        return [$meta, $files, $bindingHint];
    }

    /**
     * Plan full Clean-Architecture Eloquent stack from scratch (`--with-stack=eloquent`):
     * Model + Migration (+ pivot tables) + Generic Seeder + DTO + RepositoryInterface + EloquentRepository + Service.
     *
     * @param  list<string>|null  $listFields
     * @return array{0: CrudServiceMetadata, 1: list<array{label: string, path: string, content: string}>, 2: string, 3: list<string>}
     */
    protected function planEloquentNewStackScaffolding(
        string $screenName,
        ?string $serviceOption,
        ?string $rawFields,
        ?array $listFields = null,
        bool $force = false,
    ): array {
        $entityPath = $this->inferEntityBaseName($screenName, $serviceOption);
        $parsedFields = $this->inspector->parseFieldsSpecification($rawFields);
        $this->validateListFields($parsedFields, $listFields);

        $modelTarget = $this->resolveTarget($entityPath, 'App\\Models', app_path('Models'));
        $seederTarget = $this->resolveTarget($entityPath, 'Database\\Seeders', database_path('seeders'), forceSuffix: 'Seeder');
        $dtoTarget = $this->resolveTarget(
            $entityPath,
            $this->config->dtosNamespace,
            $this->config->dtosPath,
            forceSuffix: 'DTO',
        );
        $repoInterfaceTarget = $this->resolveTarget($entityPath, 'App\\Contracts\\Repositories', app_path('Contracts/Repositories'), forceSuffix: 'RepositoryInterface');

        $normalizedParts = array_values(array_filter(explode('/', str_replace('\\', '/', $entityPath))));
        $entityShort = $this->pascalize((string) array_pop($normalizedParts));
        $subPrefix = $normalizedParts !== [] ? implode('/', $normalizedParts).'/' : '';
        $repoConcreteName = $subPrefix.'Eloquent'.$entityShort.'Repository';
        $repoConcreteTarget = $this->resolveTarget($repoConcreteName, 'App\\Repositories', app_path('Repositories'));

        $serviceTargetName = $serviceOption ?? $entityPath;
        $serviceTarget = $this->resolveTarget($serviceTargetName, 'App\\Services', app_path('Services'), forceSuffix: 'Service');

        /** @var class-string<Model> $modelFqcn */
        $modelFqcn = $modelTarget['fullNamespace'].'\\'.$modelTarget['className'];
        $seederFqcn = $seederTarget['fullNamespace'].'\\'.$seederTarget['className'];
        /** @var class-string $dtoFqcn */
        $dtoFqcn = $dtoTarget['fullNamespace'].'\\'.$dtoTarget['className'];
        $repoInterfaceFqcn = $repoInterfaceTarget['fullNamespace'].'\\'.$repoInterfaceTarget['className'];
        $repoConcreteFqcn = $repoConcreteTarget['fullNamespace'].'\\'.$repoConcreteTarget['className'];
        /** @var class-string $serviceFqcn */
        $serviceFqcn = $serviceTarget['fullNamespace'].'\\'.$serviceTarget['className'];

        $table = Str::snake(Str::pluralStudly($modelTarget['className']));
        $migrationPath = $this->resolveCreateTableMigrationPath($table);

        $prepared = $this->eloquentStackRenderer->prepareEloquentMetadata(
            modelFqcn: $modelFqcn,
            entityShort: $modelTarget['className'],
            table: $table,
            fields: $parsedFields,
        );
        $fields = $prepared['fields'];

        $modelContent = $this->renderStubFile(
            'scaffolding/crud/model.php.stub',
            $this->eloquentStackRenderer->buildModelReplacements(
                namespace: $modelTarget['fullNamespace'],
                modelClass: $modelTarget['className'],
                table: $table,
                fields: $fields,
                belongsToMeta: $prepared['belongsToMeta'],
                belongsToManyMeta: $prepared['belongsToManyMeta'],
            )
        );

        $migrationContent = $this->renderStubFile(
            'scaffolding/crud/migration.php.stub',
            $this->eloquentStackRenderer->buildMigrationReplacements(
                table: $table,
                fields: $fields,
                belongsToMeta: $prepared['belongsToMeta'],
                belongsToManyMeta: $prepared['belongsToManyMeta'],
            )
        );

        $seederContent = $this->renderStubFile(
            'scaffolding/crud/seeder.php.stub',
            $this->eloquentStackRenderer->buildSeederReplacements(
                namespace: $seederTarget['fullNamespace'],
                seederClass: $seederTarget['className'],
                modelFqcn: $modelFqcn,
                fields: $fields,
                belongsToMeta: $prepared['belongsToMeta'],
                belongsToManyMeta: $prepared['belongsToManyMeta'],
            )
        );

        $dtoContent = $this->renderStubFile(
            'scaffolding/crud/dto.php.stub',
            $this->renderer->buildDtoReplacements($dtoTarget['fullNamespace'], $dtoTarget['className'], $fields)
        );

        $repoInterfaceContent = $this->renderStubFile(
            'scaffolding/crud/repository_interface.php.stub',
            [
                'namespace' => $repoInterfaceTarget['fullNamespace'],
                'class' => $repoInterfaceTarget['className'],
                'dto_import' => "use {$dtoFqcn};",
                'dto_class' => $dtoTarget['className'],
            ]
        );

        $repoEloquentContent = $this->renderStubFile(
            'scaffolding/crud/repository_eloquent.php.stub',
            $this->eloquentRenderer->buildRepositoryReplacements(
                namespace: $repoConcreteTarget['fullNamespace'],
                repoClass: $repoConcreteTarget['className'],
                interfaceFqcn: $repoInterfaceFqcn,
                dtoFqcn: $dtoFqcn,
                inspection: $prepared['inspection'],
                fields: $fields,
            )
        );

        $serviceContent = $this->renderStubFile(
            'scaffolding/crud/service.php.stub',
            $this->renderer->buildServiceReplacements(
                namespace: $serviceTarget['fullNamespace'],
                serviceClass: $serviceTarget['className'],
                dtoFqcn: $dtoFqcn,
                repoInterfaceFqcn: $repoInterfaceFqcn,
                defaultRepoFqcn: $repoConcreteFqcn,
                fields: $fields,
                listFields: $listFields,
            )
        );

        $meta = new CrudServiceMetadata(
            serviceFqcn: $serviceFqcn,
            dtoFqcn: $dtoFqcn,
            isListable: true,
            isDetailable: true,
            isCreatable: true,
            isUpdatable: true,
            isDeletable: true,
            fields: $fields,
        );

        $files = [
            ['label' => 'Eloquent Model', 'path' => $modelTarget['filePath'], 'content' => $modelContent],
            ['label' => 'Migration', 'path' => $migrationPath, 'content' => $migrationContent],
            ['label' => 'Seeder', 'path' => $seederTarget['filePath'], 'content' => $seederContent],
            ['label' => 'DTO', 'path' => $dtoTarget['filePath'], 'content' => $dtoContent],
            ['label' => 'Repository Contract', 'path' => $repoInterfaceTarget['filePath'], 'content' => $repoInterfaceContent],
            ['label' => 'Eloquent Repository', 'path' => $repoConcreteTarget['filePath'], 'content' => $repoEloquentContent],
            ['label' => 'Service', 'path' => $serviceTarget['filePath'], 'content' => $serviceContent],
        ];

        foreach ($prepared['inspection']->missingLookupServices() as $relation) {
            $lookupRel = str_starts_with($relation->resolvedServiceFqcn, 'App\\Services\\')
                ? substr($relation->resolvedServiceFqcn, strlen('App\\Services\\'))
                : class_basename($relation->resolvedServiceFqcn);
            $lookupTarget = $this->resolveTarget(
                str_replace('\\', '/', $lookupRel),
                'App\\Services',
                app_path('Services'),
            );

            if ($this->filesystem->exists($lookupTarget['filePath']) && ! $force) {
                continue;
            }

            $lookupContent = $this->renderStubFile(
                'scaffolding/crud/lookup_service.php.stub',
                $this->eloquentRenderer->buildLookupServiceReplacements(
                    namespace: $lookupTarget['fullNamespace'],
                    serviceClass: $lookupTarget['className'],
                    relation: $relation,
                )
            );
            $files[] = ['label' => 'Lookup Service', 'path' => $lookupTarget['filePath'], 'content' => $lookupContent];
        }

        $bindingHint = "\$this->app->bind(\\{$repoInterfaceFqcn}::class, \\{$repoConcreteFqcn}::class);";
        $postHints = [
            'Next database steps:',
            '  php artisan migrate',
            "  php artisan db:seed --class=\"{$seederFqcn}\"",
        ];

        return [$meta, $files, $bindingHint, $postHints];
    }

    private function resolveCreateTableMigrationPath(string $table): string
    {
        $pattern = database_path("migrations/*_create_{$table}_table.php");
        $matches = glob($pattern);
        if (is_array($matches) && $matches !== []) {
            sort($matches);

            return (string) end($matches);
        }

        return database_path('migrations/'.date('Y_m_d_His')."_create_{$table}_table.php");
    }

    /**
     * Plan full Clean-Architecture scaffolding backed by an Eloquent Model:
     * DTO + RepositoryInterface + EloquentRepository + Service + auto-generated LookupServices.
     *
     * @param  array{className: string, fullNamespace: string, subPath: string, filePath: string}  $screenTarget
     * @param  list<string>|null  $listFields
     * @return array{0: CrudServiceMetadata, 1: list<array{label: string, path: string, content: string}>, 2: string}
     */
    protected function planEloquentStackScaffolding(
        string $screenName,
        array $screenTarget,
        string $modelOption,
        ?string $serviceOption,
        ?string $overrideFields,
        ?string $exceptSpec,
        ?array $listFields,
        bool $force,
    ): array {
        $entityPath = $this->inferEntityBaseName($screenName, $serviceOption);
        $servicesSubNamespace = str_replace('/', '\\', $screenTarget['subPath']);

        $inspection = $this->modelInspector->inspect(
            rawModel: $modelOption,
            servicesSubNamespace: $servicesSubNamespace,
            overrideFieldsSpec: $overrideFields,
            exceptSpec: $exceptSpec,
        );
        $fields = $inspection->fields;
        $this->validateListFields($fields, $listFields);

        $dtoTarget = $this->resolveTarget(
            $entityPath,
            $this->config->dtosNamespace,
            $this->config->dtosPath,
            forceSuffix: 'DTO',
        );
        $repoInterfaceTarget = $this->resolveTarget($entityPath, 'App\\Contracts\\Repositories', app_path('Contracts/Repositories'), forceSuffix: 'RepositoryInterface');

        $normalizedParts = array_values(array_filter(explode('/', str_replace('\\', '/', $entityPath))));
        $entityShort = $this->pascalize((string) array_pop($normalizedParts));
        $subPrefix = $normalizedParts !== [] ? implode('/', $normalizedParts).'/' : '';
        $repoConcreteName = $subPrefix.'Eloquent'.$entityShort.'Repository';
        $repoConcreteTarget = $this->resolveTarget($repoConcreteName, 'App\\Repositories', app_path('Repositories'));

        $serviceTargetName = $serviceOption ?? $entityPath;
        $serviceTarget = $this->resolveTarget($serviceTargetName, 'App\\Services', app_path('Services'), forceSuffix: 'Service');

        /** @var class-string $dtoFqcn */
        $dtoFqcn = $dtoTarget['fullNamespace'].'\\'.$dtoTarget['className'];
        $repoInterfaceFqcn = $repoInterfaceTarget['fullNamespace'].'\\'.$repoInterfaceTarget['className'];
        $repoConcreteFqcn = $repoConcreteTarget['fullNamespace'].'\\'.$repoConcreteTarget['className'];
        /** @var class-string $serviceFqcn */
        $serviceFqcn = $serviceTarget['fullNamespace'].'\\'.$serviceTarget['className'];

        $dtoContent = $this->renderStubFile(
            'scaffolding/crud/dto.php.stub',
            $this->renderer->buildDtoReplacements($dtoTarget['fullNamespace'], $dtoTarget['className'], $fields)
        );

        $repoInterfaceContent = $this->renderStubFile(
            'scaffolding/crud/repository_interface.php.stub',
            [
                'namespace' => $repoInterfaceTarget['fullNamespace'],
                'class' => $repoInterfaceTarget['className'],
                'dto_import' => "use {$dtoFqcn};",
                'dto_class' => $dtoTarget['className'],
            ]
        );

        $repoEloquentContent = $this->renderStubFile(
            'scaffolding/crud/repository_eloquent.php.stub',
            $this->eloquentRenderer->buildRepositoryReplacements(
                namespace: $repoConcreteTarget['fullNamespace'],
                repoClass: $repoConcreteTarget['className'],
                interfaceFqcn: $repoInterfaceFqcn,
                dtoFqcn: $dtoFqcn,
                inspection: $inspection,
                fields: $fields,
            )
        );

        $serviceContent = $this->renderStubFile(
            'scaffolding/crud/service.php.stub',
            $this->renderer->buildServiceReplacements(
                namespace: $serviceTarget['fullNamespace'],
                serviceClass: $serviceTarget['className'],
                dtoFqcn: $dtoFqcn,
                repoInterfaceFqcn: $repoInterfaceFqcn,
                defaultRepoFqcn: $repoConcreteFqcn,
                fields: $fields,
                listFields: $listFields,
            )
        );

        $meta = new CrudServiceMetadata(
            serviceFqcn: $serviceFqcn,
            dtoFqcn: $dtoFqcn,
            isListable: true,
            isDetailable: true,
            isCreatable: true,
            isUpdatable: true,
            isDeletable: true,
            fields: $fields,
        );

        $files = [
            ['label' => 'DTO', 'path' => $dtoTarget['filePath'], 'content' => $dtoContent],
            ['label' => 'Repository Contract', 'path' => $repoInterfaceTarget['filePath'], 'content' => $repoInterfaceContent],
            ['label' => 'Eloquent Repository', 'path' => $repoConcreteTarget['filePath'], 'content' => $repoEloquentContent],
            ['label' => 'Service', 'path' => $serviceTarget['filePath'], 'content' => $serviceContent],
        ];

        foreach ($inspection->missingLookupServices() as $relation) {
            $lookupRel = str_starts_with($relation->resolvedServiceFqcn, 'App\\Services\\')
                ? substr($relation->resolvedServiceFqcn, strlen('App\\Services\\'))
                : class_basename($relation->resolvedServiceFqcn);
            $lookupTarget = $this->resolveTarget(
                str_replace('\\', '/', $lookupRel),
                'App\\Services',
                app_path('Services'),
            );

            if ($this->filesystem->exists($lookupTarget['filePath']) && ! $force) {
                continue;
            }

            $lookupContent = $this->renderStubFile(
                'scaffolding/crud/lookup_service.php.stub',
                $this->eloquentRenderer->buildLookupServiceReplacements(
                    namespace: $lookupTarget['fullNamespace'],
                    serviceClass: $lookupTarget['className'],
                    relation: $relation,
                )
            );
            $files[] = ['label' => 'Lookup Service', 'path' => $lookupTarget['filePath'], 'content' => $lookupContent];
        }

        $bindingHint = "\$this->app->bind(\\{$repoInterfaceFqcn}::class, \\{$repoConcreteFqcn}::class);";

        return [$meta, $files, $bindingHint];
    }

    private function inferScreenNameFromModel(string $rawModel): string
    {
        $normalized = str_replace('\\', '/', ltrim(trim($rawModel), '\\'));
        if (str_starts_with($normalized, 'App/Models/')) {
            $relative = substr($normalized, strlen('App/Models/'));
        } else {
            $parts = array_values(array_filter(explode('/', $normalized)));
            $relative = (count($parts) > 1 && in_array($parts[0], ['App', 'Tests', 'Idei'], true))
                ? (string) end($parts)
                : implode('/', $parts);
        }

        $segments = array_values(array_filter(explode('/', $relative)));
        $last = (string) array_pop($segments);
        $screenClass = $this->pascalize($last).'Manager';

        return ($segments !== [] ? implode('/', $segments).'/' : '').$screenClass;
    }

    /**
     * @param  array{className: string, fullNamespace: string, subPath: string, filePath: string}  $screenTarget
     * @param  array{langKey: string, relativePath: string, humanName: string}  $screenLangTarget
     * @param  array{declaration: ?string, import: ?string, normalized: string}  $layoutInfo
     * @return list<array{label: string, path: string, content: string}>
     */
    /**
     * @param  array{className: string, fullNamespace: string, subPath: string, filePath: string}  $screenTarget
     * @param  array{langKey: string, relativePath: string, humanName: string}  $screenLangTarget
     * @param  array{declaration: ?string, import: ?string, normalized: string}  $layoutInfo
     * @param  list<string>  $extraTopics
     * @return list<array{label: string, path: string, content: string}>
     */
    protected function planUiScaffolding(
        string $rawScreenName,
        array $screenTarget,
        array $screenLangTarget,
        string $visibilityEnum,
        array $layoutInfo,
        CrudServiceMetadata $meta,
        string $listMode,
        bool $i18n,
        bool $withTest,
        bool $withRefreshButton = true,
        ?int $pollSeconds = null,
        array $extraTopics = [],
        bool $withJobs = false,
    ): array {
        $files = [];
        $requestFqcn = null;
        $requestTarget = null;
        $requestLangTarget = null;

        if ($meta->isMutable()) {
            $requestName = ($screenTarget['subPath'] !== '' ? $screenTarget['subPath'].'/' : '').'Save'.$screenTarget['className'].'Request';
            $requestTarget = $this->resolveTarget(
                $requestName,
                $this->config->requestsNamespace,
                $this->config->requestsPath,
                forceSuffix: 'Request',
            );
            $requestLangTarget = $this->resolveLangTarget('requests', $requestName, forceSuffix: 'Request');
            $requestFqcn = $requestTarget['fullNamespace'].'\\'.$requestTarget['className'];
        }

        $screenStub = $meta->isReadOnly()
            ? 'scaffolding/crud/screen_readonly.php.stub'
            : 'scaffolding/crud/screen.php.stub';

        $screenPhp = $this->renderStubFile(
            $screenStub,
            $this->renderer->buildScreenReplacements(
                namespace: $screenTarget['fullNamespace'],
                className: $screenTarget['className'],
                visibilityEnum: $visibilityEnum,
                layoutInfo: $layoutInfo,
                meta: $meta,
                requestFqcn: $requestFqcn,
                listMode: $listMode,
                withRefreshButton: $withRefreshButton,
                pollSeconds: $pollSeconds,
                withJobs: $withJobs,
            )
        );
        $files[] = ['label' => 'Screen', 'path' => $screenTarget['filePath'], 'content' => $screenPhp];

        $yamlPath = dirname($screenTarget['filePath']).'/'.Str::kebab($screenTarget['className']).'.layout.yaml';
        $yamlStub = match ($listMode) {
            'grid' => 'scaffolding/crud/screen_grid.layout.yaml.stub',
            'table' => 'scaffolding/crud/screen_table.layout.yaml.stub',
            default => 'scaffolding/crud/screen.layout.yaml.stub',
        };
        $yamlContent = $this->renderStubFile(
            $yamlStub,
            $this->renderer->buildLayoutYamlReplacements(
                className: $screenTarget['className'],
                meta: $meta,
                listMode: $listMode,
                withRefreshButton: $withRefreshButton,
                pollSeconds: $pollSeconds,
                extraTopics: $extraTopics,
                withJobs: $withJobs,
            )
        );
        $files[] = ['label' => 'Layout YAML', 'path' => $yamlPath, 'content' => $yamlContent];

        if ($requestTarget !== null) {
            $requestPhp = $this->renderStubFile(
                'scaffolding/crud/request.php.stub',
                $this->renderer->buildRequestReplacements(
                    namespace: $requestTarget['fullNamespace'],
                    requestClassName: $requestTarget['className'],
                    meta: $meta,
                    i18n: $i18n,
                )
            );
            $files[] = ['label' => 'UIRequest', 'path' => $requestTarget['filePath'], 'content' => $requestPhp];
        }

        if ($i18n) {
            $langReplacements = $this->renderer->buildLangReplacements($screenLangTarget['humanName'], $meta, $withJobs);
            $baseLangPath = function_exists('lang_path') ? lang_path() : base_path('lang');

            foreach ($this->resolveActiveLocales() as $locale) {
                $screenLangStub = $this->filesystem->exists($this->stubsPath("scaffolding/crud/lang_screen_{$locale}.php.stub"))
                    ? "scaffolding/crud/lang_screen_{$locale}.php.stub"
                    : 'scaffolding/crud/lang_screen_en.php.stub';

                $screenLangPath = rtrim($baseLangPath, '/\\').'/'.$locale.'/'.ltrim($screenLangTarget['relativePath'], '/\\');
                $files[] = [
                    'label' => "Translation ({$locale})",
                    'path' => $screenLangPath,
                    'content' => $this->renderStubFile($screenLangStub, $langReplacements),
                ];

                if ($requestLangTarget !== null) {
                    $reqLangStub = $this->filesystem->exists($this->stubsPath("scaffolding/crud/lang_request_{$locale}.php.stub"))
                        ? "scaffolding/crud/lang_request_{$locale}.php.stub"
                        : 'scaffolding/crud/lang_request_en.php.stub';

                    $reqLangPath = rtrim($baseLangPath, '/\\').'/'.$locale.'/'.ltrim($requestLangTarget['relativePath'], '/\\');
                    $files[] = [
                        'label' => "Request Translation ({$locale})",
                        'path' => $reqLangPath,
                        'content' => $this->renderStubFile($reqLangStub, $langReplacements),
                    ];
                }
            }
        }

        if ($withTest) {
            $screenFqcn = $screenTarget['fullNamespace'].'\\'.$screenTarget['className'];
            $testSubPath = $screenTarget['subPath'] !== '' ? $screenTarget['subPath'].'/' : '';
            $testPath = base_path('tests/Feature/'.$testSubPath.$screenTarget['className'].'ScreenTest.php');
            $testStub = match ($listMode) {
                'grid' => 'scaffolding/crud/test_grid.pest.php.stub',
                'table' => 'scaffolding/crud/test_table.pest.php.stub',
                default => 'scaffolding/crud/test.pest.php.stub',
            };
            $testContent = $this->renderStubFile(
                $testStub,
                $this->renderer->buildTestReplacements(
                    screenFqcn: $screenFqcn,
                    screenClassName: $screenTarget['className'],
                    visibilityEnum: $visibilityEnum,
                    meta: $meta,
                    listMode: $listMode,
                )
            );
            $files[] = ['label' => 'Pest Test', 'path' => $testPath, 'content' => $testContent];
        }

        return $files;
    }

    /**
     * @param  array<string, string>  $replacements
     */
    protected function renderStubFile(string $relativeStubPath, array $replacements): string
    {
        $resolvedPath = $this->stubsPath($relativeStubPath);
        if (! $this->filesystem->exists($resolvedPath)) {
            throw new InvalidArgumentException("Stub file [{$resolvedPath}] does not exist.");
        }

        if ($this->hasPublishedStubOverride($relativeStubPath)) {
            $this->line("  <fg=cyan>↺</> Using custom stub: {$resolvedPath}");
        }

        return $this->renderStubContent($this->filesystem->get($resolvedPath), $replacements);
    }

    protected function renderCapabilitiesSummary(CrudServiceMetadata $meta): void
    {
        $caps = [
            'Listable' => $meta->isListable,
            'Detailable' => $meta->isDetailable,
            'Creatable' => $meta->isCreatable,
            'Updatable' => $meta->isUpdatable,
            'Deletable' => $meta->isDeletable,
        ];

        $badges = [];
        foreach ($caps as $label => $enabled) {
            $badges[] = ($enabled ? '<fg=green>✓</>' : '<fg=gray>✗</>').' '.$label;
        }

        $fieldNames = array_map(
            static fn (CrudFieldDescriptor $f): string => "{$f->property}:{$f->widget}",
            $meta->fields
        );

        $this->line('Service: <comment>'.$meta->serviceFqcn.'</comment>');
        $this->line('Detail DTO: <comment>'.$meta->dtoFqcn.'</comment>');
        $this->line('Capabilities: '.implode('  ', $badges));
        $this->line('Fields: '.($fieldNames !== [] ? implode(', ', $fieldNames) : '(none)'));
    }

    /**
     * @return array{0: string, 1: ?string, 2: ?string, 3: ?string, 4: ?string, 5: string, 6: string, 7: bool, 8: bool, 9: bool}
     */
    private function runInteractiveWizard(
        string $name,
        ?string $domainOption,
        ?string $serviceOption,
        ?string $stackDriver,
        ?string $fieldsOption,
        string $listMode,
        string $visibility,
        bool $i18n,
        bool $withTest,
        bool $runDiscover,
    ): array {
        if ($name === '') {
            $asked = $this->ask('Screen name (e.g. Catalog/ProductManager)');
            $name = is_string($asked) ? trim($asked) : '';
        }

        if ($serviceOption === null && $stackDriver === null) {
            $candidates = $this->inspector->discoverCandidateServices(app_path('Services'));
            $modeChoices = ['Use an existing Service', 'Scaffold a new DTO + Repository + Service stack'];
            $chosenMode = $this->choice('How should this Master-Detail screen connect to data?', $modeChoices, 0);

            if ($chosenMode === $modeChoices[0]) {
                if ($candidates !== []) {
                    $chosenService = $this->choice('Select an existing Master-Detail Service', $candidates, 0);
                    $serviceOption = is_string($chosenService) ? $chosenService : null;
                } else {
                    $askedService = $this->ask('Service class (FQCN or relative to App\\Services, e.g. Catalog/ProductService)');
                    $serviceOption = is_string($askedService) && trim($askedService) !== '' ? trim($askedService) : null;
                }
            } else {
                if ($domainOption === null && ! str_contains(str_replace('\\', '/', $name), '/')) {
                    $knownDomains = $this->domainResolver->discoverDomains();
                    if ($knownDomains !== []) {
                        $createChoice = '+ Create new domain';
                        $chosenDomain = $this->choice(
                            'Select Domain / Package for this stack',
                            [...$knownDomains, $createChoice],
                            0
                        );
                        if ($chosenDomain === $createChoice) {
                            $askedDomain = $this->ask('New Domain / Package name (e.g. Catalog)');
                            $domainOption = is_string($askedDomain) && trim($askedDomain) !== '' ? trim($askedDomain) : null;
                        } elseif (is_string($chosenDomain)) {
                            $domainOption = $chosenDomain;
                        }
                    } else {
                        $askedDomain = $this->ask('Domain / Package name (e.g. Catalog)');
                        $domainOption = is_string($askedDomain) && trim($askedDomain) !== '' ? trim($askedDomain) : null;
                    }
                }

                $chosenDriver = $this->choice('Select persistence driver for the Repository', self::SUPPORTED_STACK_DRIVERS, 0);
                $stackDriver = is_string($chosenDriver) ? $chosenDriver : 'eloquent';

                if ($fieldsOption === null) {
                    $askedFields = $this->ask(
                        'DTO fields (comma-separated, e.g. sku:string,name:string,price:float,active:bool)',
                        'name:string,description:text?,active:bool'
                    );
                    $fieldsOption = is_string($askedFields) ? trim($askedFields) : null;
                }
            }
        }

        $chosenList = $this->choice('Master list presentation?', self::SUPPORTED_LIST_MODES, $listMode);
        $listMode = is_string($chosenList) ? $chosenList : $listMode;

        $chosenVis = $this->choice('Screen visibility?', ['public', 'authenticated', 'guest'], $visibility);
        $visibility = is_string($chosenVis) ? $chosenVis : $visibility;

        $i18n = $this->confirm('Generate i18n translation files?', $i18n);
        $withTest = $this->confirm('Generate a Pest feature test?', $withTest);
        $runDiscover = $this->confirm('Run php artisan usim:discover now?', $runDiscover);

        return [$name, $domainOption, $serviceOption, $stackDriver, $fieldsOption, $listMode, $visibility, $i18n, $withTest, $runDiscover];
    }

    private function inferEntityBaseName(string $screenName, ?string $serviceOption): string
    {
        $source = $serviceOption ?? $screenName;
        $normalized = str_replace('\\', '/', trim($source));
        $parts = array_values(array_filter(explode('/', $normalized)));
        $rawBase = (string) array_pop($parts);

        foreach (['Manager', 'Explorer', 'Crud', 'Screen', 'Admin', 'Service'] as $suffix) {
            if (str_ends_with($rawBase, $suffix) && strlen($rawBase) > strlen($suffix)) {
                $rawBase = substr($rawBase, 0, -strlen($suffix));
                break;
            }
        }

        $entity = Str::singular($this->pascalize($rawBase));
        if ($entity === '') {
            $entity = 'Item';
        }

        return ($parts !== [] ? implode('/', $parts).'/' : '').$entity;
    }

    protected function handleUndo(bool $dryRun, bool $force): int
    {
        $entry = $this->history->peek();
        $exitCode = $this->undoRunner->execute(
            command: $this,
            history: $this->history,
            commandName: 'usim:crud',
            dryRun: $dryRun,
            force: $force,
        );

        if ($exitCode === self::SUCCESS && ! $dryRun && $entry !== null) {
            $registeredDomain = $entry['registered_domain'] ?? null;
            if (is_string($registeredDomain) && $registeredDomain !== '' && $this->domainResolver->unregisterDomainFromMap($registeredDomain)) {
                $this->line("  - Removed domain '{$registeredDomain}' from usim-map.yaml");
            }
        }

        return $exitCode;
    }

    /**
     * @return list<string>|null
     */
    private function parseListFieldsOption(?string $raw): ?array
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $parsed = array_values(array_filter(
            array_map(static fn (string $token): string => trim($token), explode(',', $raw)),
            static fn (string $token): bool => $token !== ''
        ));

        return $parsed !== [] ? $parsed : null;
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     * @param  list<string>|null  $listFields
     */
    private function validateListFields(array $fields, ?array $listFields): void
    {
        if ($listFields === null) {
            return;
        }

        $known = [];
        foreach ($fields as $field) {
            $known[$field->property] = true;
            $known[$field->snakeName] = true;
        }

        $unknown = [];
        foreach ($listFields as $name) {
            if (! isset($known[$name])) {
                $unknown[] = $name;
            }
        }

        if ($unknown !== []) {
            $available = implode(', ', array_map(static fn (CrudFieldDescriptor $f): string => $f->property, $fields));
            throw new InvalidArgumentException(
                sprintf(
                    'Unknown field(s) in --list-fields: %s. Available fields: %s.',
                    implode(', ', $unknown),
                    $available !== '' ? $available : '(none)',
                )
            );
        }
    }

    private function writePlannedFile(string $filePath, string $content): void
    {
        $directory = dirname($filePath);
        if (! $this->filesystem->isDirectory($directory)) {
            $this->filesystem->makeDirectory($directory, 0755, true);
        }

        $this->filesystem->put($filePath, $content);
    }
}
