<?php

namespace Idei\Usim\Console\Commands;

use Idei\Usim\Console\Commands\Concerns\ConfiguresRootEnvironment;
use Idei\Usim\Console\Commands\Concerns\InstallsActorsManagerScaffolding;
use Idei\Usim\Console\Commands\Concerns\InstallsDatabaseScaffolding;
use Idei\Usim\Console\Commands\Concerns\InstallsLangStubs;
use Idei\Usim\Console\Commands\Concerns\InstallsTranslationManagerScaffolding;
use Idei\Usim\Console\Commands\Concerns\RegistersPackageHelperAutoload;
use Idei\Usim\Console\Commands\Support\Install\InstallPlan;
use Idei\Usim\Console\Commands\Support\Install\InstallWebStream;
use Idei\Usim\Console\Commands\Support\LocalWebSessionLauncher;
use Idei\Usim\Design\DesignSessionManager;
use Idei\Usim\Console\Commands\Support\InstallAppScaffoldingManager;
use Idei\Usim\Console\Commands\Support\InstallContextResolver;
use Idei\Usim\Console\Commands\Support\InstallEnvironmentManager;
use Idei\Usim\Console\Commands\Support\InstallExecutionRollbackManager;
use Idei\Usim\Console\Commands\Support\InstallMigrationStatusChecker;
use Idei\Usim\Console\Commands\Support\InstallScaffoldingManager;
use Idei\Usim\Console\Commands\Support\InstallStateManager;
use Idei\Usim\Console\Commands\Support\InstallStubPublisher;
use Idei\Usim\Console\Commands\Support\InstallUserPolicyConfigurator;
use Idei\Usim\Console\Commands\Support\InstallWorkflowBuilder;
use Idei\Usim\Console\Commands\Support\MissingDatabaseException;
use Idei\Usim\Console\Commands\Support\SeedAccessControl;
use Idei\Usim\Persistence\Support\PackageMigrationPathResolver;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Throwable;

class InstallCommand extends Command
{
    use ConfiguresRootEnvironment;
    use InstallsActorsManagerScaffolding;
    use InstallsDatabaseScaffolding;
    use InstallsLangStubs;
    use InstallsTranslationManagerScaffolding;
    use RegistersPackageHelperAutoload;

    protected $signature = 'usim:install
                            {--force : Overwrite existing files}
                            {--skip-icons : Skip publishing standard USIM SVG icons}
                            {--user-mode= : User & unit workflow preset (none|single|institutional|collaborative)}
                            {--with-approval : Require manual approval after registration (enables Registered waiting screen)}
                            {--without-approval : Grant immediate access after registration without waiting screen}
                            {--with-devices : Enable hardware devices / IoT module and roles}
                            {--without-devices : Disable hardware devices / IoT module and roles}
                            {--with-device-api-keys : Enable hashed API keys for headless IoT devices}
                            {--without-device-api-keys : Disable IoT device API keys}
                            {--with-personal-devices : Enable personal devices bound to human users (VR, accessibility, elder care)}
                            {--without-personal-devices : Disable personal delegated devices}
                            {--with-i18n-management : Enable language & translation management screens and translator role}
                            {--without-i18n-management : Disable language & translation management screens (keeps runtime locale switching)}
                            {--with-invitations : Enable single-use user invitation codes}
                            {--without-invitations : Disable user invitation codes}
                            {--with-username : Enable @username identification and login}
                            {--without-username : Disable @username identification}
                            {--membership-policy= : Collaborative unit join policy (invitation|direct)}
                            {--roles= : Additional roles to seed (e.g. editor:articles.edit+home.access,viewer)}
                            {--permissions= : Additional permissions to seed (comma-separated)}
                            {--web : Launch the local interactive Web Installer & Actors/Devices Modeler}
                            {--url= : Base URL override when using --web}
                            {--port= : Localhost port override when using --web}
                            {--no-open : Print the signed Web Installer URL without opening the browser}
                            {--no-serve : Do not auto-start a temporary local server when using --web}';

    protected $description = 'Install the USIM framework scaffolding';

    protected Filesystem $files;

    protected InstallStateManager $installStateManager;

    protected InstallAppScaffoldingManager $installAppScaffoldingManager;

