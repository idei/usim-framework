<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands;

use Idei\Usim\Console\Commands\Support\BaseScaffoldCommand;
use Idei\Usim\Console\Commands\Support\Crud\FieldSpecificationParser;
use Idei\Usim\Console\Commands\Support\Extend\ExtendHistoryManager;
use Idei\Usim\Console\Commands\Support\Extend\UserExtendGenerator;
use Idei\Usim\Console\Commands\Support\ScaffoldFileRecorder;
use Idei\Usim\Console\Commands\Support\ScaffoldHelpBuilder;
use Idei\Usim\Console\Commands\Support\ScaffoldUndoRunner;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;

/**
 * Generates clean 1:1 domain extensions for core USIM framework entities (starting with `user`),
 * keeping `users` lean and decoupling personal/business metadata into `user_profiles` + self-service UI.
 */
class UsimExtendScaffoldCommand extends BaseScaffoldCommand
{
    private const DEFAULT_USER_FIELDS = 'document_number:string?,birth_date:date?,phone:tel?';

    /**
     * Returns structured descriptors for supported `usim:extend` targets.
     * Additional future/on-demand targets may be registered under `config('usim.extend.targets')`.
     *
     * @return list<array{
     *     id: string,
     *     label: string,
     *     description: string,
     *     default_fields: string,
     *     supports_admin_crud: bool,
     *     supports_onboarding: bool,
     *     available: bool
     * }>
     */
    public static function supportedTargets(): array
    {
        $targets = [
            'user' => [
                'id' => 'user',
                'label' => 'User Profile (1:1)',
                'description' => 'Decoupled user_profiles table, model, DTO, repo, service & Account/PersonalData screen.',
                'default_fields' => self::DEFAULT_USER_FIELDS,
                'supports_admin_crud' => true,
                'supports_onboarding' => true,
                'available' => true,
            ],
        ];

        $configured = function_exists('config') ? config('usim.extend.targets', []) : [];
        if (is_array($configured)) {
            foreach ($configured as $key => $entry) {
                $id = is_string($key) && trim($key) !== ''
                    ? strtolower(trim($key))
                    : (is_array($entry) && is_string($entry['id'] ?? null) ? strtolower(trim($entry['id'])) : '');
                if ($id === '' || ! is_array($entry)) {
                    continue;
                }
                $targets[$id] = [
                    'id' => $id,
                    'label' => is_string($entry['label'] ?? null) && trim($entry['label']) !== ''
                        ? trim($entry['label'])
                        : ucfirst($id),
                    'description' => is_string($entry['description'] ?? null) ? trim($entry['description']) : '',
                    'default_fields' => is_string($entry['default_fields'] ?? null) ? trim($entry['default_fields']) : '',
                    'supports_admin_crud' => (bool) ($entry['supports_admin_crud'] ?? false),
                    'supports_onboarding' => (bool) ($entry['supports_onboarding'] ?? false),
                    'available' => (bool) ($entry['available'] ?? true),
                ];
            }
        }

        return array_values($targets);
    }

    protected $signature = 'usim:extend
        {target? : Framework entity to extend (supported: user)}
        {--fields= : Comma-separated field spec (e.g. "document_number:string,birth_date:date?,phone:tel?")}
        {--admin-crud : Also scaffold Admin/UserProfilesManager via usim:crud}
        {--onboarding : Generate UserProfileOnboardingGuard helper for mandatory post-registration completion}
        {--no-i18n : Skip generating EN/ES screen translation dictionaries}
        {--test : Generate a Pest feature test for Account/PersonalData}
        {--dry-run : Preview generated files without writing to disk}
        {--undo : Revert the most recent usim:extend invocation (LIFO)}
        {--force : Force undo even when generated/patched files were edited afterwards}
        {--discover : Run php artisan usim:discover after generating files}';

    protected $description = 'Extend core USIM entities (e.g. user -> 1:1 UserProfile) with migration, model, DTO, service, self-service Screen & i18n';

    public function __construct(
        UsimConfig $config,
        Filesystem $filesystem,
        private readonly FieldSpecificationParser $parser,
        private readonly ExtendHistoryManager $history,
        private readonly ScaffoldUndoRunner $undoRunner,
    ) {
        parent::__construct($config, $filesystem);

        $this->setHelp(ScaffoldHelpBuilder::forExtend());
    }

    public function handle(): int
    {
        if ((bool) $this->option('undo')) {
            return $this->undoRunner->execute(
                command: $this,
                history: $this->history,
                commandName: 'usim:extend',
                dryRun: (bool) $this->option('dry-run'),
                force: (bool) $this->option('force'),
            );
        }

        $rawTarget = $this->argument('target');
        $target = is_string($rawTarget) ? strtolower(trim($rawTarget)) : '';
        if ($target !== 'user') {
            $this->error('Unsupported or missing target. Currently supported: user (e.g. `php artisan usim:extend user --fields="..."`).');

            return self::FAILURE;
        }

        $rawFields = $this->option('fields');
        $fieldsSpec = is_string($rawFields) && trim($rawFields) !== '' ? $rawFields : self::DEFAULT_USER_FIELDS;

        try {
            $fields = $this->parser->parse($fieldsSpec, defaultWhenNull: self::DEFAULT_USER_FIELDS);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $generator = new UserExtendGenerator($this->filesystem, $this->parser->registry(), $this->config);
        $outcomes = $generator->plan(
            fields: $fields,
            locales: $this->resolveActiveLocales(),
            includeI18n: ! (bool) $this->option('no-i18n'),
            includeOnboarding: (bool) $this->option('onboarding'),
            includeTest: (bool) $this->option('test'),
        );

        $dryRun = (bool) $this->option('dry-run');
        $recorder = new ScaffoldFileRecorder($this->history, $this->filesystem);
        $writes = 0;

        foreach ($outcomes as $outcome) {
            $prefix = match ($outcome->status) {
                'patched' => $dryRun ? '[DRY-RUN PATCH]' : '[PATCHED]',
                'created' => $dryRun ? '[DRY-RUN CREATE]' : '[CREATED]',
                default => '[SKIPPED]',
            };
            $this->line("  {$prefix} {$outcome->label}: {$outcome->summary} ({$outcome->path})");

            if (! $dryRun && $outcome->hasWrite() && $outcome->newContent !== null) {
                $snapshot = $recorder->snapshot($outcome->path);
                $this->filesystem->ensureDirectoryExists(dirname($outcome->path));
                $this->filesystem->put($outcome->path, $outcome->newContent);
                $recorder->recordWritten($outcome->label, $outcome->path, $snapshot);
                $writes++;
            }
        }

        if ($dryRun) {
            if ((bool) $this->option('admin-crud')) {
                $this->line('  [DRY-RUN DELEGATE] Would run: php artisan usim:crud Admin/UserProfilesManager --model=UserProfile --no-interaction');
            }
            $this->info('Dry-run complete. Zero files were modified.');

            return self::SUCCESS;
        }

        if ((bool) $this->option('admin-crud')) {
            $this->call('usim:crud', [
                'name' => 'Admin/UserProfilesManager',
                '--model' => 'UserProfile',
                '--no-interaction' => true,
            ]);
        }

        $discovered = false;
        if ((bool) $this->option('discover') && $writes > 0) {
            $this->call('usim:discover');
            $discovered = true;
        }

        if ($writes > 0) {
            $recorder->commit('extend:user', $discovered);
            $this->info("User extension scaffolded ({$writes} file(s) written). Run `php artisan migrate` and later evolve fields with `php artisan usim:field add Account/PersonalData ...`.");
        }

        return self::SUCCESS;
    }
}
