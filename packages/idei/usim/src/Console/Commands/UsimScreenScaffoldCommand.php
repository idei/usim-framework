<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands;

use Idei\Usim\Console\Commands\Support\BaseScaffoldCommand;
use Idei\Usim\Console\Commands\Support\Screen\ImperativeScreenPatcher;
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
        {--package-stubs : Ignore published overrides in stubs/usim/ and use built-in package stubs}
        {--discover : Run php artisan usim:discover immediately after scaffolding}
        {--interactive : Launch guided interactive wizard}
        {--force : Overwrite existing files if they exist}';

    /**
     * The console command aliases.
     *
     * @var array<int, string>
     */
    protected $aliases = ['usim:scaf'];

    protected $description = 'Scaffold a new layout-driven USIM screen (sibling .layout.yaml, page layout, Workbench slots, i18n, and Pest test).';

    private readonly ScreenScaffoldPlanner $planner;

    private readonly ScreenStubRenderer $stubRenderer;

    private readonly ScreenLangFileRenderer $langRenderer;

    private readonly ScreenInteractiveWizard $wizard;

    private readonly ImperativeScreenPatcher $imperativePatcher;

    public function __construct(
        UsimConfig $config,
        Filesystem $filesystem,
        ?ScreenScaffoldPlanner $planner = null,
        ?ScreenStubRenderer $stubRenderer = null,
        ?ScreenLangFileRenderer $langRenderer = null,
        ?ScreenInteractiveWizard $wizard = null,
        ?ImperativeScreenPatcher $imperativePatcher = null,
    ) {
        parent::__construct($config, $filesystem);
        $this->planner = $planner ?? ScreenScaffoldPlanner::withDefaults();
        $this->stubRenderer = $stubRenderer ?? ScreenStubRenderer::withDefaults();
        $this->langRenderer = $langRenderer ?? ScreenLangFileRenderer::withDefaults();
        $this->wizard = $wizard ?? new ScreenInteractiveWizard;
        $this->imperativePatcher = $imperativePatcher ?? new ImperativeScreenPatcher;
    }

    public function handle(): int
    {
        $options = $this->extractOptions();
        $this->usePackageStubsOnly = $options->packageStubs;

        if ($this->shouldPromptInteractively($options)) {
            $options = $this->wizard->prompt($this, $options);
        }

        if ($options->name === '') {
            $this->error('A screen name is required.');

            return self::FAILURE;
        }

        $target = $this->resolveTarget(
            $options->name,
            $this->config->screensNamespace,
            $this->config->screensPath,
        );
        $langTarget = $this->resolveLangTarget('screens', $options->name);

        try {
            $spec = $this->planner->plan($options, $target, $langTarget);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Scaffolding a new screen...');

        $generated = $spec->imperative
            ? $this->scaffoldImperative($spec)
            : $this->scaffoldDeclarative($spec);

        if (! $generated) {
            return self::FAILURE;
        }

        if ($spec->withTest) {
            $this->scaffoldFeatureTest($spec);
        }

        $this->line("Route path: {$spec->previewRoutePath()}");
        $this->runPostScaffoldHooks($spec, $options->name);

        return self::SUCCESS;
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

    private function scaffoldDeclarative(ScreenScaffoldSpec $spec): bool
    {
        if (! $this->ensureDeclarativeTargetsWritable($spec)) {
            return false;
        }

        $phpGenerated = $this->generateFromScreenStub(
            self::STUB_SCREEN_PHP,
            $spec->filePath,
            $this->stubRenderer->buildScreenPhpReplacements($spec),
        );

        if (! $phpGenerated) {
            return false;
        }

        $yamlGenerated = $this->generateFromScreenStub(
            self::STUB_SCREEN_YAML,
            $spec->yamlPath,
            $this->stubRenderer->buildLayoutYamlReplacements($spec),
        );

        if (! $yamlGenerated) {
            return false;
        }

        $this->info("Screen '{$spec->className}' has been scaffolded at '{$spec->filePath}'.");
        $this->info("Layout YAML created: '{$spec->yamlPath}'");

        if ($spec->i18n) {
            $this->writeDeclarativeLangFiles($spec);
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

    private function scaffoldImperative(ScreenScaffoldSpec $spec): bool
    {
        $stubRelativePath = $this->resolveImperativeStubPath($spec);
        $replacements = [
            'name' => $spec->className,
            'namespace' => $spec->namespace,
            'langKey' => $spec->langKey,
            'humanName' => $spec->humanName,
        ];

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

        $this->info("Screen '{$spec->className}' has been scaffolded at '{$spec->filePath}'.");

        if ($spec->i18n) {
            $created = $this->generateLangFiles('screen', $spec->relativeLangPath, $replacements, $spec->force);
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

    private function scaffoldFeatureTest(ScreenScaffoldSpec $spec): void
    {
        $testPath = $spec->testFilePath(base_path('tests/Feature'));

        if ($this->filesystem->exists($testPath) && ! $spec->force) {
            $this->warn("Test file '{$testPath}' already exists. Skipped (use --force to overwrite).");

            return;
        }

        $generated = $this->generateFromScreenStub(
            self::STUB_SCREEN_TEST,
            $testPath,
            $this->stubRenderer->buildFeatureTestReplacements($spec),
        );

        if ($generated) {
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

    private function writeDeclarativeLangFiles(ScreenScaffoldSpec $spec): void
    {
        $baseLangPath = function_exists('lang_path') ? lang_path() : base_path('lang');
        $created = [];

        foreach ($this->resolveActiveLocales() as $locale) {
            $filePath = rtrim($baseLangPath, '/\\').'/'.$locale.'/'.ltrim($spec->relativeLangPath, '/\\');

            if ($this->filesystem->exists($filePath) && ! $spec->force) {
                $this->warn("Language file '{$filePath}' already exists. Skipped (use --force to overwrite).");

                continue;
            }

            $content = $this->langRenderer->render($locale, $spec->humanName, $spec->type, $spec->slots);
            $this->writeTargetFile($filePath, $content);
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

    private function runPostScaffoldHooks(ScreenScaffoldSpec $spec, string $rawName): void
    {
        if ($spec->runDiscover) {
            $this->call('usim:discover');
        } else {
            $this->info("Don't forget to make php artisan usim:discover to register the new screen.");
        }

        if ($spec->withRequest) {
            $this->call('usim:request', [
                'name' => $this->resolveSiblingRequestName($rawName),
                '--force' => $spec->force,
                '--i18n' => $spec->i18n,
            ]);
        }
    }

    private function resolveSiblingRequestName(string $rawName): string
    {
        $normalized = str_replace('\\', '/', trim($rawName));
        $parts = array_values(array_filter(explode('/', $normalized)));
        $rawClass = array_pop($parts) ?? 'Screen';

        return ($parts !== [] ? implode('/', $parts).'/' : '').$rawClass.'Request';
    }
}