    protected SeedAccessControl $installAccessSynchronizer;

    protected InstallContextResolver $installContextResolver;

    protected InstallEnvironmentManager $installEnvironmentManager;

    protected InstallExecutionRollbackManager $installExecutionRollbackManager;

    protected InstallMigrationStatusChecker $installMigrationStatusChecker;

    protected InstallScaffoldingManager $installScaffoldingManager;

    protected InstallWorkflowBuilder $installWorkflowBuilder;

    protected InstallStubPublisher $installStubPublisher;

    protected InstallUserPolicyConfigurator $installUserPolicyConfigurator;

    protected ?InstallPlan $resolvedInstallPlan = null;

    protected bool $force;

    protected bool $skipIcons = false;

    /** @var array<string, string> */
    protected array $rootUserEnvValues = [];

    /** @var array{permissions_created:int,permissions_total:int,roles_created:int,roles_total:int,users_created:int,users_updated:int,languages_created:int,languages_updated:int,units_created?:int,units_updated?:int,units_total?:int} */
    protected array $syncStats = [
        'permissions_created' => 0,
        'permissions_total' => 0,
        'roles_created' => 0,
        'roles_total' => 0,
        'users_created' => 0,
        'users_updated' => 0,
        'languages_created' => 0,
        'languages_updated' => 0,
        'units_created' => 0,
        'units_updated' => 0,
        'units_total' => 0,
    ];

    /**
     * Namespace configuration — derived from the app's screens config.
     */
    protected string $screensNamespace;

    protected string $screensPath;

    protected string $componentsNamespace;

    protected string $componentsPath;

    protected string $layoutsNamespace;

    protected string $layoutsPath;

    protected string $navigationNamespace;

    protected string $navigationPath;

    public function __construct(
        Filesystem $files
    ) {
        parent::__construct();
        $this->files = $files;
        $this->installStateManager = app(InstallStateManager::class);
        $this->installAppScaffoldingManager = app(InstallAppScaffoldingManager::class);
        $this->installAccessSynchronizer = app(SeedAccessControl::class);
        $this->installContextResolver = app(InstallContextResolver::class);
        $this->installEnvironmentManager = app(InstallEnvironmentManager::class);
        $this->installExecutionRollbackManager = app(InstallExecutionRollbackManager::class);
        $this->installMigrationStatusChecker = app(InstallMigrationStatusChecker::class);
        $this->installScaffoldingManager = app(InstallScaffoldingManager::class);
        $this->installStubPublisher = app(InstallStubPublisher::class);
        $this->installWorkflowBuilder = app(InstallWorkflowBuilder::class);
        $this->installUserPolicyConfigurator = app(InstallUserPolicyConfigurator::class);
    }

