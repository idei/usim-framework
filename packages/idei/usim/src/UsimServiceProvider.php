<?php

namespace Idei\Usim;

use Idei\Usim\Console\Commands\DiscoverScreensCommand;
use Idei\Usim\Console\Commands\InstallCommand;
use Idei\Usim\Console\Commands\Support\Crud\CrudSchemaInspector;
use Idei\Usim\Console\Commands\Support\Crud\CrudStubRenderer;
use Idei\Usim\Console\Commands\Support\Crud\Eloquent\EloquentModelInspector;
use Idei\Usim\Console\Commands\Support\Crud\Eloquent\EloquentRepositoryRenderer;
use Idei\Usim\Console\Commands\Support\Crud\FieldSpecificationParser;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\CrudWidgetRegistry;
use Idei\Usim\Console\Commands\Support\DeclarativeScreenGenerator;
use Idei\Usim\Console\Commands\Support\Jobs\JobsHistoryManager;
use Idei\Usim\Console\Commands\Support\Extend\ExtendHistoryManager;
use Idei\Usim\Console\Commands\Support\Fields\FieldsHistoryManager;
use Idei\Usim\Console\Commands\Support\Jobs\ScreenJobsPatcher;
use Idei\Usim\Console\Commands\Support\ScaffoldCommandLineBuilder;
use Idei\Usim\Console\Commands\Support\ScaffoldUndoRunner;
use Idei\Usim\Console\Commands\Support\Screen\ImperativeScreenPatcher;
use Idei\Usim\Console\Commands\Support\Screen\ScreenHistoryManager;
use Idei\Usim\Console\Commands\Support\Screen\ScreenInteractiveWizard;
use Idei\Usim\Console\Commands\Support\Screen\ScreenLangFileRenderer;
use Idei\Usim\Console\Commands\Support\Screen\ScreenLayoutResolver;
use Idei\Usim\Console\Commands\Support\Screen\ScreenPresetRegistry;
use Idei\Usim\Console\Commands\Support\Screen\ScreenScaffoldPlanner;
use Idei\Usim\Console\Commands\Support\Screen\ScreenSlotRegistry;
use Idei\Usim\Console\Commands\Support\Screen\ScreenStubRenderer;
use Idei\Usim\Console\Commands\UsimCrudScaffoldCommand;
use Idei\Usim\Console\Commands\UsimDesignCommand;
use Idei\Usim\Console\Commands\UsimDtoScaffoldCommand;
use Idei\Usim\Console\Commands\UsimEnumScaffoldCommand;
use Idei\Usim\Console\Commands\UsimExtendScaffoldCommand;
use Idei\Usim\Console\Commands\UsimFieldScaffoldCommand;
use Idei\Usim\Console\Commands\UsimJobsScaffoldCommand;
use Idei\Usim\Console\Commands\UsimRequestScaffoldCommand;
use Idei\Usim\Console\Commands\UsimScreenScaffoldCommand;
use Idei\Usim\Console\Commands\UsimSyncCommand;
use Idei\Usim\Contracts\AuthSessionServiceInterface;
use Idei\Usim\Contracts\ComponentIdGeneratorInterface;
use Idei\Usim\Contracts\DeviceSecurityGuardInterface;
use Idei\Usim\Contracts\DeviceApiKeyServiceInterface;
use Idei\Usim\Contracts\PersonalDeviceServiceInterface;
use Idei\Usim\Contracts\EmailVerificationCodeServiceInterface;
use Idei\Usim\Contracts\ImagePlaceholderGeneratorInterface;
use Idei\Usim\Contracts\LoginActionInterface;
use Idei\Usim\Contracts\PasswordResetActionInterface;
use Idei\Usim\Contracts\RegisterActionInterface;
use Idei\Usim\Contracts\UpdateProfileActionInterface;
use Idei\Usim\Contracts\UserDetailExtensionInterface;
use Idei\Usim\Contracts\Repositories\DeviceRepositoryInterface;
use Idei\Usim\Contracts\Repositories\JobRepositoryInterface;
use Idei\Usim\Contracts\Repositories\LanguageRepositoryInterface;
use Idei\Usim\Contracts\Repositories\PermissionRepositoryInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\TranslationRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitInvitationRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserInvitationRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UsernameReservationRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Contracts\ScreenAuthorizerInterface;
use Idei\Usim\Contracts\ScreenDiscoveryScannerInterface;
use Idei\Usim\Contracts\ScreenLifecycleOrchestratorInterface;
use Idei\Usim\Contracts\UIDifferInterface;
use Idei\Usim\Contracts\UIStateRepositoryInterface;
use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\Contracts\UnitsServiceInterface;
use Idei\Usim\Contracts\UserInvitationServiceInterface;
use Idei\Usim\Contracts\UsernameAvailabilityServiceInterface;
use Idei\Usim\Contracts\UsimTranslatorInterface;
use Idei\Usim\Design\DesignHistoryManager;
use Idei\Usim\Design\DesignSessionManager;
use Idei\Usim\DTOs\ClientContext;
use Idei\Usim\Events\UserPermissionsChanged;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Events\UsimTopicChanged;
use Idei\Usim\Jobs\CleanTemporaryUploadsJob;
use Idei\Usim\Layout\AbstractLayout;
use Idei\Usim\Listeners\HandleUserPermissionsChanged;
use Idei\Usim\Listeners\UsimEventDispatcher;
use Idei\Usim\Services\Access\PermissionChangeNotifier;
use Idei\Usim\Support\ClientContextHolder;
use Idei\Usim\Support\Translation\TranslationResolver;
use Idei\Usim\Models\UsimDevice;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Navigation\Discovery\ManifestScreenCandidateSource;
use Idei\Usim\Navigation\Discovery\ScreenCandidateSourceInterface;
use Idei\Usim\Persistence\Eloquent\EloquentDeviceRepository;
use Idei\Usim\Persistence\Eloquent\EloquentJobRepository;
use Idei\Usim\Persistence\Eloquent\EloquentLanguageRepository;
use Idei\Usim\Persistence\Eloquent\EloquentPermissionRepository;
use Idei\Usim\Persistence\Eloquent\EloquentRoleRepository;
use Idei\Usim\Persistence\Eloquent\EloquentTranslationRepository;
use Idei\Usim\Persistence\Eloquent\EloquentUnitInvitationRepository;
use Idei\Usim\Persistence\Eloquent\EloquentUnitRepository;
use Idei\Usim\Persistence\Eloquent\EloquentUserInvitationRepository;
use Idei\Usim\Persistence\Eloquent\EloquentUsernameReservationRepository;
use Idei\Usim\Persistence\Eloquent\EloquentUserRepository;
use Idei\Usim\Persistence\File\PhpFileDeviceRepository;
use Idei\Usim\Persistence\File\PhpFileJobRepository;
use Idei\Usim\Persistence\File\PhpFileLanguageRepository;
use Idei\Usim\Persistence\File\PhpFilePermissionRepository;
use Idei\Usim\Persistence\File\PhpFileRoleRepository;
use Idei\Usim\Persistence\File\PhpFileTranslationRepository;
use Idei\Usim\Persistence\File\PhpFileUnitInvitationRepository;
use Idei\Usim\Persistence\File\PhpFileUnitRepository;
use Idei\Usim\Persistence\File\PhpFileUserInvitationRepository;
use Idei\Usim\Persistence\File\PhpFileUsernameReservationRepository;
use Idei\Usim\Persistence\File\PhpFileUserRepository;
use Idei\Usim\Persistence\Memory\InMemoryDeviceRepository;
use Idei\Usim\Persistence\Memory\InMemoryJobRepository;
use Idei\Usim\Persistence\Memory\InMemoryLanguageRepository;
use Idei\Usim\Persistence\Memory\InMemoryPermissionRepository;
use Idei\Usim\Persistence\Memory\InMemoryRoleRepository;
use Idei\Usim\Persistence\Memory\InMemoryTranslationRepository;
use Idei\Usim\Persistence\Memory\InMemoryUnitInvitationRepository;
use Idei\Usim\Persistence\Memory\InMemoryUnitRepository;
use Idei\Usim\Persistence\Memory\InMemoryUserInvitationRepository;
use Idei\Usim\Persistence\Memory\InMemoryUsernameReservationRepository;
use Idei\Usim\Persistence\Memory\InMemoryUserRepository;
use Idei\Usim\Persistence\Support\PackageMigrationPathResolver;
use Idei\Usim\Services\Auth\AuthSessionService;
use Idei\Usim\Services\Auth\EmailVerificationCodeService;
use Idei\Usim\Services\Auth\LoginService;
use Idei\Usim\Services\Auth\PasswordResetAction;
use Idei\Usim\Services\Auth\ProfileUpdateAction;
use Idei\Usim\Services\Auth\RegisterService;
use Idei\Usim\Services\Auth\RepositoryRegisterAction;
use Idei\Usim\Services\Auth\UserInvitationService;
use Idei\Usim\Services\Auth\UsernameAvailabilityService;
use Idei\Usim\Services\ImagePlaceholders\SvgImagePlaceholderGenerator;
use Idei\Usim\Services\Jobs\UsimJobTracker;
use Idei\Usim\Services\Units\RepositoryUnitContextResolver;
use Idei\Usim\Services\Units\UnitsSyncService;
use Idei\Usim\Support\ComponentDiffer;
use Idei\Usim\Support\ComponentIdGenerator;
use Idei\Usim\Support\DeviceDelegatedContext;
use Idei\Usim\Support\DeviceSecurityGuard;
use Idei\Usim\Services\Device\DeviceApiKeyService;
use Idei\Usim\Services\Device\PersonalDeviceService;
use Idei\Usim\Http\Middleware\AuthenticateUsimDevice;
use Idei\Usim\Support\FileScreenDiscoveryScanner;
use Idei\Usim\Support\MethodParameterResolver;
use Idei\Usim\Support\ScreenLifecycleOrchestrator;
use Idei\Usim\Support\SpatieScreenAuthorizer;
use Idei\Usim\Support\Translation\TranslationDatasetQuery;
use Idei\Usim\Support\Translation\TranslationKeyManager;
use Idei\Usim\Support\Translation\TranslationValueResolver;
use Idei\Usim\Support\TranslationService;
use Idei\Usim\Support\UIIdGenerator;
use Idei\Usim\Support\UIStateRepository;
use Idei\Usim\Support\UsimConfig;
use Idei\Usim\Support\UsimIconRegistry;
use Idei\Usim\Support\UsimTranslator;
use Idei\Usim\Sync\Handlers\DeviceSyncHandler;
use Idei\Usim\Sync\Handlers\LangSyncHandler;
use Idei\Usim\Sync\Handlers\RoleSyncHandler;
use Idei\Usim\Sync\Handlers\UnitSyncHandler;
use Idei\Usim\Sync\Handlers\UserSyncHandler;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\ServiceProvider;
use Laravel\Octane\Events\RequestReceived;

class UsimServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        /** @var \Illuminate\Contracts\Config\Repository $configRepo */
        $configRepo = $this->app->make('config');
        $publishedConfig = $configRepo->get('usim');
        $hasPublishedConfig = \is_array($publishedConfig) && $publishedConfig !== [];
        $omittedUnits = $hasPublishedConfig && ! \array_key_exists('units', $publishedConfig);

        $this->mergeConfigFrom(
            __DIR__.'/../config/usim.php',
            'usim'
        );

        if ($omittedUnits) {
            $configRepo->set('usim.units', ['enabled' => false]);
        }

        $this->app->bindIf(
            ImagePlaceholderGeneratorInterface::class,
            fn ($app) => $app->make(
                $app['config']->get('usim.images.placeholder.generator', SvgImagePlaceholderGenerator::class)
            )
        );

        $this->app->scoped(UIChangesCollector::class, function ($app) {
            return new UIChangesCollector;
        });

        $this->app->scoped(
            ComponentIdGeneratorInterface::class,
            ComponentIdGenerator::class
        );

        $this->app->scoped(
            UIStateRepositoryInterface::class,
            UIStateRepository::class
        );

        $this->app->scoped(
            ScreenLifecycleOrchestratorInterface::class,
            ScreenLifecycleOrchestrator::class
        );

        $this->app->singleton(MethodParameterResolver::class);

        $this->app->scoped(LanguageRepositoryInterface::class, function ($app): LanguageRepositoryInterface {
            $driver = $app['config']->get('usim.repositories.languages', 'eloquent');

            return match ($driver) {
                'eloquent', null, '' => $app->make(EloquentLanguageRepository::class),
                'file', 'php' => $app->make(PhpFileLanguageRepository::class),
                'memory' => new InMemoryLanguageRepository,
                default => is_string($driver) && class_exists($driver)
                    ? $app->make($driver)
                    : $app->make(EloquentLanguageRepository::class),
            };
        });

        $this->app->scoped(TranslationRepositoryInterface::class, function ($app): TranslationRepositoryInterface {
            $driver = $app['config']->get('usim.repositories.translations', 'eloquent');

            return match ($driver) {
                'eloquent', null, '' => $app->make(EloquentTranslationRepository::class),
                'file', 'php' => new PhpFileTranslationRepository($app->make(LanguageRepositoryInterface::class)),
                'memory' => new InMemoryTranslationRepository($app->make(LanguageRepositoryInterface::class)),
                default => is_string($driver) && class_exists($driver)
                    ? $app->make($driver)
                    : $app->make(EloquentTranslationRepository::class),
            };
        });

        $this->app->scoped(UnitRepositoryInterface::class, function ($app): UnitRepositoryInterface {
            $driver = $app['config']->get('usim.repositories.units', 'eloquent');

            return match ($driver) {
                'eloquent', null, '' => $app->make(EloquentUnitRepository::class),
                'file', 'php' => $app->make(PhpFileUnitRepository::class),
                'memory' => new InMemoryUnitRepository,
                default => is_string($driver) && class_exists($driver)
                    ? $app->make($driver)
                    : $app->make(EloquentUnitRepository::class),
            };
        });

        $this->app->scoped(PermissionRepositoryInterface::class, function ($app): PermissionRepositoryInterface {
            $driver = $app['config']->get('usim.repositories.permissions', 'eloquent');

            return match ($driver) {
                'eloquent', null, '' => $app->make(EloquentPermissionRepository::class),
                'file', 'php' => $app->make(PhpFilePermissionRepository::class),
                'memory' => new InMemoryPermissionRepository,
                default => is_string($driver) && class_exists($driver)
                    ? $app->make($driver)
                    : $app->make(EloquentPermissionRepository::class),
            };
        });

        $this->app->scoped(RoleRepositoryInterface::class, function ($app): RoleRepositoryInterface {
            $driver = $app['config']->get('usim.repositories.roles', 'eloquent');

            return match ($driver) {
                'eloquent', null, '' => $app->make(EloquentRoleRepository::class),
                'file', 'php' => new PhpFileRoleRepository($app->make(PermissionRepositoryInterface::class)),
                'memory' => new InMemoryRoleRepository($app->make(PermissionRepositoryInterface::class)),
                default => is_string($driver) && class_exists($driver)
                    ? $app->make($driver)
                    : $app->make(EloquentRoleRepository::class),
            };
        });

        $this->app->scoped(UserRepositoryInterface::class, function ($app): UserRepositoryInterface {
            $driver = $app['config']->get('usim.repositories.users', 'eloquent');

            return match ($driver) {
                'eloquent', null, '' => $app->make(EloquentUserRepository::class),
                'file', 'php' => new PhpFileUserRepository($app->make(RoleRepositoryInterface::class)),
                'memory' => new InMemoryUserRepository($app->make(RoleRepositoryInterface::class)),
                default => is_string($driver) && class_exists($driver)
                    ? $app->make($driver)
                    : $app->make(EloquentUserRepository::class),
            };
        });

        $this->app->scoped(UserInvitationRepositoryInterface::class, function ($app): UserInvitationRepositoryInterface {
            $driver = $app['config']->get('usim.repositories.invitations', $app['config']->get('usim.repositories.users', 'eloquent'));

            return match ($driver) {
                'eloquent', null, '' => $app->make(EloquentUserInvitationRepository::class),
                'file', 'php' => $app->make(PhpFileUserInvitationRepository::class),
                'memory' => new InMemoryUserInvitationRepository,
                default => is_string($driver) && class_exists($driver)
                    ? $app->make($driver)
                    : $app->make(EloquentUserInvitationRepository::class),
            };
        });

        $this->app->scoped(UnitInvitationRepositoryInterface::class, function ($app): UnitInvitationRepositoryInterface {
            $driver = $app['config']->get('usim.repositories.unit_invitations', $app['config']->get('usim.repositories.units', 'eloquent'));

            return match ($driver) {
                'eloquent', null, '' => $app->make(EloquentUnitInvitationRepository::class),
                'file', 'php' => $app->make(PhpFileUnitInvitationRepository::class),
                'memory' => new InMemoryUnitInvitationRepository,
                default => is_string($driver) && class_exists($driver)
                    ? $app->make($driver)
                    : $app->make(EloquentUnitInvitationRepository::class),
            };
        });

        $this->app->scoped(UsernameReservationRepositoryInterface::class, function ($app): UsernameReservationRepositoryInterface {
            $driver = $app['config']->get('usim.repositories.username_reservations', $app['config']->get('usim.repositories.users', 'eloquent'));

            return match ($driver) {
                'eloquent', null, '' => $app->make(EloquentUsernameReservationRepository::class),
                'file', 'php' => $app->make(PhpFileUsernameReservationRepository::class),
                'memory' => new InMemoryUsernameReservationRepository,
                default => is_string($driver) && class_exists($driver)
                    ? $app->make($driver)
                    : $app->make(EloquentUsernameReservationRepository::class),
            };
        });

        $this->app->bindIf(
            EmailVerificationCodeServiceInterface::class,
            EmailVerificationCodeService::class,
        );

        $this->app->bindIf(
            UsernameAvailabilityServiceInterface::class,
            UsernameAvailabilityService::class,
        );

        $this->app->bindIf(
            UserInvitationServiceInterface::class,
            UserInvitationService::class,
        );

        $this->app->scoped(DeviceRepositoryInterface::class, function ($app): DeviceRepositoryInterface {
            $driver = $app['config']->get('usim.repositories.devices', 'eloquent');

            return match ($driver) {
                'eloquent', null, '' => $app->make(EloquentDeviceRepository::class),
                'file', 'php' => new PhpFileDeviceRepository(
                    $app->make(UnitRepositoryInterface::class),
                    $app->make(RoleRepositoryInterface::class),
                ),
                'memory' => new InMemoryDeviceRepository(
                    $app->make(UnitRepositoryInterface::class),
                    $app->make(RoleRepositoryInterface::class),
                ),
                default => is_string($driver) && class_exists($driver)
                    ? $app->make($driver)
                    : $app->make(EloquentDeviceRepository::class),
            };
        });

        $this->app->scoped(JobRepositoryInterface::class, function ($app): JobRepositoryInterface {
            $rawRepos = $app['config']->get('usim.repositories', []);
            $repos = is_array($rawRepos) ? $rawRepos : [];
            $driver = PackageMigrationPathResolver::resolveJobsDriver($repos);

            return match ($driver) {
                'eloquent', null, '' => $app->make(EloquentJobRepository::class),
                'file', 'php' => $app->make(PhpFileJobRepository::class),
                'memory' => new InMemoryJobRepository,
                default => is_string($driver) && class_exists($driver)
                    ? $app->make($driver)
                    : $app->make(EloquentJobRepository::class),
            };
        });

        $this->app->scoped(UsimJobTracker::class, static function ($app): UsimJobTracker {
            return new UsimJobTracker(
                jobs: $app->make(JobRepositoryInterface::class),
                users: $app->make(UserRepositoryInterface::class),
            );
        });

        $this->app->scoped(PermissionChangeNotifier::class, static function ($app): PermissionChangeNotifier {
            return new PermissionChangeNotifier(
                users: $app->make(UserRepositoryInterface::class),
                units: $app->make(UnitRepositoryInterface::class),
            );
        });

        $this->app->scoped(TranslationService::class, function ($app) {
            return new TranslationService(
                $app->make(TranslationKeyManager::class),
                $app->make(TranslationDatasetQuery::class),
                $app->make(TranslationValueResolver::class),
                $app->make(LanguageRepositoryInterface::class),
                $app->make(TranslationRepositoryInterface::class),
            );
        });

        $this->app->singleton(UsimTranslatorInterface::class, function ($app) {
            return new UsimTranslator($app->make('translator'));
        });

        $this->app->alias(UsimTranslatorInterface::class, UsimTranslator::class);

        $this->app->singleton(UsimConfig::class, function () {
            return new UsimConfig;
        });

        $this->app->singleton(UsimIconRegistry::class, function () {
            return new UsimIconRegistry;
        });

        $this->app->singleton(
            UIDifferInterface::class,
            ComponentDiffer::class
        );

        $this->app->singleton(
            ScreenAuthorizerInterface::class,
            SpatieScreenAuthorizer::class
        );

        $this->app->singleton(
            ScreenDiscoveryScannerInterface::class,
            FileScreenDiscoveryScanner::class
        );

        $this->app->singleton(
            ScreenCandidateSourceInterface::class,
            ManifestScreenCandidateSource::class
        );

        $this->app->scoped(UnitContextResolverInterface::class, static function ($app): UnitContextResolverInterface {
            return $app->make(RepositoryUnitContextResolver::class);
        });

        $this->app->bind(UnitsServiceInterface::class, UnitsSyncService::class);

        $this->app->bindIf(AuthSessionServiceInterface::class, static function ($app): AuthSessionServiceInterface {
            if (class_exists('App\\Services\\Auth\\AuthSessionService')) {
                $candidate = $app->make('App\\Services\\Auth\\AuthSessionService');
                if ($candidate instanceof AuthSessionServiceInterface) {
                    return $candidate;
                }
            }

            return $app->make(AuthSessionService::class);
        });

        $this->app->bindIf(LoginActionInterface::class, static function ($app): LoginActionInterface {
            if (class_exists('App\\Services\\Auth\\LoginService')) {
                $candidate = $app->make('App\\Services\\Auth\\LoginService');
                if ($candidate instanceof LoginActionInterface) {
                    return $candidate;
                }
            }

            return $app->make(LoginService::class);
        });

        $this->app->scoped(RegisterActionInterface::class, function ($app): RegisterActionInterface {
            $usersDriver = $app['config']->get('usim.repositories.users', 'eloquent');
            if ($usersDriver === 'eloquent' || $usersDriver === null || $usersDriver === '') {
                if (class_exists('App\\Services\\Auth\\RegisterService')) {
                    $candidate = $app->make('App\\Services\\Auth\\RegisterService');
                    if ($candidate instanceof RegisterActionInterface) {
                        return $candidate;
                    }
                }

                return $app->make(RegisterService::class);
            }

            return $app->make(RepositoryRegisterAction::class);
        });

        $this->app->bindIf(PasswordResetActionInterface::class, static function ($app): PasswordResetActionInterface {
            if (class_exists('App\\Services\\Auth\\PasswordResetAction')) {
                $candidate = $app->make('App\\Services\\Auth\\PasswordResetAction');
                if ($candidate instanceof PasswordResetActionInterface) {
                    return $candidate;
                }
            }

            return $app->make(PasswordResetAction::class);
        });

        $this->app->bindIf(UpdateProfileActionInterface::class, static function ($app): UpdateProfileActionInterface {
            if (class_exists('App\\Services\\Auth\\ProfileUpdateAction')) {
                $candidate = $app->make('App\\Services\\Auth\\ProfileUpdateAction');
                if ($candidate instanceof UpdateProfileActionInterface) {
                    return $candidate;
                }
            }

            return $app->make(ProfileUpdateAction::class);
        });

        if (
            class_exists('App\\Services\\Account\\UserProfileUsersManagerExtension')
            && is_subclass_of('App\\Services\\Account\\UserProfileUsersManagerExtension', UserDetailExtensionInterface::class)
        ) {
            $this->app->bindIf(
                UserDetailExtensionInterface::class,
                'App\\Services\\Account\\UserProfileUsersManagerExtension',
            );
        }

        $this->registerAuthRequestOverrides();

        $this->app->scoped(DeviceSecurityGuardInterface::class, static function ($app): DeviceSecurityGuardInterface {
            return $app->make(DeviceSecurityGuard::class);
        });

        $this->app->scoped(DeviceApiKeyServiceInterface::class, static function ($app): DeviceApiKeyServiceInterface {
            return $app->make(DeviceApiKeyService::class);
        });

        $this->app->scoped(PersonalDeviceServiceInterface::class, static function ($app): PersonalDeviceServiceInterface {
            return $app->make(PersonalDeviceService::class);
        });

        $this->app->scoped(ClientContext::class, static function (): ClientContext {
            return ClientContextHolder::current();
        });

        $this->app->tag([
            RoleSyncHandler::class,
            UnitSyncHandler::class,
            UserSyncHandler::class,
            DeviceSyncHandler::class,
            LangSyncHandler::class,
        ], 'usim.sync_handlers');

        $this->app->singleton(CrudWidgetRegistry::class, static function (): CrudWidgetRegistry {
            return CrudWidgetRegistry::withDefaults();
        });

        $this->app->singleton(FieldSpecificationParser::class, static function ($app): FieldSpecificationParser {
            return new FieldSpecificationParser($app->make(CrudWidgetRegistry::class));
        });

        $this->app->singleton(CrudSchemaInspector::class, static function ($app): CrudSchemaInspector {
            return new CrudSchemaInspector(
                filesystem: $app->make(Filesystem::class),
                fieldParser: $app->make(FieldSpecificationParser::class),
                widgets: $app->make(CrudWidgetRegistry::class),
            );
        });

        $this->app->singleton(CrudStubRenderer::class, static function ($app): CrudStubRenderer {
            return new CrudStubRenderer($app->make(CrudWidgetRegistry::class));
        });

        $this->app->singleton(EloquentModelInspector::class, static function ($app): EloquentModelInspector {
            return new EloquentModelInspector(
                widgets: $app->make(CrudWidgetRegistry::class),
                fieldParser: $app->make(FieldSpecificationParser::class),
            );
        });

        $this->app->singleton(EloquentRepositoryRenderer::class, static function (): EloquentRepositoryRenderer {
            return new EloquentRepositoryRenderer;
        });

        $this->registerScreenScaffoldingServices();

        $this->app->singleton(FieldsHistoryManager::class, function ($app): FieldsHistoryManager {
            return new FieldsHistoryManager($app->make(Filesystem::class));
        });

        $this->app->singleton(ExtendHistoryManager::class, function ($app): ExtendHistoryManager {
            return new ExtendHistoryManager($app->make(Filesystem::class));
        });

        $this->app->singleton(DesignHistoryManager::class, function ($app): DesignHistoryManager {
            return new DesignHistoryManager($app->make(Filesystem::class));
        });

        $this->app->singleton(DesignSessionManager::class, function ($app): DesignSessionManager {
            return new DesignSessionManager($app->make(Filesystem::class));
        });

        $this->commands([
            DiscoverScreensCommand::class,
            InstallCommand::class,
            UsimSyncCommand::class,
            UsimScreenScaffoldCommand::class,
            UsimRequestScaffoldCommand::class,
            UsimDtoScaffoldCommand::class,
            UsimEnumScaffoldCommand::class,
            UsimCrudScaffoldCommand::class,
            UsimFieldScaffoldCommand::class,
            UsimExtendScaffoldCommand::class,
            UsimDesignCommand::class,
            UsimJobsScaffoldCommand::class,
        ]);
    }

    public function boot(Dispatcher $events): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        if ($this->app->environment(['local', 'testing'])) {
            $this->loadRoutesFrom(__DIR__.'/../routes/design.php');
        }
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'usim');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'usim');
        $this->registerDriverMigrations();

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../database/migrations' => database_path('migrations/usim'),
            ], 'usim-migrations');
            $this->publishes([
                __DIR__.'/../resources/assets' => public_path('vendor/idei/usim'),
            ], 'usim-assets');

            $this->publishes([
                __DIR__.'/../resources/icons' => public_path('vendor/idei/usim/icons'),
            ], 'usim-icons');

            $this->publishes([
                __DIR__.'/../docs' => base_path('docs/usim'),
            ], 'usim-docs');

            $this->publishes([
                __DIR__.'/../stubs/scaffolding' => base_path('stubs/usim'),
            ], 'usim-stubs');

            $this->publishes([
                __DIR__.'/../stubs/scaffolding/crud' => base_path('stubs/usim/crud'),
            ], 'usim-crud-stubs');

            $this->publishes([
                __DIR__.'/../stubs/scaffolding/screen' => base_path('stubs/usim/screen'),
            ], 'usim-screen-stubs');

            $this->publishes([
                __DIR__.'/../stubs/scaffolding/jobs' => base_path('stubs/usim/jobs'),
            ], 'usim-jobs-stubs');
        }

        // Programar limpieza de archivos temporales (Self-healing maintenance)
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->job(new CleanTemporaryUploadsJob)->hourly();
        });

        // Registrar Evento del Sistema
        $events->listen(UsimEvent::class, UsimEventDispatcher::class);
        $events->listen(UserPermissionsChanged::class, HandleUserPermissionsChanged::class);

        // Listener para resetear estado request-scoped en Octane/RoadRunner
        // Nota: no invocar setLocale() aqui — este listener puede ejecutarse antes de
        // Octane::FlushLocaleState (que reasigna Carbon y LogManager al nuevo sandbox)
        // y Octane ya aisla/resetea config, translator y Carbon en cada request.
        if (class_exists(RequestReceived::class)) {
            $events->listen(RequestReceived::class, static function (RequestReceived $event): void {
                UIIdGenerator::reset();
                DeviceDelegatedContext::clear();
                ClientContextHolder::clear();
                Screen::resetRequestContext();
                UsimEventDispatcher::resetRequestState();
                TranslationResolver::clearContext();
                if (class_exists(AbstractLayout::class)) {
                    AbstractLayout::resetRequestState();
                }

                $event->sandbox->forgetInstance(ClientContext::class);
            });
        }

        /** @var Router $router */
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('usim.device', AuthenticateUsimDevice::class);

        $this->publishes([
            __DIR__.'/../config/usim.php' => config_path('usim.php'),
        ], 'usim-config');

        // Forzamos a Spatie a usar el modelo de Roles extendido de USIM
        config([
            'permission.models.role' => UsimRole::class,
        ]);

        // Inyectamos dinámicamente los Guards y Providers para los actores de USIM
        $this->injectUsimAuthGuards();

        $this->app->booted(function (): void {
            $this->registerUsimBroadcasting();
        });
    }

    protected function registerUsimBroadcasting(): void
    {
        if ((bool) config('usim.broadcasting.register_routes', true)
            && ! ($this->app instanceof CachesRoutes && $this->app->routesAreCached())
        ) {
            /** @var Router $router */
            $router = $this->app->make(Router::class);
            $hasAuthRoute = false;

            /** @var Route $route */
            foreach ($router->getRoutes()->getRoutes() as $route) {
                if (trim($route->uri(), '/') === 'broadcasting/auth') {
                    $hasAuthRoute = true;
                    break;
                }
            }

            if (! $hasAuthRoute) {
                Broadcast::routes();
            }
        }

        UsimTopicChanged::registerDefaultChannel();
    }

    /**
     * Auto-bind vendor Auth UIRequests to extended app subclasses when present under App\UI\Requests\Auth\*.
     */
    private function registerAuthRequestOverrides(): void
    {
        $requestNames = [
            'LoginRequest',
            'RegisterRequest',
            'UpdateProfileRequest',
            'ForgotPasswordRequest',
            'ResetPasswordRequest',
            'ChangeEmailRequest',
            'ChangePasswordRequest',
        ];

        $rawRequestsNs = config('usim.requests_namespace', 'App\\UI\\Requests');
        $appRequestsNs = is_string($rawRequestsNs) && trim($rawRequestsNs, '\\') !== ''
            ? trim($rawRequestsNs, '\\')
            : 'App\\UI\\Requests';

        foreach ($requestNames as $name) {
            $vendorClass = 'Idei\\Usim\\Http\\Requests\\Auth\\'.$name;
            $appClass = $appRequestsNs.'\\Auth\\'.$name;

            if (class_exists($appClass) && is_subclass_of($appClass, $vendorClass)) {
                $this->app->bind($vendorClass, $appClass);
            }
        }
    }

    private function registerScreenScaffoldingServices(): void
    {
        $this->app->singleton(ScreenLayoutResolver::class, static fn (): ScreenLayoutResolver => new ScreenLayoutResolver);
        $this->app->singleton(ScreenSlotRegistry::class, static fn (): ScreenSlotRegistry => ScreenSlotRegistry::withDefaults());
        $this->app->singleton(ScreenPresetRegistry::class, static fn (): ScreenPresetRegistry => ScreenPresetRegistry::withDefaults());
        $this->app->singleton(ImperativeScreenPatcher::class, static fn (): ImperativeScreenPatcher => new ImperativeScreenPatcher);
        $this->app->singleton(ScreenInteractiveWizard::class, static fn (): ScreenInteractiveWizard => new ScreenInteractiveWizard);
        $this->app->singleton(ScaffoldUndoRunner::class, static fn (): ScaffoldUndoRunner => new ScaffoldUndoRunner);
        $this->app->singleton(ScaffoldCommandLineBuilder::class, static fn (): ScaffoldCommandLineBuilder => new ScaffoldCommandLineBuilder);
        $this->app->singleton(ScreenHistoryManager::class, static function ($app): ScreenHistoryManager {
            return new ScreenHistoryManager($app->make(Filesystem::class));
        });
        $this->app->singleton(JobsHistoryManager::class, static function ($app): JobsHistoryManager {
            return new JobsHistoryManager($app->make(Filesystem::class));
        });
        $this->app->singleton(ScreenJobsPatcher::class, static fn (): ScreenJobsPatcher => new ScreenJobsPatcher);

        $this->app->singleton(ScreenStubRenderer::class, static function ($app): ScreenStubRenderer {
            return new ScreenStubRenderer(
                presets: $app->make(ScreenPresetRegistry::class),
                slots: $app->make(ScreenSlotRegistry::class),
            );
        });

        $this->app->singleton(ScreenLangFileRenderer::class, static function ($app): ScreenLangFileRenderer {
            return new ScreenLangFileRenderer(
                presets: $app->make(ScreenPresetRegistry::class),
                slots: $app->make(ScreenSlotRegistry::class),
            );
        });

        $this->app->singleton(ScreenScaffoldPlanner::class, static function ($app): ScreenScaffoldPlanner {
            return new ScreenScaffoldPlanner(
                layoutResolver: $app->make(ScreenLayoutResolver::class),
                presets: $app->make(ScreenPresetRegistry::class),
                slots: $app->make(ScreenSlotRegistry::class),
            );
        });

        $this->app->singleton(DeclarativeScreenGenerator::class, static function ($app): DeclarativeScreenGenerator {
            return new DeclarativeScreenGenerator(
                layoutResolver: $app->make(ScreenLayoutResolver::class),
                slotRegistry: $app->make(ScreenSlotRegistry::class),
                stubRenderer: $app->make(ScreenStubRenderer::class),
                langRenderer: $app->make(ScreenLangFileRenderer::class),
            );
        });
    }

    private function registerDriverMigrations(): void
    {
        if (! (bool) config('usim.migrations.enabled', true)) {
            return;
        }

        $rawRepos = config('usim.repositories', []);
        $repos = is_array($rawRepos) ? $rawRepos : [];
        $paths = PackageMigrationPathResolver::resolve(__DIR__.'/../database/migrations', $repos);

        if ($paths !== []) {
            $this->loadMigrationsFrom($paths);
        }
    }

    /**
     * Inyecta los Guards y Providers necesarios para los Actores Polimórficos de USIM
     * sin modificar el archivo físico config/auth.php del usuario.
     */
    protected function injectUsimAuthGuards(): void
    {
        $configured = config('usim.models.device', UsimDevice::class);
        $deviceClass = is_string($configured) && $configured !== ''
            ? $configured
            : UsimDevice::class;

        if ($deviceClass !== UsimDevice::class && ! class_exists($deviceClass)) {
            $deviceClass = UsimDevice::class;
        }

        config([
            'auth.providers.devices' => [
                'driver' => 'eloquent',
                'model' => $deviceClass,
            ],
            'auth.guards.device' => [
                'driver' => 'session',
                'provider' => 'devices',
            ],
        ]);
    }
}
