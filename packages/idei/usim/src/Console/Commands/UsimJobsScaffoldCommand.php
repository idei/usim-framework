<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands;

use Idei\Usim\Console\Commands\Support\BaseScaffoldCommand;
use Idei\Usim\Console\Commands\Support\Jobs\JobsHistoryManager;
use Idei\Usim\Console\Commands\Support\Jobs\ScreenJobsPatcher;
use Idei\Usim\Console\Commands\Support\ScaffoldCommandLineBuilder;
use Idei\Usim\Console\Commands\Support\ScaffoldFileRecorder;
use Idei\Usim\Console\Commands\Support\ScaffoldHelpBuilder;
use Idei\Usim\Console\Commands\Support\ScaffoldUndoRunner;
use Idei\Usim\Screen;
use Idei\Usim\Services\Jobs\UsimJobTracker;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Yaml\Yaml;
use Throwable;

/**
 * Instruments an existing USIM Screen with vendor-first async job monitoring (`InteractsWithTrackedJobs`,
 * inline status badge, opt-in email switch, `job_subject` on collections, and live `jobs.<subject>` topic)
 * and/or scaffolds a tracked `ShouldQueue` Job class (standard or Laravel 13 AI-ready `--ai`).
 */
class UsimJobsScaffoldCommand extends BaseScaffoldCommand
{
    private const STUB_JOB = 'scaffolding/jobs/job.php.stub';

    private const STUB_JOB_AI = 'scaffolding/jobs/job_ai.php.stub';

    private const STUB_TEST = 'scaffolding/jobs/test.pest.php.stub';

    protected $signature = 'usim:jobs
        {screen? : Target Screen to instrument (e.g. Editorial/BlogManager or Support/AiChat)}
        {--job= : Tracked Job class to scaffold in app/Jobs/ (e.g. GenerateBlogCoverJob)}
        {--subject= : Custom tracked job subject slug (defaults to screen/CRUD topic)}
        {--ai : Use Laravel 13 AI tracked Job template when --job is set}
        {--poll= : Polling interval in seconds (omit for adaptive event-driven polling)}
        {--test : Generate a sibling Pest feature test}
        {--package-stubs : Ignore published overrides in stubs/usim/ and use built-in package stubs}
        {--discover : Run php artisan usim:discover immediately after scaffolding}
        {--dry-run : Preview planned changes (or undo actions with --undo) without modifying disk}
        {--undo : Undo the last usim:jobs execution (supports --dry-run and --force; repeatable LIFO stack)}
        {--show-command : Display the equivalent non-interactive Artisan command when running in interactive mode}
        {--interactive : Launch guided interactive wizard}
        {--force : Overwrite existing generated files if they exist}';

    protected $description = 'Grant inline async job monitoring to a USIM Screen and/or scaffold a tracked Job (supports --ai, --dry-run, and LIFO --undo).';

    private readonly ScreenJobsPatcher $patcher;

    private readonly JobsHistoryManager $history;

    private readonly ScaffoldUndoRunner $undoRunner;

    private readonly ScaffoldCommandLineBuilder $commandLineBuilder;

    public function __construct(
        UsimConfig $config,
        Filesystem $filesystem,
        ?ScreenJobsPatcher $patcher = null,
        ?JobsHistoryManager $history = null,
        ?ScaffoldUndoRunner $undoRunner = null,
        ?ScaffoldCommandLineBuilder $commandLineBuilder = null,
    ) {
        parent::__construct($config, $filesystem);
        $this->setHelp(ScaffoldHelpBuilder::forJobs());
        $this->patcher = $patcher ?? new ScreenJobsPatcher;
        $this->history = $history ?? new JobsHistoryManager($filesystem);
        $this->undoRunner = $undoRunner ?? new ScaffoldUndoRunner;
        $this->commandLineBuilder = $commandLineBuilder ?? new ScaffoldCommandLineBuilder;
    }