    public function handle(): int
    {
        if ((bool) $this->option('web')) {
            return $this->launchWebInstaller();
        }

        $this->force = (bool) $this->option('force');
        $this->skipIcons = (bool) $this->option('skip-icons');
        $this->initializeNamespaces();

        $this->info('Installing USIM scaffolding...');
        $this->showExistingStateIfPresent();
        $this->newLine();

        $envPath = '';

        $this->installExecutionRollbackManager->begin($this->rollbackTrackedPaths());

        /** @var array<int, array{key:string,label:string,run:callable():void}> $steps */
        $steps = $this->buildWorkflowSteps($envPath);

        $this->installStateManager->start(count($steps));

        try {
            $totalSteps = count($steps);

            foreach ($steps as $index => $step) {
                /** @var array{key:string,label:string,run:callable():void} $step */
                $this->runInstallStep(
                    stepKey: $step['key'],
                    label: $step['label'],
                    index: $index + 1,
                    total: $totalSteps,
                    callback: $step['run']
                );
            }

            $this->installStateManager->finish($this->syncStats);
            $this->installExecutionRollbackManager->cleanup();
        } catch (Throwable $exception) {
            if ($exception instanceof MissingDatabaseException) {
                $this->installExecutionRollbackManager->rollback();
                $this->installStateManager->markRolledBack($exception->getMessage());
                $this->installExecutionRollbackManager->cleanup();

                $statePath = $this->installStateManager->getPath();
                $this->components->error("USIM installation was rolled back because database is missing. State was persisted in {$statePath}.");
                $this->components->error($exception->getMessage());

                return self::FAILURE;
            }

            $this->installExecutionRollbackManager->cleanup();
            $this->installStateManager->fail($exception);
            $statePath = $this->installStateManager->getPath();
            $this->components->error("USIM installation failed. State was persisted for troubleshooting in {$statePath}.");
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('USIM installed successfully!');
        $this->newLine();
        $this->printPostInstallInstructions();

        return self::SUCCESS;
    }

    protected function launchWebInstaller(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('usim:install --web is restricted to local development environments (`APP_ENV=local`).');

            return self::FAILURE;
        }

        /** @var DesignSessionManager $sessions */
        $sessions = app(DesignSessionManager::class);
        $token = $sessions->createToken();
        $baseUrl = LocalWebSessionLauncher::resolveBaseUrl($this->option('url'), $this->option('port'));
        $query = ['token' => $token];
        if ((bool) $this->option('force')) {
            $query['mode'] = 'install';
        }
        $url = rtrim($baseUrl, '/').'/_usim/install?'.http_build_query($query);

        $explicitUrl = is_string($this->option('url')) && trim($this->option('url')) !== '';
        $explicitPort = is_scalar($this->option('port')) && trim((string) $this->option('port')) !== '';
        $target = LocalWebSessionLauncher::parseLocalServerTarget($baseUrl);
        $alreadyListening = $target !== null && LocalWebSessionLauncher::isServerListening($target['host'], $target['port']);
        $shouldAutoServe = ! (bool) $this->option('no-serve') && ! app()->environment('testing');

        /** @var InstallWebStream $stream */
        $stream = app(InstallWebStream::class);

        if ($alreadyListening && $target !== null && $shouldAutoServe) {
            if (LocalWebSessionLauncher::probeUsimInstallerServer($target['host'], $target['port'], $token)) {
                if (! app()->environment('testing')) {
                    $stream->reset(temporaryServer: false);
                }
                if ($this->input->isInteractive()) {
                    return LocalWebSessionLauncher::watchStreamUntilInterrupted(
                        command: $this,
                        stream: $stream,
                        url: $url,
                        title: 'USIM Web Installer & Access Modeler',
                    );
                }
            } else {
                if ($explicitUrl || $explicitPort) {
                    $this->error("Port {$target['port']} on {$target['host']} is already in use by another process or project.");
                    $this->line('Stop that process or re-run with a different port, e.g. `php artisan usim:install --web --port='.($target['port'] + 1).'`.');

                    return self::FAILURE;
                }

                $freePort = LocalWebSessionLauncher::findAvailableLocalPort($target['host'], $target['port'] + 1);
                if ($freePort === null) {
                    $this->error("Port {$target['port']} is already in use and no free localhost port was found.");

                    return self::FAILURE;
                }

                $this->warn("Port {$target['port']} is already in use by another process/project. Using http://{$target['bind_host']}:{$freePort} instead.");
                $target['port'] = $freePort;
                $url = "http://{$target['bind_host']}:{$freePort}/_usim/install?".http_build_query($query);
                $alreadyListening = false;
            }
        }

        if (! $alreadyListening && $target !== null && $shouldAutoServe) {
            if (! app()->environment('testing')) {
                $stream->reset(temporaryServer: true);
            }

            return LocalWebSessionLauncher::serveUntilInterrupted(
                command: $this,
                bindHost: $target['bind_host'],
                probeHost: $target['host'],
                port: $target['port'],
                url: $url,
                title: 'USIM Web Installer & Access Modeler',
                stream: $stream,
            );
        }

        $this->info('USIM Web Installer & Access Modeler');
        $this->line("  URL: <fg=cyan>{$url}</>");
        $this->line('  <fg=gray>Local-only session token expires in 4 hours.</>');

        if (! (bool) $this->option('no-open') && ! app()->environment('testing')) {
            LocalWebSessionLauncher::tryOpenBrowser($url);
        }

        return self::SUCCESS;
    }

