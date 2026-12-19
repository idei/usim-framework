<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands;

use Idei\Usim\Console\Commands\Support\BaseScaffoldCommand;
use Idei\Usim\Console\Commands\Support\ScaffoldCommandLineBuilder;
use Idei\Usim\Console\Commands\Support\ScaffoldFileRecorder;
use Idei\Usim\Console\Commands\Support\ScaffoldHelpBuilder;
use Idei\Usim\Console\Commands\Support\ScaffoldUndoRunner;
use Idei\Usim\Console\Commands\Support\Screen\ImperativeScreenPatcher;
use Idei\Usim\Console\Commands\Support\Screen\ScreenHistoryManager;
use Idei\Usim\Console\Commands\Support\Screen\ScreenInteractiveWizard;
use Idei\Usim\Console\Commands\Support\Screen\ScreenLangFileRenderer;
use Idei\Usim\Console\Commands\Support\Screen\ScreenScaffoldOptions;
use Idei\Usim\Console\Commands\Support\Screen\ScreenScaffoldPlanner;
use Idei\Usim\Console\Commands\Support\Screen\ScreenScaffoldSpec;
use Idei\Usim\Console\Commands\Support\Screen\ScreenStubRenderer;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;

/**
 * Scaffolds a layout-driven USIM Screen using vendor-first stubs (`stubs/scaffolding/screen/`).
 *
 * By default, generated Screens use USIM's unified declarative layout system:
 * - Explicit page layout declaration (`$layout = 'default' | 'workbench' | 'main' | null | CustomLayout::class`)
 * - Auto-discovered sibling `<kebab-name>.layout.yaml` with optional Workbench `slots:` projections
 * - Synchronized `i18n: auto` language files (`--i18n`) and sibling Pest feature tests (`--test`)
 * - Safe, repeatable LIFO `--undo` (with `--dry-run`, SHA-256 edit protection, and `--force`)
 *
 * Developers can still opt out with `--imperative` when a PHP-only `startingUI()` Screen is desired.
 */
class UsimScreenScaffoldCommand extends BaseScaffoldCommand
{
    private const STUB_SCREEN_PHP = 'scaffolding/screen/screen.php.stub';

    private const STUB_SCREEN_YAML = 'scaffolding/screen/screen.layout.yaml.stub';

    private const STUB_SCREEN_TEST = 'scaffolding/screen/test.pest.php.stub';

    protected $signature = 'usim:screen
        {name? : The name of the screen to scaffold (e.g. Orders/OrderExplorer)}
        {--type=basic : The template preset to use (basic, workspace, modal, kiosk)}
        {--layout= : Page layout (default, workbench, main, none, or FQCN)}
        {--slots= : Comma-separated Workbench slots to project (top_bar,left_panel,right_panel,bottom_panel,status_bar,status_bar_right,all,none)}
        {--visibility=public : Screen visibility (public, authenticated, guest)}
        {--yaml : Generate a declarative sibling .layout.yaml file (default behavior)}
        {--imperative : Opt out of .layout.yaml and generate an imperative PHP startingUI() screen}
        {--request : Also scaffold a matching UIRequest}
        {--i18n : Generate corresponding language files in lang/ compatible with t() / i18n: auto}
        {--test : Generate a sibling Pest feature test in tests/Feature/}
        {--refresh : Include a Refresh action button, updateUI(), onRefresh(), and syncViewData() scaffold}
        {--poll= : Auto-refresh interval in seconds (adds a declarative refresh Timer in .layout.yaml calling action: refresh; implies --refresh)}
        {--on-focus : Revalidate screen data automatically when the browser tab regains focus (implies --refresh)}
        {--topics= : Comma-separated domain topics to subscribe to for live refresh (implies --refresh)}
        {--jobs : Enable vendor-first inline async job monitoring, email opt-in switch, and live job topic}
        {--package-stubs : Ignore published overrides in stubs/usim/ and use built-in package stubs}
        {--discover : Run php artisan usim:discover immediately after scaffolding}
        {--dry-run : Preview planned files (or undo actions with --undo) without modifying disk}
        {--undo : Undo the last usim:screen generation (supports --dry-run and --force; repeatable LIFO stack)}
        {--show-command : Display the equivalent non-interactive Artisan command when running in interactive mode}
        {--interactive : Launch guided interactive wizard}
        {--force : Overwrite existing files if they exist}';