    public function handle(): int
    {
        if ((bool) $this->option('undo')) {
            return $this->undoRunner->execute(
                command: $this,
                history: $this->history,
                commandName: 'usim:jobs',
                dryRun: (bool) $this->option('dry-run'),
                force: (bool) $this->option('force'),
            );
        }

        $this->usePackageStubsOnly = (bool) $this->option('package-stubs');

        $rawScreen = $this->argument('screen');
        $screenName = is_string($rawScreen) ? trim($rawScreen) : '';
        $rawJob = $this->option('job');
        $jobName = is_string($rawJob) ? trim($rawJob) : '';
        $rawSubject = $this->option('subject');
        $subjectOption = is_string($rawSubject) && trim($rawSubject) !== '' ? trim($rawSubject) : null;
        $isAi = (bool) $this->option('ai');
        $rawPoll = $this->option('poll');
        $pollOption = is_string($rawPoll) && trim($rawPoll) !== '' ? trim($rawPoll) : null;
        $withTest = (bool) $this->option('test');
        $runDiscover = (bool) $this->option('discover');
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        $interactive = ((bool) $this->option('interactive') || ($screenName === '' && $jobName === ''))
            && ! (bool) $this->option('no-interaction')
            && $this->input->isInteractive();

        if ($interactive) {
            $screenPrompt = $this->ask('Target Screen to instrument (optional, e.g. Editorial/BlogManager)', $screenName);
            $screenName = is_string($screenPrompt) ? trim($screenPrompt) : '';

            $jobPrompt = $this->ask('Tracked Job class to generate in app/Jobs/ (optional, e.g. GenerateBlogCoverJob)', $jobName);
            $jobName = is_string($jobPrompt) ? trim($jobPrompt) : '';

            if ($jobName !== '' && ! $isAi) {
                $isAi = $this->confirm('Use Laravel 13 AI tracked Job template?', false);
            }

            if ((bool) $this->option('show-command')) {
                $cmd = $this->commandLineBuilder->forJobs(
                    screen: $screenName !== '' ? $screenName : null,
                    job: $jobName !== '' ? $jobName : null,
                    subject: $subjectOption,
                    ai: $isAi,
                    poll: $pollOption,
                    withTest: $withTest,
                    packageStubs: $this->usePackageStubsOnly,
                    runDiscover: $runDiscover,
                    force: $force,
                );
                $this->displayEquivalentCommand($cmd);
            }
        }

        if ($screenName === '' && $jobName === '') {
            $this->error('Provide a target screen name and/or --job=<JobClass>.');

            return self::FAILURE;
        }

        try {
            $pollSeconds = $this->parsePollSeconds($pollOption);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $recorder = new ScaffoldFileRecorder($this->history, $this->filesystem);
        $plannedLines = [];

        $jobFqcn = null;
        $jobTarget = null;
        if ($jobName !== '') {
            $jobTarget = $this->resolveTarget($jobName, 'App\\Jobs', app_path('Jobs'));
            $jobFqcn = $jobTarget['fullNamespace'].'\\'.$jobTarget['className'];
            $jobStub = $isAi ? self::STUB_JOB_AI : self::STUB_JOB;
            $plannedLines[] = [
                'label' => 'Job',
                'path' => $jobTarget['filePath'],
                'stub' => $jobStub,
                'action' => $this->filesystem->exists($jobTarget['filePath']) ? 'overwrite' : 'create',
            ];
        }

        $screenTarget = null;
        $yamlPath = null;
        $screenExists = false;
        $resolvedSubject = null;
        $resolvedTopic = null;

        if ($screenName !== '') {
            $screenTarget = $this->resolveTarget($screenName, $this->config->screensNamespace, $this->config->screensPath);
            if (! $this->filesystem->exists($screenTarget['filePath'])) {
                $this->error("Screen file not found: {$screenTarget['filePath']}");

                return self::FAILURE;
            }
            $screenExists = true;
            $yamlPath = dirname($screenTarget['filePath']).'/'.Str::kebab($screenTarget['className']).'.layout.yaml';
            $resolvedSubject = $subjectOption ?? $this->resolveSubjectFromLayoutOrScreen($yamlPath, $screenTarget['subPath'], $screenTarget['className']);
            $resolvedTopic = UsimJobTracker::topicForSubject($resolvedSubject);

            $plannedLines[] = [
                'label' => 'Screen (patch)',
                'path' => $screenTarget['filePath'],
                'stub' => 'AST+line patch',
                'action' => 'patch',
            ];

            if ($this->filesystem->exists($yamlPath)) {
                $plannedLines[] = [
                    'label' => 'Layout YAML (patch)',
                    'path' => $yamlPath,
                    'stub' => 'YAML patch',
                    'action' => 'patch',
                ];
            }
        }

        $testPath = null;
        if ($withTest && $screenTarget !== null) {
            $testSubPath = $screenTarget['subPath'] !== '' ? $screenTarget['subPath'].'/' : '';
            $testPath = base_path('tests/Feature/'.$testSubPath.$screenTarget['className'].'JobsTest.php');
            $plannedLines[] = [
                'label' => 'Pest test',
                'path' => $testPath,
                'stub' => self::STUB_TEST,
                'action' => $this->filesystem->exists($testPath) ? 'overwrite' : 'create',
            ];
        }

        if ($dryRun) {
            $this->info('Dry run — no files were modified.');
            foreach ($plannedLines as $item) {
                $this->line(sprintf('  [%s] %s: %s', $item['action'], $item['label'], $item['path']));
            }
            if ($resolvedTopic !== null) {
                $this->line("  [topic] {$resolvedTopic} (subject: {$resolvedSubject})");
            }

            return self::SUCCESS;
        }

        // 1. Write tracked Job file if requested
        if ($jobTarget !== null && $jobFqcn !== null) {
            if ($this->filesystem->exists($jobTarget['filePath']) && ! $force) {
                $this->error("Job already exists at {$jobTarget['filePath']}. Use --force to overwrite.");

                return self::FAILURE;
            }

            $stubPath = $this->stubsPath($isAi ? self::STUB_JOB_AI : self::STUB_JOB);
            $template = $this->filesystem->get($stubPath);
            $content = $this->renderStubContent($template, [
                'namespace' => $jobTarget['fullNamespace'],
                'class' => $jobTarget['className'],
            ]);

            $this->writeAndRecordFile($recorder, $jobTarget['filePath'], $content, 'Job');
            $this->info("Tracked Job created: {$jobTarget['filePath']}");
        }

        // 2. Patch existing Screen PHP and sibling .layout.yaml
        if ($screenExists && $screenTarget !== null && $resolvedSubject !== null && $resolvedTopic !== null) {
            $originalPhp = $this->filesystem->get($screenTarget['filePath']);
            $patchedPhp = $this->patcher->patchPhpScreen(
                source: $originalPhp,
                className: $screenTarget['className'],
                jobFqcn: $jobFqcn,
                subjectOverride: $subjectOption,
            );

            if ($patchedPhp !== $originalPhp) {
                $this->writeAndRecordFile($recorder, $screenTarget['filePath'], $patchedPhp, 'Screen');
                $this->info("Screen instrumented: {$screenTarget['filePath']}");
            } else {
                $this->line("Screen already instrumented: {$screenTarget['filePath']}");
            }

            if ($yamlPath !== null && $this->filesystem->exists($yamlPath)) {
                $originalYaml = $this->filesystem->get($yamlPath);
                $patchedYaml = $this->patcher->patchLayoutYaml(
                    yaml: $originalYaml,
                    subjectType: $resolvedSubject,
                    topic: $resolvedTopic,
                    pollSeconds: $pollSeconds,
                );

                if ($patchedYaml !== $originalYaml) {
                    $this->writeAndRecordFile($recorder, $yamlPath, $patchedYaml, 'Layout YAML');
                    $this->info("Layout YAML patched: {$yamlPath}");
                } else {
                    $this->line("Layout YAML already configured: {$yamlPath}");
                }
            }
        }

        // 3. Generate optional Pest feature test
        if ($testPath !== null && $screenTarget !== null) {
            if ($this->filesystem->exists($testPath) && ! $force) {
                $this->warn("Test already exists at {$testPath}; skipping (pass --force to overwrite).");
            } else {
                $screenFqcn = $screenTarget['fullNamespace'].'\\'.$screenTarget['className'];
                $isAuthenticated = $this->screenUsesAuthenticatedVisibility($screenTarget['filePath']);
                $imports = ["use {$screenFqcn};"];
                $authSetup = '';
                if ($isAuthenticated) {
                    $imports[] = 'use Idei\\Usim\\Support\\RoleAndPermissionSyncService;';
                    $authSetup = "app(RoleAndPermissionSyncService::class)->sync();\n    \$this->loginAs('root');";
                }
                sort($imports);

                $template = $this->filesystem->get($this->stubsPath(self::STUB_TEST));
                $content = $this->renderStubContent($template, [
                    'imports' => implode("\n", $imports),
                    'human_name' => Str::headline($screenTarget['className']),
                    'class' => $screenTarget['className'],
                    'auth_setup' => $authSetup,
                ]);

                $this->writeAndRecordFile($recorder, $testPath, $content, 'Pest test');
                $this->info("Pest test created: {$testPath}");
            }
        }

        $discovered = false;
        if ($runDiscover) {
            $discovered = $this->call('usim:discover') === self::SUCCESS;
        }

        $historyLabel = $screenName !== '' ? $screenName : ($jobTarget['className'] ?? 'jobs');
        $recorder->commit($historyLabel, $discovered);

        if (! $runDiscover && $screenExists) {
            $this->line("Don't forget to make php artisan usim:discover if new screens were added.");
        }

        return self::SUCCESS;
    }

    private function parsePollSeconds(?string $rawPoll): ?int
    {
        if ($rawPoll === null || $rawPoll === '') {
            return null;
        }

        if (! ctype_digit($rawPoll) || (int) $rawPoll < 1) {
            throw new InvalidArgumentException(
                "Invalid --poll interval '{$rawPoll}'. Must be a positive integer (seconds)."
            );
        }

        return (int) $rawPoll;
    }

    private function writeAndRecordFile(
        ScaffoldFileRecorder $recorder,
        string $path,
        string $content,
        string $label,
    ): void {
        $snapshot = $recorder->snapshot($path);
        $directory = dirname($path);
        if (! $this->filesystem->isDirectory($directory)) {
            $this->filesystem->makeDirectory($directory, 0755, true);
        }
        $this->filesystem->put($path, $content);
        $recorder->recordWritten($label, $path, $snapshot);
    }

    private function resolveSubjectFromLayoutOrScreen(string $yamlPath, string $subPath, string $className): string
    {
        if ($this->filesystem->exists($yamlPath)) {
            try {
                $parsed = Yaml::parseFile($yamlPath);
                if (is_array($parsed)) {
                    $serviceFqcn = $this->findMasterCollectionService($parsed);
                    if ($serviceFqcn !== null) {
                        return Screen::resolveServiceTopic($serviceFqcn);
                    }
                }
            } catch (Throwable) {
                // Fall through to screen-derived slug if YAML cannot be parsed.
            }
        }

        return $this->deriveSubjectSlug($subPath, $className);
    }

    /**
     * @param  array<mixed>  $node
     */
    private function findMasterCollectionService(array $node): ?string
    {
        foreach ($node as $key => $value) {
            if (is_string($key) && in_array($key, ['tbl_items', 'grd_items', 'lst_items'], true) && is_array($value)) {
                $service = $value['service'] ?? null;
                if (is_string($service) && trim($service) !== '') {
                    return ltrim(trim($service), '\\');
                }
            }

            if (is_array($value)) {
                $found = $this->findMasterCollectionService($value);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    private function deriveSubjectSlug(string $subPath, string $className): string
    {
        $segments = array_values(array_filter(explode('/', $subPath)));
        $segments[] = $className;

        return implode('.', array_map(static fn (string $seg): string => Str::snake($seg), $segments));
    }

    private function screenUsesAuthenticatedVisibility(string $filePath): bool
    {
        if (! $this->filesystem->exists($filePath)) {
            return false;
        }

        return str_contains($this->filesystem->get($filePath), 'Visibility::AUTHENTICATED');
    }
}