    protected function initializeNamespaces(): void
    {
        $namespaces = $this->installContextResolver->resolveNamespaces();
        $this->screensNamespace = $namespaces['screensNamespace'];
        $this->screensPath = $namespaces['screensPath'];
        $this->componentsNamespace = $namespaces['componentsNamespace'];
        $this->componentsPath = $namespaces['componentsPath'];
        $this->layoutsNamespace = $namespaces['layoutsNamespace'];
        $this->layoutsPath = $namespaces['layoutsPath'];
        $this->navigationNamespace = $namespaces['navigationNamespace'];
        $this->navigationPath = $namespaces['navigationPath'];
    }

    protected function installCoreScreens(): void
    {
        $this->installAppScaffoldingManager->installCoreScreens(
            context: $this->buildScaffoldingContext(),
            publishStub: function (string $stubPath, string $targetPath, bool $autoForce, array $replacements): void {
                $this->publishStub($stubPath, $targetPath, $autoForce, $replacements);
            },
            line: function (string $message): void {
                $this->line($message);
            },
            installTranslationManagerScaffolding: function (): void {
                $this->installTranslationManagerScaffolding();
            },
            installActorsManagerScaffolding: function (): void {
                $this->installActorsManagerScaffolding();
            }
        );
    }

    protected function installLanguageStubsStep(): void
    {
        $this->installLangStubs();
    }

    protected function runDiscoverScreens(): void
    {
        $this->call('usim:discover');
    }

    /**
     * @return array<int, array{key:string,label:string,run:callable():void}>
     */
    protected function buildWorkflowSteps(string &$envPath): array
    {
        return $this->installWorkflowBuilder->build(
            checkEnvironment: function (): void {
                $this->installEnvironmentManager->assertNotProductionEnvironment();
            },
            checkDatabaseReadiness: function (): void {
                $this->assertDatabaseReachableForInstall();
            },
            publishConfig: function (): void {
                $this->installScaffoldingManager->publishConfig(
                    force: $this->force,
                    info: function (string $message): void {
                        $this->info($message);
                    },
                    line: function (string $message): void {
                        $this->line($message);
                    },
                    callSilently: function (string $command, array $arguments): void {
                        $this->callSilently($command, $arguments);
                    }
                );
            },
            publishAssets: function (): void {
                $this->installScaffoldingManager->publishAssets(
                    info: function (string $message): void {
                        $this->info($message);
                    },
                    line: function (string $message): void {
                        $this->line($message);
                    },
                    callSilently: function (string $command, array $arguments): void {
                        $this->callSilently($command, $arguments);
                    }
                );
            },
            publishIcons: function (): void {
                $this->installScaffoldingManager->publishIcons(
                    force: $this->force,
                    skipIcons: $this->skipIcons,
                    info: function (string $message): void {
                        $this->info($message);
                    },
                    line: function (string $message): void {
                        $this->line($message);
                    },
                    callSilently: function (string $command, array $arguments): void {
                        $this->callSilently($command, $arguments);
                    }
                );
            },
            installCoreScreens: function (): void {
                $this->installCoreScreens();
            },
            installAuthScaffolding: function (): void {
                $this->installAuthScaffolding();
            },
            installViews: function (): void {
                $this->installScaffoldingManager->installViews(
                    newLine: function (): void {
                        $this->newLine();
                    },
                    info: function (string $message): void {
                        $this->info($message);
                    },
                    line: function (string $message): void {
                        $this->line($message);
                    },
                    stubsPath: fn (string $path): string => $this->stubsPath($path),
                    publishStub: function (string $stubPath, string $targetPath, bool $autoForce, array $replacements): void {
                        $this->publishStub($stubPath, $targetPath, $autoForce, $replacements);
                    }
                );
            },
            installResources: function (): void {
                $this->installScaffoldingManager->installResources(
                    newLine: function (): void {
                        $this->newLine();
                    },
                    info: function (string $message): void {
                        $this->info($message);
                    },
                    line: function (string $message): void {
                        $this->line($message);
                    },
                    stubsPath: fn (string $path): string => $this->stubsPath($path)
                );
            },
            installLanguageStubs: function (): void {
                $this->installLanguageStubsStep();
            },
            installWebRoutes: function (): void {
                $this->installScaffoldingManager->installWebRoutes(
                    newLine: function (): void {
                        $this->newLine();
                    },
                    info: function (string $message): void {
                        $this->info($message);
                    },
                    line: function (string $message): void {
                        $this->line($message);
                    },
                    stubsPath: fn (string $path): string => $this->stubsPath($path)
                );
            },
            appendEnvVars: function () use (&$envPath): void {
                $envPath = $this->installEnvironmentManager->appendUsimEnvVariables(
                    $this->stubsPath('env.stub'),
                    function (string $message): void {
                        $this->info($message);
                    },
                    function (string $message): void {
                        $this->line($message);
                    }
                );
            },
            configureRoot: function () use (&$envPath): void {
                $this->configureRootStep($envPath, fn (string $message) => throw new \RuntimeException($message));
                if ($this->resolvedInstallPlan !== null) {
                    $this->installUserPolicyConfigurator->applyEnv($this->resolvedInstallPlan, $envPath);
                }
            },
            registerHelpers: function (): void {
                $this->registerPackageHelpersAutoload();
            },
            upsertAccessAndLanguages: function (): void {
                $this->upsertAccessAndLanguages();
            },
            discoverScreens: function (): void {
                $this->runDiscoverScreens();
            },
            resolveInstallPlan: function (): void {
                $this->resolvedInstallPlan = $this->installUserPolicyConfigurator->resolvePlanFromCommand(
                    $this,
                    $this->input->isInteractive()
                );

                if ($this->resolvedInstallPlan === null) {
                    $this->line('  <fg=blue>→</> Non-interactive install without explicit feature flags; keeping default config/usim.php blueprint.');

                    return;
                }

                $this->installUserPolicyConfigurator->applyConfig($this->resolvedInstallPlan);

                $roleNames = implode(', ', array_keys($this->resolvedInstallPlan->roles));
                $this->line(sprintf(
                    '  <fg=green>✓</> Unit mode: %s (Spatie permission.teams=true) | Approval: %s | Devices: %s | i18n Admin: %s | Invitations: %s | @username: %s',
                    $this->resolvedInstallPlan->unitMode,
                    $this->resolvedInstallPlan->registrationApproval ? 'yes (Registered)' : 'no (direct)',
                    $this->resolvedInstallPlan->devicesEnabled ? 'yes' : 'no',
                    $this->resolvedInstallPlan->i18nManagementEnabled ? 'yes' : 'no',
                    $this->resolvedInstallPlan->invitationsEnabled ? 'yes' : 'no',
                    $this->resolvedInstallPlan->usernameEnabled ? 'yes' : 'no',
                ));
                $this->line("  <fg=green>✓</> Roles configured: {$roleNames}");
            },
        );
    }