    /**
     * The console command aliases.
     *
     * @var array<int, string>
     */
    protected $aliases = ['usim:scaf'];

    protected $description = 'Scaffold a new layout-driven USIM screen (sibling .layout.yaml, page layout, Workbench slots, i18n, Pest test, and LIFO --undo).';

    private readonly ScreenScaffoldPlanner $planner;

    private readonly ScreenStubRenderer $stubRenderer;

    private readonly ScreenLangFileRenderer $langRenderer;

    private readonly ScreenInteractiveWizard $wizard;

    private readonly ImperativeScreenPatcher $imperativePatcher;

    private readonly ScreenHistoryManager $history;

    private readonly ScaffoldUndoRunner $undoRunner;

    private readonly ScaffoldCommandLineBuilder $commandLineBuilder;

    public function __construct(
        UsimConfig $config,
        Filesystem $filesystem,
        ?ScreenScaffoldPlanner $planner = null,
        ?ScreenStubRenderer $stubRenderer = null,
        ?ScreenLangFileRenderer $langRenderer = null,
        ?ScreenInteractiveWizard $wizard = null,
        ?ImperativeScreenPatcher $imperativePatcher = null,
        ?ScreenHistoryManager $history = null,
        ?ScaffoldUndoRunner $undoRunner = null,
        ?ScaffoldCommandLineBuilder $commandLineBuilder = null,
    ) {
        parent::__construct($config, $filesystem);
        $this->setHelp(ScaffoldHelpBuilder::forScreen());
        $this->planner = $planner ?? ScreenScaffoldPlanner::withDefaults();
        $this->stubRenderer = $stubRenderer ?? ScreenStubRenderer::withDefaults();
        $this->langRenderer = $langRenderer ?? ScreenLangFileRenderer::withDefaults();
        $this->wizard = $wizard ?? new ScreenInteractiveWizard;
        $this->imperativePatcher = $imperativePatcher ?? new ImperativeScreenPatcher;
        $this->history = $history ?? new ScreenHistoryManager($filesystem);
        $this->undoRunner = $undoRunner ?? new ScaffoldUndoRunner;
        $this->commandLineBuilder = $commandLineBuilder ?? new ScaffoldCommandLineBuilder;
    }

    public function handle(): int
    {
        if ((bool) $this->option('undo')) {
            return $this->undoRunner->execute(
                command: $this,
                history: $this->history,
                commandName: 'usim:screen',
                dryRun: (bool) $this->option('dry-run'),
                force: (bool) $this->option('force'),
            );
        }

        $options = $this->extractOptions();
        $this->usePackageStubsOnly = $options->packageStubs;

        if ($this->shouldPromptInteractively($options)) {
            $options = $this->wizard->prompt($this, $options);
            if ((bool) $this->option('show-command') && $options->name !== '') {
                $this->displayEquivalentCommand($this->commandLineBuilder->forScreen($options));
            }
        }

        if ($options->name === '') {
            $this->error('A screen name is required.');

            return self::FAILURE;
        }

        $spec = $this->buildSpec($options);
        if ($spec === null) {
            return self::FAILURE;
        }

        if ((bool) $this->option('dry-run')) {
            return $this->renderDryRunPlan($spec, $options->name);
        }

        $this->info('Scaffolding a new screen...');
        $recorder = new ScaffoldFileRecorder($this->history, $this->filesystem);

        $generated = $spec->imperative
            ? $this->scaffoldImperative($spec, $recorder)
            : $this->scaffoldDeclarative($spec, $recorder);

        if (! $generated) {
            return self::FAILURE;
        }

        if ($spec->withTest) {
            $this->scaffoldFeatureTest($spec, $recorder);
        }

        $this->line("Route path: {$spec->previewRoutePath()}");
        $this->runPostScaffoldHooks($spec, $options->name, $recorder);
        $recorder->commit($this->historyLabelFor($spec), $spec->runDiscover);

        return self::SUCCESS;
    }

