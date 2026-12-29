<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands;

use Idei\Usim\Console\Commands\Support\BaseScaffoldCommand;
use Idei\Usim\Console\Commands\Support\Crud\FieldSpecificationParser;
use Idei\Usim\Console\Commands\Support\Extend\ExtendHistoryManager;
use Idei\Usim\Console\Commands\Support\Extend\UserExtendGenerator;
use Idei\Usim\Console\Commands\Support\Extend\UserProfileSurfacePatcher;
use Idei\Usim\Console\Commands\Support\Extend\VendorScreenExtendGenerator;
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
     *     supports_fields: bool,
     *     supports_admin_crud: bool,
     *     supports_onboarding: bool,
     *     supports_service: bool,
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
                'supports_fields' => true,
                'supports_admin_crud' => true,
                'supports_onboarding' => true,
                'supports_service' => false,
                'available' => true,
            ],
            'auth' => [
                'id' => 'auth',
                'label' => 'Auth Bundle (All)',
                'description' => 'Extend all vendor-first Auth screens, layouts, and UIRequests into app/.',
                'default_fields' => '',
                'supports_fields' => false,
                'supports_admin_crud' => false,
                'supports_onboarding' => false,
                'supports_service' => true,
                'available' => true,
            ],
        ];

        foreach (array_merge(VendorScreenExtendGenerator::AUTH_TARGETS, VendorScreenExtendGenerator::ADMIN_TARGETS) as $id => $meta) {
            $targets[$id] = [
                'id' => $id,
                'label' => $meta['label'],
                'description' => $meta['description'],
                'default_fields' => '',
                'supports_fields' => false,
                'supports_admin_crud' => false,
                'supports_onboarding' => false,
                'supports_service' => isset($meta['service']),
                'available' => true,
            ];
        }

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
                    'supports_fields' => (bool) ($entry['supports_fields'] ?? true),
                    'supports_admin_crud' => (bool) ($entry['supports_admin_crud'] ?? false),
                    'supports_onboarding' => (bool) ($entry['supports_onboarding'] ?? false),
                    'supports_service' => (bool) ($entry['supports_service'] ?? false),
                    'available' => (bool) ($entry['available'] ?? true),
                ];
            }
        }

        return array_values($targets);
    }

    protected $signature = 'usim:extend
        {target? : Framework entity or vendor screen to extend (user, auth, auth:*, admin:users-manager, screen:<RelativePath>)}
        {--fields= : Comma-separated field spec (used for user target; supports string(13):unique, :index)}
        {--on-register= : Comma-separated profile fields to wire into Auth/Register (used with user target)}
        {--in-users-manager= : Comma-separated profile fields (e.g. "cuil:readonly") to expose & search in Admin/UsersManager (used with user target)}
        {--profile-fields= : Comma-separated profile fields to wire into auth:register or admin:users-manager}
        {--with-request : Generate UpdatePersonalDataRequest for Account/PersonalData (used with user target)}
        {--admin-crud : Also scaffold Admin/UserProfilesManager via usim:crud}
        {--onboarding : Generate UserProfileOnboardingGuard helper for mandatory post-registration completion}
        {--with-service : Also generate an app Service subclass when extending vendor Auth screens}
        {--no-i18n : Skip generating EN/ES screen translation dictionaries}
        {--test : Generate Pest feature test(s) for Account/PersonalData and/or Auth/Register}
        {--dry-run : Preview generated files without writing to disk}
        {--undo : Revert the most recent usim:extend invocation (LIFO)}
        {--force : Force overwrite on extend, or force undo when files were edited afterwards}
        {--discover : Run php artisan usim:discover after generating files}';

    protected $description = 'Extend core USIM entities (user -> UserProfile) or vendor-first screens (auth, auth:*, screen:*) via inheritance';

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
        $target = is_string($rawTarget) ? trim($rawTarget) : '';
        $lowerTarget = strtolower($target);

        if ($lowerTarget !== 'user' && ! VendorScreenExtendGenerator::supportsTarget($target)) {
            $this->error('Unsupported or missing target. Supported: user, auth, auth:login, auth:register, auth:profile, auth:forgot-password, auth:reset-password, auth:change-email, auth:change-password, auth:legal-terms, auth:registered, auth:personal-devices, admin:users-manager, screen:<RelativePath>.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $includeI18n = ! (bool) $this->option('no-i18n');
        $includeTest = (bool) $this->option('test');
        $locales = $this->resolveActiveLocales();
        $surfacePatcher = new UserProfileSurfacePatcher($this->filesystem, $this->parser, $this->config);

        if ($lowerTarget !== 'user') {
            $vendorGenerator = new VendorScreenExtendGenerator($this->filesystem, $this->config);
            try {
                $outcomes = $vendorGenerator->plan(
                    target: $target,
                    withService: (bool) $this->option('with-service'),
                    force: $force,
                );

                $rawProfileFields = $this->option('profile-fields');
                $profileFieldsSpec = is_string($rawProfileFields) ? trim($rawProfileFields) : '';

                if ($lowerTarget === 'auth:register' || strcasecmp($lowerTarget, 'screen:auth/register') === 0) {
                    $resolvedEntries = $profileFieldsSpec !== ''
                        ? $surfacePatcher->resolveProfileFieldDescriptors($profileFieldsSpec)
                        : [];
                    $resolvedFields = array_map(
                        static fn (array $e) => $e['field'],
                        $resolvedEntries,
                    );
                    $outcomes = $surfacePatcher->patchRegisterOutcomes(
                        baseOutcomes: $outcomes,
                        fields: $resolvedFields,
                        locales: $locales,
                        includeI18n: $includeI18n,
                        includeTest: $includeTest,
                    );
                } elseif ($lowerTarget === 'admin:users-manager' || strcasecmp($lowerTarget, 'screen:admin/users-manager') === 0) {
                    if ($profileFieldsSpec !== '') {
                        $resolvedEntries = $surfacePatcher->resolveProfileFieldDescriptors($profileFieldsSpec, defaultReadonly: true);
                        $outcomes = $surfacePatcher->patchUsersManagerOutcomes(
                            baseOutcomes: $outcomes,
                            fieldEntries: $resolvedEntries,
                            locales: $locales,
                            includeI18n: $includeI18n,
                        );
                    }
                }
            } catch (InvalidArgumentException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }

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
                $this->info('Dry-run complete. Zero files were modified.');

                return self::SUCCESS;
            }

            $discovered = false;
            if ((bool) $this->option('discover') && $writes > 0) {
                $this->call('usim:discover');
                $discovered = true;
            }

            if ($writes > 0) {
                $recorder->commit("extend:{$lowerTarget}", $discovered);
                $this->info("Vendor screen override scaffolded ({$writes} file(s) written). Edit visually in Layout Studio or customize hooks in your app class.");
            }

            return self::SUCCESS;
        }

        $rawFields = $this->option('fields');
        $fieldsSpec = is_string($rawFields) && trim($rawFields) !== '' ? $rawFields : self::DEFAULT_USER_FIELDS;
        $rawOnRegister = $this->option('on-register');
        $onRegisterSpec = is_string($rawOnRegister) ? trim($rawOnRegister) : '';
        $rawInUsersManager = $this->option('in-users-manager');
        $inUsersManagerSpec = is_string($rawInUsersManager) ? trim($rawInUsersManager) : '';

        try {
            $fields = $this->parser->parse($fieldsSpec, defaultWhenNull: self::DEFAULT_USER_FIELDS);
            $registerEntries = $onRegisterSpec !== ''
                ? $surfacePatcher->resolveProfileFieldDescriptors($onRegisterSpec, $fields)
                : [];
            $usersManagerEntries = $inUsersManagerSpec !== ''
                ? $surfacePatcher->resolveProfileFieldDescriptors($inUsersManagerSpec, $fields, defaultReadonly: true)
                : [];
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $generator = new UserExtendGenerator($this->filesystem, $this->parser->registry(), $this->config);
        $outcomes = $generator->plan(
            fields: $fields,
            locales: $locales,
            includeI18n: $includeI18n,
            includeOnboarding: (bool) $this->option('onboarding'),
            includeTest: $includeTest,
            withRequest: (bool) $this->option('with-request'),
            usersManagerFields: $usersManagerEntries,
        );

        if ($registerEntries !== []) {
            $vendorGenerator = new VendorScreenExtendGenerator($this->filesystem, $this->config);
            $registerBaseOutcomes = $vendorGenerator->plan(
                target: 'auth:register',
                withService: false,
                force: $force,
            );
            $registerFields = array_map(
                static fn (array $e) => $e['field'],
                $registerEntries,
            );
            $registerOutcomes = $surfacePatcher->patchRegisterOutcomes(
                baseOutcomes: $registerBaseOutcomes,
                fields: $registerFields,
                locales: $locales,
                includeI18n: $includeI18n,
                includeTest: $includeTest,
            );
            $outcomes = array_merge($outcomes, $registerOutcomes);
        }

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