    protected function runInstallStep(string $stepKey, string $label, int $index, int $total, callable $callback): void
    {
        $this->newLine();
        $this->info("[{$index}/{$total}] {$label}...");
        $this->installStateManager->setCurrentStep($stepKey, $label, $index, $total);
        $callback();
        $this->installStateManager->markStepCompleted($stepKey);
        $this->line('  <fg=green>✓</> Step completed');
    }

    protected function showExistingStateIfPresent(): void
    {
        $state = $this->installStateManager->read();
        if ($state === null) {
            return;
        }

        $statusValue = $state['status'] ?? 'unknown';
        $status = is_string($statusValue) ? $statusValue : 'unknown';

        $currentStep = $state['current_step'] ?? null;
        $current = 'n/a';
        if (is_array($currentStep) && isset($currentStep['label']) && is_string($currentStep['label'])) {
            $current = $currentStep['label'];
        }

        $this->line("Previous install state detected: <fg=blue>{$status}</> (last step: {$current})");
    }

    protected function upsertAccessAndLanguages(): void
    {
        $this->ensureRequiredTables();

        $this->syncStats = $this->installAccessSynchronizer->seed(
            rootUserEnvValues: $this->rootUserEnvValues,
            userModelClass: $this->resolveUserModelImport(),
            line: function (string $message): void {
                $this->line($message);
            }
        );

        $this->line('  <fg=green>✓</> Access and languages upsert completed');
    }

    protected function ensureRequiredTables(): void
    {
        $this->assertDatabaseMigrationReadyForInstall();
    }