    private function buildSpec(ScreenScaffoldOptions $options): ?ScreenScaffoldSpec
    {
        $target = $this->resolveTarget(
            $options->name,
            $this->config->screensNamespace,
            $this->config->screensPath,
        );
        $langTarget = $this->resolveLangTarget('screens', $options->name);

        try {
            return $this->planner->plan($options, $target, $langTarget);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return null;
        }
    }

    private function extractOptions(): ScreenScaffoldOptions
    {
        return new ScreenScaffoldOptions(
            name: $this->trimmedStringOption($this->argument('name')) ?? '',
            type: $this->trimmedStringOption($this->option('type')) ?? 'basic',
            layoutOption: $this->trimmedStringOption($this->option('layout')),
            slotsOption: $this->trimmedStringOption($this->option('slots')),
            visibility: strtolower($this->trimmedStringOption($this->option('visibility')) ?? 'public'),
            yaml: (bool) $this->option('yaml'),
            imperative: (bool) $this->option('imperative'),
            force: (bool) $this->option('force'),
            i18n: (bool) $this->option('i18n'),
            withRequest: (bool) $this->option('request'),
            withTest: (bool) $this->option('test'),
            runDiscover: (bool) $this->option('discover'),
            packageStubs: (bool) $this->option('package-stubs'),
            refresh: (bool) $this->option('refresh'),
            pollOption: $this->trimmedStringOption($this->option('poll')),
            onFocus: (bool) $this->option('on-focus'),
            topicsOption: $this->trimmedStringOption($this->option('topics')),
            jobs: (bool) $this->option('jobs'),
        );
    }