    protected function assertDatabaseReachableForInstall(): void
    {
        $repositories = config('usim.repositories', []);
        if (! PackageMigrationPathResolver::hasAnyEloquentDriver(is_array($repositories) ? $repositories : [])) {
            return;
        }

        $connectivity = $this->installMigrationStatusChecker->assessConnectivity();

        if (! $connectivity['exists']) {
            $databaseIssue = $connectivity['issue'] ?? 'Database does not exist or is not reachable with current .env settings.';
            throw new MissingDatabaseException(
                $databaseIssue.' Create/configure the database before continuing with `php artisan usim:install`.'
            );
        }
    }

    protected function assertDatabaseMigrationReadyForInstall(): void
    {
        $assessment = $this->installMigrationStatusChecker->assess();

        if (! $assessment['database_exists']) {
            $databaseIssue = $assessment['database_issue'] ?? 'Database does not exist or is not reachable with current .env settings.';
            throw new MissingDatabaseException(
                $databaseIssue.' Migration is not completed for this environment. Create/configure the database and run `php artisan migrate` before continuing with `php artisan usim:install`.'
            );
        }

        if ($assessment['is_ready'] === true) {
            return;
        }

        $details = [];

        $missingTables = $assessment['missing_tables'];
        if ($missingTables !== []) {
            $details[] = 'missing tables: '.implode(', ', $missingTables);
        }

        $missingColumns = $assessment['missing_columns'];
        foreach ($missingColumns as $table => $columns) {
            if ($columns === []) {
                continue;
            }

            $details[] = 'missing columns in '.$table.': '.implode(', ', $columns);
        }

        $missingMigrations = $assessment['missing_migrations'];
        if ($missingMigrations !== []) {
            $details[] = 'critical migrations not executed: '.implode(', ', $missingMigrations);
        }

        $notes = $assessment['notes'];
        foreach ($notes as $note) {
            if (trim($note) !== '') {
                $details[] = trim($note);
            }
        }

        if ($details === []) {
            $details[] = 'database schema validation failed';
        }

        throw new \RuntimeException(
            'Database migration is not ready for USIM install ('.implode('; ', $details).'). '.
                'Run `php artisan migrate` before continuing.'
        );
    }

    /**
     * @return array<int, string>
     */
    protected function rollbackTrackedPaths(): array
    {
        return array_merge([
            '.env',
            'config/usim.php',
            'config/permission.php',
            'routes/web.php',
            'composer.json',
            'bootstrap/providers.php',
            'app/UI/Layouts',
            'app/UI/Navigation',
            'app/UI/Screens/Concerns',
            'app/UI/Screens/Home.php',
            'app/UI/Screens/Menu.php',
            'app/UI/Screens/SidebarMenu.php',
            'app/UI/Screens/SidebarSubmenuPanel.php',
            'app/UI/Screens/StatusBar.php',
            'app/UI/Components/Modals',
            'app/UI/Components/DataTable',
            'app/Http/Controllers/Api/AuthController.php',
            'app/Providers/EventServiceProvider.php',
            'resources/views/terms.blade.php',
            'resources/views/landing.blade.php',
            'tests/Pest.php',
            'tests/TestCase.php',
            'tests/Support',
            'tests/Traits',
            'tests/Feature/HomeMenuScreenTest.php',
            'tests/Feature/LoginScreenTest.php',
            'tests/Feature/PasswordRecoveryUiTest.php',
            'tests/Feature/UiAuthEventsContractTest.php',
            'lang/en/landing.php',
            'lang/en/modal/edit_translation_dialog.php',
            'lang/en/screen/permissions.php',
            'lang/es/landing.php',
            'lang/es/modal/edit_translation_dialog.php',
            'database/migrations',
        ], $this->resourceStubRollbackPaths());
    }

    /**
     * @return array<int, string>
     */
    protected function resourceStubRollbackPaths(): array
    {
        $sourceRoot = $this->stubsPath('resources');

        if (! $this->files->isDirectory($sourceRoot)) {
            return [];
        }

        return array_map(
            static fn ($file): string => 'resources/'.$file->getRelativePathname(),
            $this->files->allFiles($sourceRoot)
        );
    }

    // =========================================================================
    // Auth scaffolding
    // =========================================================================

    protected function installAuthScaffolding(): void
    {
        $this->installAppScaffoldingManager->installAuthScaffolding(
            context: $this->buildScaffoldingContext(),
            publishStub: function (string $stubPath, string $targetPath, bool $autoForce, array $replacements, ?callable $postInstallCallback = null): void {
                $this->publishStub($stubPath, $targetPath, $autoForce, $replacements, $postInstallCallback);
            },
            line: function (string $message): void {
                $this->line($message);
            },
            info: function (string $message): void {
                $this->info($message);
            },
            newLine: function (): void {
                $this->newLine();
            },
            installMigrations: function (): void {
                $this->installMigrations();
            },
            installUsersConfigNotice: function (): void {
                $this->installScaffoldingManager->installUsersConfigNotice(
                    line: function (string $message): void {
                        $this->line($message);
                    }
                );
            }
        );
    }

    /**
     * @return array<string, string|bool>
     */
    protected function buildScaffoldingContext(): array
    {
        return $this->installContextResolver->buildScaffoldingContext(
            stubsBasePath: $this->stubsPath(),
            namespaces: [
                'screensNamespace' => $this->screensNamespace,
                'screensPath' => $this->screensPath,
                'componentsNamespace' => $this->componentsNamespace,
                'componentsPath' => $this->componentsPath,
                'layoutsNamespace' => $this->layoutsNamespace,
                'layoutsPath' => $this->layoutsPath,
                'navigationNamespace' => $this->navigationNamespace,
                'navigationPath' => $this->navigationPath,
            ],
            userModelImport: $this->resolveUserModelImport(),
            userModelClass: $this->resolveUserModelClass(),
            force: $this->force
        );
    }
    // =========================================================================
    // Post-Install Instructions
    // =========================================================================