    private function trimmedStringOption(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function shouldPromptInteractively(ScreenScaffoldOptions $options): bool
    {
        if ((bool) $this->option('no-interaction')) {
            return false;
        }

        return (bool) $this->option('interactive') || $options->name === '';
    }

    private function scaffoldDeclarative(ScreenScaffoldSpec $spec, ScaffoldFileRecorder $recorder): bool
    {
        if (! $this->ensureDeclarativeTargetsWritable($spec)) {
            return false;
        }

        $phpSnapshot = $recorder->snapshot($spec->filePath);
        $yamlSnapshot = $recorder->snapshot($spec->yamlPath);

        $phpGenerated = $this->generateFromScreenStub(
            self::STUB_SCREEN_PHP,
            $spec->filePath,
            $this->stubRenderer->buildScreenPhpReplacements($spec),
        );

        if (! $phpGenerated) {
            return false;
        }
        $recorder->recordWritten('Screen PHP', $spec->filePath, $phpSnapshot);

        $yamlGenerated = $this->generateFromScreenStub(
            self::STUB_SCREEN_YAML,
            $spec->yamlPath,
            $this->stubRenderer->buildLayoutYamlReplacements($spec),
        );

        if (! $yamlGenerated) {
            return false;
        }
        $recorder->recordWritten('Layout YAML', $spec->yamlPath, $yamlSnapshot);

        $this->info("Screen '{$spec->className}' has been scaffolded at '{$spec->filePath}'.");
        $this->info("Layout YAML created: '{$spec->yamlPath}'");

        if ($spec->i18n) {
            $this->writeDeclarativeLangFiles($spec, $recorder);
        }

        return true;
    }

    private function ensureDeclarativeTargetsWritable(ScreenScaffoldSpec $spec): bool
    {
        if ($spec->force) {
            return true;
        }

        foreach ([$spec->filePath, $spec->yamlPath] as $path) {
            if ($this->filesystem->exists($path)) {
                $this->error("File '{$path}' already exists.");

                return false;
            }
        }

        return true;
    }

    private function scaffoldImperative(ScreenScaffoldSpec $spec, ScaffoldFileRecorder $recorder): bool
    {
        $stubRelativePath = $this->resolveImperativeStubPath($spec);
        $replacements = [
            'name' => $spec->className,
            'namespace' => $spec->namespace,
            'langKey' => $spec->langKey,
            'humanName' => $spec->humanName,
        ];

        $phpSnapshot = $recorder->snapshot($spec->filePath);
        $success = $this->generateFromStub($stubRelativePath, $spec->filePath, $replacements, $spec->force);
        if (! $success) {
            return false;
        }

        $patched = $this->imperativePatcher->patch(
            $this->filesystem->get($spec->filePath),
            $spec->visibilityEnum,
            $spec->layout,
        );
        $this->filesystem->put($spec->filePath, $patched);
        $recorder->recordWritten('Screen PHP', $spec->filePath, $phpSnapshot);

        $this->info("Screen '{$spec->className}' has been scaffolded at '{$spec->filePath}'.");

        if ($spec->i18n) {
            $langSnapshots = $recorder->snapshotMany($this->langTargetEntries($spec->relativeLangPath));
            $created = $this->generateLangFiles('screen', $spec->relativeLangPath, $replacements, $spec->force);
            $recorder->recordChangedSnapshots($langSnapshots);
            $this->reportCreatedLangFiles($created, $spec->langKey);
        }

        return true;
    }

    private function resolveImperativeStubPath(ScreenScaffoldSpec $spec): string
    {
        if ($spec->i18n) {
            $i18nStub = "scaffolding/{$spec->type}_i18n.php.stub";
            if ($this->filesystem->exists($this->stubsPath($i18nStub))) {
                return $i18nStub;
            }
        }

        return "scaffolding/{$spec->type}.php.stub";
    }

    private function scaffoldFeatureTest(ScreenScaffoldSpec $spec, ScaffoldFileRecorder $recorder): void
    {
        $testPath = $spec->testFilePath(base_path('tests/Feature'));

        if ($this->filesystem->exists($testPath) && ! $spec->force) {
            $this->warn("Test file '{$testPath}' already exists. Skipped (use --force to overwrite).");

            return;
        }

        $testSnapshot = $recorder->snapshot($testPath);
        $generated = $this->generateFromScreenStub(
            self::STUB_SCREEN_TEST,
            $testPath,
            $this->stubRenderer->buildFeatureTestReplacements($spec),
        );

        if ($generated) {
            $recorder->recordWritten('Pest Feature Test', $testPath, $testSnapshot);
            $this->info("Test created: '{$testPath}'");
        }
    }

    /**
     * @param  array<string, string>  $replacements
     */
    private function generateFromScreenStub(string $stubRelativePath, string $filePath, array $replacements): bool
    {
        if ($this->hasPublishedStubOverride($stubRelativePath)) {
            $this->line('  <fg=cyan>↺</> Using custom stub: '.$this->stubsPath($stubRelativePath));
        }

        return $this->generateFromStub($stubRelativePath, $filePath, $replacements, force: true);
    }

    private function writeDeclarativeLangFiles(ScreenScaffoldSpec $spec, ScaffoldFileRecorder $recorder): void
    {
        $baseLangPath = function_exists('lang_path') ? lang_path() : base_path('lang');
        $created = [];

        foreach ($this->resolveActiveLocales() as $locale) {
            $filePath = rtrim($baseLangPath, '/\\').'/'.$locale.'/'.ltrim($spec->relativeLangPath, '/\\');

            if ($this->filesystem->exists($filePath) && ! $spec->force) {
                $this->warn("Language file '{$filePath}' already exists. Skipped (use --force to overwrite).");

                continue;
            }

            $snapshot = $recorder->snapshot($filePath);
            $content = $this->langRenderer->render($locale, $spec->humanName, $spec->type, $spec->slots, $spec->refresh, $spec->jobs);
            $this->writeTargetFile($filePath, $content);
            $recorder->recordWritten("Translations ({$locale})", $filePath, $snapshot);
            $created[] = $filePath;
        }

        $this->reportCreatedLangFiles($created, $spec->langKey);
    }

    /**
     * @param  list<string>  $createdFiles
     */
    private function reportCreatedLangFiles(array $createdFiles, string $langKey): void
    {
        foreach ($createdFiles as $langFile) {
            $this->info("Translation created: '{$langFile}' (Key: '{$langKey}')");
        }
    }

    private function writeTargetFile(string $filePath, string $content): void
    {
        $directory = dirname($filePath);
        if (! $this->filesystem->isDirectory($directory)) {
            $this->filesystem->makeDirectory($directory, 0755, true);
        }

        $this->filesystem->put($filePath, $content);
    }

    private function runPostScaffoldHooks(ScreenScaffoldSpec $spec, string $rawName, ScaffoldFileRecorder $recorder): void
    {
        if ($spec->runDiscover) {
            $this->call('usim:discover');
        } else {
            $this->info("Don't forget to make php artisan usim:discover to register the new screen.");
        }

        if ($spec->withRequest) {
            $this->scaffoldSiblingRequest($spec, $rawName, $recorder);
        }
    }

    private function scaffoldSiblingRequest(ScreenScaffoldSpec $spec, string $rawName, ScaffoldFileRecorder $recorder): void
    {
        $requestName = $this->resolveSiblingRequestName($rawName);
        $snapshots = $recorder->snapshotMany($this->siblingRequestTargetEntries($rawName, $spec->i18n));

        $this->call('usim:request', [
            'name' => $requestName,
            '--force' => $spec->force,
            '--i18n' => $spec->i18n,
        ]);

        $recorder->recordChangedSnapshots($snapshots);
    }

    /**
     * @return list<array{label: string, path: string}>
     */
    private function langTargetEntries(string $relativeLangPath): array
    {
        $baseLangPath = function_exists('lang_path') ? lang_path() : base_path('lang');
        $entries = [];

        foreach ($this->resolveActiveLocales() as $locale) {
            $entries[] = [
                'label' => "Translations ({$locale})",
                'path' => rtrim($baseLangPath, '/\\').'/'.$locale.'/'.ltrim($relativeLangPath, '/\\'),
            ];
        }

        return $entries;
    }

    private function historyLabelFor(ScreenScaffoldSpec $spec): string
    {
        return $spec->subPath !== '' ? $spec->subPath.'/'.$spec->className : $spec->className;
    }

    private function resolveSiblingRequestName(string $rawName): string
    {
        $normalized = str_replace('\\', '/', trim($rawName));
        $parts = array_values(array_filter(explode('/', $normalized)));
        $rawClass = array_pop($parts) ?? 'Screen';

        return ($parts !== [] ? implode('/', $parts).'/' : '').$rawClass.'Request';
    }

    private function renderDryRunPlan(ScreenScaffoldSpec $spec, string $rawName): int
    {
        $this->info('Dry-run mode enabled. Planned files:');
        foreach ($this->collectPlannedEntries($spec, $rawName) as $entry) {
            $this->line("  • [{$entry['label']}] {$entry['path']}");
        }
        $this->line("Route path: {$spec->previewRoutePath()}");

        return self::SUCCESS;
    }

    /**
     * @return list<array{label: string, path: string}>
     */
    private function collectPlannedEntries(ScreenScaffoldSpec $spec, string $rawName): array
    {
        $entries = [['label' => 'Screen PHP', 'path' => $spec->filePath]];

        if (! $spec->imperative) {
            $entries[] = ['label' => 'Layout YAML', 'path' => $spec->yamlPath];
        }

        if ($spec->i18n) {
            array_push($entries, ...$this->langTargetEntries($spec->relativeLangPath));
        }

        if ($spec->withTest) {
            $entries[] = ['label' => 'Pest Feature Test', 'path' => $spec->testFilePath(base_path('tests/Feature'))];
        }

        if ($spec->withRequest) {
            array_push($entries, ...$this->siblingRequestTargetEntries($rawName, $spec->i18n));
        }

        return $entries;
    }

    /**
     * @return list<array{label: string, path: string}>
     */
    private function siblingRequestTargetEntries(string $rawName, bool $i18n): array
    {
        $requestName = $this->resolveSiblingRequestName($rawName);
        $requestTarget = $this->resolveTarget(
            $requestName,
            $this->config->requestsNamespace,
            $this->config->requestsPath,
            forceSuffix: 'Request',
        );

        $targets = [['label' => 'UIRequest', 'path' => $requestTarget['filePath']]];
        if ($i18n) {
            $reqLangTarget = $this->resolveLangTarget('requests', $requestName, forceSuffix: 'Request');
            array_push($targets, ...$this->langTargetEntries($reqLangTarget['relativePath']));
        }

        return $targets;
    }
}