    protected function printPostInstallInstructions(): void
    {
        $this->components->info('Next steps:');

        $steps = [];

        $steps[] = "Run <fg=yellow>php artisan usim:discover</> after creating new screens\n";
        $steps[] = "Run <fg=yellow>./usim.sh [-r|--reset]</> on Linux/macOS/WSL or ".
            "<fg=yellow>.\\usim.ps1 [-Reset]</> on Windows to start the development server.\n".
            '     <fg=gray>Note: -r / --reset / -Reset removes the database and starts fresh.</fg=gray>';
        $steps[] = "Installer state is tracked at <fg=yellow>{$this->installStateManager->getPath()}</>";
        $steps[] = 'Framework docs are available in <fg=yellow>vendor/idei/usim/docs/README.md</> (publish to <fg=yellow>docs/usim/</> with <fg=gray>php artisan vendor:publish --tag=usim-docs --force</fg=gray>)';
        $unitsCount = $this->syncStats['units_total'] ?? 0;
        $unitsCreated = $this->syncStats['units_created'] ?? 0;
        $unitsUpdated = $this->syncStats['units_updated'] ?? 0;
        $unitsSummary = $unitsCount > 0
            ? ", units {$unitsCount} ({$unitsCreated} new / {$unitsUpdated} updated)"
            : '';
        $steps[] = "Upsert summary: permissions {$this->syncStats['permissions_total']} ({$this->syncStats['permissions_created']} new), roles {$this->syncStats['roles_total']} ({$this->syncStats['roles_created']} new), users {$this->syncStats['users_created']} new / {$this->syncStats['users_updated']} updated, languages {$this->syncStats['languages_created']} new / {$this->syncStats['languages_updated']} updated{$unitsSummary}";

        foreach ($steps as $i => $step) {
            $num = $i + 1;
            $this->line("  {$num}. {$step}");
        }

        $this->newLine();
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    protected function installScreen(string $stub, string $fileName, ?string $subDirectory = null): void
    {
        $context = $this->buildScaffoldingContext();
        $screensPath = (string) $context['screensPath'];
        $screensNamespace = (string) $context['screensNamespace'];
        $componentsNamespace = (string) $context['componentsNamespace'];
        $userModelImport = (string) $context['userModelImport'];
        $userModelClass = (string) $context['userModelClass'];

        $targetDir = $subDirectory
            ? $screensPath.'/'.$subDirectory
            : $screensPath;
        $targetFile = $targetDir.'/'.$fileName;

        $namespace = $subDirectory
            ? $screensNamespace.'\\'.str_replace('/', '\\', $subDirectory)
            : $screensNamespace;

        $this->publishStub(
            $this->stubsPath('screens/'.$stub),
            $targetFile,
            false,
            [
                '{{ namespace }}' => $namespace,
                '{{ screensNamespace }}' => $screensNamespace,
                '{{ componentsNamespace }}' => $componentsNamespace,
                '{{ userModel }}' => $userModelImport,
                '{{ userModelClass }}' => $userModelClass,
            ]
        );

        $relativePath = 'app/UI/Screens/'.($subDirectory ? $subDirectory.'/' : '').$fileName;
        $this->line("  <fg=green>✓</> {$relativePath}");
    }

    protected function installComponent(string $stub, string $fileName, ?string $subDirectory = null): void
    {
        $context = $this->buildScaffoldingContext();
        $componentsPath = (string) $context['componentsPath'];
        $componentsNamespace = (string) $context['componentsNamespace'];
        $screensNamespace = (string) $context['screensNamespace'];
        $userModelImport = (string) $context['userModelImport'];
        $userModelClass = (string) $context['userModelClass'];

        $targetDir = $subDirectory
            ? $componentsPath.'/'.$subDirectory
            : $componentsPath;
        $targetFile = $targetDir.'/'.$fileName;

        $namespace = $subDirectory
            ? $componentsNamespace.'\\'.str_replace('/', '\\', $subDirectory)
            : $componentsNamespace;

        $this->publishStub(
            $this->stubsPath('components/'.$stub),
            $targetFile,
            false,
            [
                '{{ namespace }}' => $namespace,
                '{{ componentsNamespace }}' => $namespace,
                '{{ screensNamespace }}' => $screensNamespace,
                '{{ userModel }}' => $userModelImport,
                '{{ userModelClass }}' => $userModelClass,
            ]
        );

        $relativePath = 'app/UI/Components/'.($subDirectory ? $subDirectory.'/' : '').$fileName;
        $this->line("  <fg=green>✓</> {$relativePath}");
    }

    protected function installModel(string $stub, string $fileName, ?string $subDirectory = null): void
    {
        $context = $this->buildScaffoldingContext();
        $userModelImport = (string) $context['userModelImport'];
        $userModelClass = (string) $context['userModelClass'];

        $targetDir = 'app/Models'.($subDirectory ? '/'.$subDirectory : '');
        $targetFile = $targetDir.'/'.$fileName;

        $namespace = 'App\\Models'.($subDirectory ? '\\'.str_replace('/', '\\', $subDirectory) : '');

        $this->publishStub(
            $this->stubsPath('models/'.$stub),
            $targetFile,
            false,
            [
                '{{ namespace }}' => $namespace,
                '{{ userModel }}' => $userModelImport,
                '{{ userModelClass }}' => $userModelClass,
            ]
        );

        $relativePath = 'app/Models/'.($subDirectory ? $subDirectory.'/' : '').$fileName;
        $this->line("  <fg=green>✓</> {$relativePath}");
    }

    protected function stubsPath(string $path = ''): string
    {
        return $this->installContextResolver->stubsPath($path);
    }

    /** @param array<string, string> $replacements */
    protected function publishStub(string $stubPath, string $targetPath, bool $autoForce = false, array $replacements = [], ?callable $postInstallCallback = null): void
    {
        $this->installStubPublisher->publish(
            stubPath: $stubPath,
            targetPath: $targetPath,
            force: $this->force,
            autoForce: $autoForce,
            replacements: $replacements,
            postInstallCallback: $postInstallCallback
        );
    }

    protected function resolveUserModelImport(): string
    {
        // Check if the app has a custom User model location
        $authConfig = \config('auth.providers.users.model', 'App\\Models\\User');

        return \is_string($authConfig) && $authConfig !== ''
            ? $authConfig
            : 'App\\Models\\User';
    }

    protected function resolveUserModelClass(): string
    {
        $fullClass = $this->resolveUserModelImport();

        return \class_basename($fullClass);
    }
}
