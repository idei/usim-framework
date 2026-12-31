<?php

declare(strict_types=1);

use App\Models\User;
use Idei\Usim\Auth\UsimDeviceActor;
use Idei\Usim\Auth\UsimUserActor;
use Idei\Usim\Console\Commands\Support\InstallAppScaffoldingManager;
use Idei\Usim\Console\Commands\Support\InstallContextResolver;
use Idei\Usim\Console\Commands\Support\InstallMigrationStatusChecker;
use Idei\Usim\Console\Commands\Support\InstallStubPublisher;
use Idei\Usim\Console\Commands\Support\SeedAccessControl;
use Idei\Usim\Contracts\AuthorizableActorInterface;
use Idei\Usim\Contracts\DeviceSecurityGuardInterface;
use Idei\Usim\Contracts\PairableActorInterface;
use Idei\Usim\Contracts\Repositories\DeviceRepositoryInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\Contracts\UsimUserInterface;
use Idei\Usim\DTOs\Persistence\DeviceRecord;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Models\UsimDevice;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Persistence\Eloquent\EloquentDeviceRepository;
use Idei\Usim\Persistence\Eloquent\EloquentRoleRepository;
use Idei\Usim\Persistence\Eloquent\EloquentUnitRepository;
use Idei\Usim\Persistence\Eloquent\EloquentUserRepository;
use Idei\Usim\Persistence\File\PhpFileDeviceRepository;
use Idei\Usim\Persistence\File\PhpFilePermissionRepository;
use Idei\Usim\Persistence\File\PhpFileRoleRepository;
use Idei\Usim\Persistence\File\PhpFileUnitRepository;
use Idei\Usim\Persistence\File\PhpFileUserRepository;
use Idei\Usim\Persistence\Memory\InMemoryDeviceRepository;
use Idei\Usim\Persistence\Memory\InMemoryPermissionRepository;
use Idei\Usim\Persistence\Memory\InMemoryRoleRepository;
use Idei\Usim\Persistence\Memory\InMemoryUnitRepository;
use Idei\Usim\Persistence\Memory\InMemoryUserRepository;
use Idei\Usim\Persistence\Support\PackageMigrationPathResolver;
use Idei\Usim\Screen;
use Idei\Usim\Screens\Admin\AdminDevicePairingScreen;
use Idei\Usim\Screens\Admin\DevicesManager;
use Idei\Usim\Screens\Admin\UsersManager;
use Idei\Usim\Services\Admin\DeviceMasterDetailService;
use Idei\Usim\Services\Units\UnitsSyncService;
use Idei\Usim\Support\DevicePairingManager;
use Idei\Usim\Support\DeviceSyncService;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Idei\Usim\Support\UIIdGenerator;
use Idei\Usim\Support\UIStateManager;
use Idei\Usim\Support\UsersSyncService;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * @return array{repo: UserRepositoryInterface, cleanup: callable(): void}
 */
function makeUserRepositoryDriver(string $driver): array
{
    $tempDir = sys_get_temp_dir().'/usim_user_repo_'.bin2hex(random_bytes(6));

    if ($driver === 'memory') {
        $perms = new InMemoryPermissionRepository;
        $perms->ensure('admin.users_manager.access', 'web');
        $roles = new InMemoryRoleRepository($perms, [
            new RoleRecord(name: 'root', guardName: 'web'),
            new RoleRecord(name: 'admin', guardName: 'web', permissionNames: ['admin.users_manager.access']),
            new RoleRecord(name: 'member', guardName: 'web'),
        ]);

        return [
            'repo' => new InMemoryUserRepository($roles),
            'cleanup' => static function (): void {},
        ];
    }

    if ($driver === 'file') {
        File::makeDirectory($tempDir, 0755, true);
        $perms = new PhpFilePermissionRepository($tempDir, seedFromConfigWhenMissing: false);
        $perms->ensure('admin.users_manager.access', 'web');
        $roles = new PhpFileRoleRepository($perms, $tempDir, seedFromConfigWhenMissing: false);
        $roles->upsert(new RoleRecord(name: 'root', guardName: 'web'));
        $roles->upsert(new RoleRecord(name: 'admin', guardName: 'web', permissionNames: ['admin.users_manager.access']));
        $roles->upsert(new RoleRecord(name: 'member', guardName: 'web'));

        return [
            'repo' => new PhpFileUserRepository($roles, $tempDir),
            'cleanup' => static function () use ($tempDir): void {
                File::deleteDirectory($tempDir);
            },
        ];
    }

    Permission::findOrCreate('admin.users_manager.access', 'web');
    $roles = new EloquentRoleRepository;
    $roles->upsert(new RoleRecord(name: 'root', guardName: 'web'));
    $roles->upsert(new RoleRecord(name: 'admin', guardName: 'web', permissionNames: ['admin.users_manager.access']));
    $roles->upsert(new RoleRecord(name: 'member', guardName: 'web'));

    return [
        'repo' => new EloquentUserRepository,
        'cleanup' => static function (): void {},
    ];
}

/**
 * @return array{repo: DeviceRepositoryInterface, cleanup: callable(): void}
 */
function makeDeviceRepositoryDriver(string $driver): array
{
    $tempDir = sys_get_temp_dir().'/usim_device_repo_'.bin2hex(random_bytes(6));

    if ($driver === 'memory') {
        $units = new InMemoryUnitRepository([
            new UnitRecord(slug: 'main', type: 'system'),
            new UnitRecord(slug: 'idei', type: 'institute'),
            new UnitRecord(slug: 'oafa', type: 'institute'),
        ]);
        $roles = new InMemoryRoleRepository(seed: [
            new RoleRecord(name: 'smart_tv', guardName: 'device'),
            new RoleRecord(name: 'sensor', guardName: 'device'),
        ]);

        return [
            'repo' => new InMemoryDeviceRepository($units, $roles),
            'cleanup' => static function (): void {},
        ];
    }

    if ($driver === 'file') {
        File::makeDirectory($tempDir, 0755, true);
        $units = new PhpFileUnitRepository($tempDir, seedFromConfigWhenMissing: false);
        $units->upsert(new UnitRecord(slug: 'main', type: 'system'));
        $units->upsert(new UnitRecord(slug: 'idei', type: 'institute'));
        $units->upsert(new UnitRecord(slug: 'oafa', type: 'institute'));

        $perms = new PhpFilePermissionRepository($tempDir, seedFromConfigWhenMissing: false);
        $roles = new PhpFileRoleRepository($perms, $tempDir, seedFromConfigWhenMissing: false);
        $roles->upsert(new RoleRecord(name: 'smart_tv', guardName: 'device'));
        $roles->upsert(new RoleRecord(name: 'sensor', guardName: 'device'));

        return [
            'repo' => new PhpFileDeviceRepository($units, $roles, $tempDir),
            'cleanup' => static function () use ($tempDir): void {
                File::deleteDirectory($tempDir);
            },
        ];
    }

    $units = new EloquentUnitRepository;
    $units->upsert(new UnitRecord(slug: 'main', type: 'system'));
    $units->upsert(new UnitRecord(slug: 'idei', type: 'institute'));
    $units->upsert(new UnitRecord(slug: 'oafa', type: 'institute'));

    $roles = new EloquentRoleRepository;
    $roles->upsert(new RoleRecord(name: 'smart_tv', guardName: 'device'));
    $roles->upsert(new RoleRecord(name: 'sensor', guardName: 'device'));

    return [
        'repo' => new EloquentDeviceRepository,
        'cleanup' => static function (): void {},
    ];
}

beforeEach(function () {
    $this->useFullPackageUsimConfig();
});

it('satisfies UserRepositoryInterface identically across memory, file, and eloquent drivers', function (string $driver): void {
    $ctx = makeUserRepositoryDriver($driver);
    $repo = $ctx['repo'];

    try {
        config()->set('permission.teams', true);

        $hash = Hash::make('Secret123!');
        $alice = $repo->upsert(new UserRecord(
            name: 'Alice Wonder',
            email: 'alice@example.test',
            passwordHash: $hash,
            profileImage: 'alice.png',
            emailVerifiedAt: '2026-02-01T12:00:00+00:00',
            termsAcceptedAt: '2026-02-01T12:00:00+00:00',
            unitRoles: ['idei' => ['admin']],
            globalRoles: ['admin'],
            attributes: ['custom_department' => 'Astro'],
        ));

        $bob = $repo->upsert(new UserRecord(
            name: 'Bob Pending',
            email: 'bob@example.test',
            passwordHash: Hash::make('Secret456!'),
            unitRoles: ['lobby' => ['registered']],
            globalRoles: ['registered'],
        ));

        expect($alice->id)->not->toBeNull()
            ->and($alice->profileImage)->toBe('alice.png')
            ->and($alice->isEmailVerified())->toBeTrue()
            ->and($alice->isInLobby())->toBeFalse()
            ->and($bob->isInLobby())->toBeTrue()
            ->and($repo->emailExists('alice@example.test'))->toBeTrue()
            ->and($repo->emailExists('alice@example.test', $alice->identifier()))->toBeFalse()
            ->and($repo->findByEmail('alice@example.test')?->name)->toBe('Alice Wonder');

        // Updating without passwordHash preserves the stored password hash
        $updatedAlice = $repo->upsert(new UserRecord(
            name: 'Alice Renamed',
            email: 'alice@example.test',
            passwordHash: null,
            profileImage: null,
            emailVerifiedAt: $alice->emailVerifiedAt,
            unitRoles: ['idei' => ['admin', 'member']],
            globalRoles: ['admin', 'member'],
            id: $alice->id,
        ));

        expect($updatedAlice->name)->toBe('Alice Renamed')
            ->and($updatedAlice->profileImage)->toBeNull()
            ->and($updatedAlice->passwordHash)->not->toBeNull()
            ->and(Hash::check('Secret123!', (string) $updatedAlice->passwordHash))->toBeTrue();

        // Authenticatable actor implements USIM actor interfaces across all drivers
        $actor = $repo->findAuthenticatable($alice->identifier());
        expect($actor)->toBeInstanceOf(UsimUserInterface::class)
            ->and($actor)->toBeInstanceOf(AuthorizableActorInterface::class)
            ->and($actor?->getAuthIdentifier())->not->toBeNull();

        if ($actor instanceof UsimUserActor) {
            expect($actor->getDisplayName())->toBe('Alice Renamed')
                ->and($actor->getEmail())->toBe('alice@example.test')
                ->and($actor->hasRole('admin'))->toBeTrue()
                ->and($actor->hasAnyRole(['ghost', 'member']))->toBeTrue()
                ->and($actor->hasAnyRole(['ghost']))->toBeFalse()
                ->and($actor->hasPermissionTo('admin.users_manager.access'))->toBeTrue()
                ->and($actor->hasPermissionTo('missing.perm'))->toBeFalse();
        }

        if ($driver !== 'eloquent') {
            config()->set('permission.teams', false);
            $globalSynced = $repo->upsert(new UserRecord(
                name: 'Global User',
                email: 'global@example.test',
                passwordHash: $hash,
                unitRoles: ['main' => ['member']],
                globalRoles: ['member'],
            ));
            expect($globalSynced->globalRoles)->toContain('member');
            $repo->delete($globalSynced->identifier());
            config()->set('permission.teams', true);
        }

        $filtered = $repo->all(search: 'Renamed', sortBy: 'name', sortDirection: 'asc');
        expect($filtered)->toHaveCount(1)
            ->and($filtered[0]->email)->toBe('alice@example.test');

        expect($repo->delete($bob->identifier()))->toBeTrue()
            ->and($repo->find($bob->identifier()))->toBeNull()
            ->and($repo->delete('missing-id-99999'))->toBeFalse();

        // Root users cannot be deleted in any repository driver
        $root = $repo->upsert(new UserRecord(
            name: 'Root Protected',
            email: 'root.protected@example.test',
            passwordHash: $hash,
            unitRoles: ['main' => ['root']],
            globalRoles: ['root'],
        ));
        expect($root->isRoot())->toBeTrue()
            ->and($repo->delete($root->identifier()))->toBeFalse()
            ->and($repo->find($root->identifier()))->not->toBeNull();
    } finally {
        ($ctx['cleanup'])();
    }
})->with(['memory', 'file', 'eloquent']);

it('satisfies DeviceRepositoryInterface identically across memory, file, and eloquent drivers', function (string $driver): void {
    $ctx = makeDeviceRepositoryDriver($driver);
    $repo = $ctx['repo'];

    try {
        $tv = $repo->upsert(new DeviceRecord(
            name: 'Lobby Smart TV',
            unitSlugs: ['main'],
            roles: ['smart_tv'],
            specs: ['resolution' => '4K'],
        ));

        $sensor = $repo->upsert(new DeviceRecord(
            name: 'IDEI Lab Sensor',
            unitSlugs: ['idei', 'oafa'],
            roles: ['sensor'],
            specs: ['kind' => 'temp'],
        ));

        expect($tv->isPaired())->toBeFalse()
            ->and($tv->isPublic())->toBeTrue()
            ->and($sensor->isPublic())->toBeFalse()
            ->and($repo->findByName('Lobby Smart TV')?->identifier())->toBe($tv->identifier())
            ->and($repo->first())->not->toBeNull();

        $searched = $repo->all(search: 'IDEI', sortBy: 'name', sortDirection: 'asc');
        expect($searched)->toHaveCount(1)
            ->and($searched[0]->name)->toBe('IDEI Lab Sensor')
            ->and($searched[0]->unitSlugs)->toContain('idei', 'oafa');

        // Pairing credentials lifecycle
        $paired = $repo->savePairingCredentials($tv->identifier(), '4821', 'tok-abc-123');

        expect($paired?->isPaired())->toBeTrue()
            ->and($paired?->pairingPin)->toBe('4821')
            ->and($repo->findByToken('tok-abc-123')?->name)->toBe('Lobby Smart TV');

        $actor = $repo->findAuthenticatable($tv->identifier());
        expect($actor)->toBeInstanceOf(PairableActorInterface::class)
            ->and($actor?->isPaired())->toBeTrue();

        if ($actor instanceof UsimDeviceActor) {
            expect($actor->name)->toBe('Lobby Smart TV')
                ->and($actor->hasRole('smart_tv'))->toBeTrue()
                ->and($actor->hasAnyRole(['other', 'smart_tv']))->toBeTrue()
                ->and($actor->hasAnyRole(['other']))->toBeFalse()
                ->and($actor->hasPermissionTo('missing.device.perm'))->toBeFalse();
        }

        expect($repo->clearPairingCredentials($tv->identifier()))->toBeTrue()
            ->and($repo->find($tv->identifier())?->isPaired())->toBeFalse()
            ->and($repo->findByToken('tok-abc-123'))->toBeNull();

        expect($repo->delete($sensor->identifier()))->toBeTrue()
            ->and($repo->find($sensor->identifier()))->toBeNull();
    } finally {
        ($ctx['cleanup'])();
    }
})->with(['memory', 'file', 'eloquent']);

it('initializes InteractsWithUsim fillable and casts automatically and configures User model surgically without cloning methods', function (): void {
    $user = new User;
    expect($user->getFillable())->toContain('profile_image', 'terms_accepted_at')
        ->and($user->getCasts())->toHaveKey('terms_accepted_at', 'datetime');

    $files = app(Filesystem::class);
    $tempDir = sys_get_temp_dir().'/usim_user_install_'.bin2hex(random_bytes(6));
    $files->makeDirectory($tempDir, 0755, true);

    try {
        $resolver = app(InstallContextResolver::class);
        $publisher = app(InstallStubPublisher::class);
        $manager = app(InstallAppScaffoldingManager::class);

        $context = $resolver->buildScaffoldingContext(
            stubsBasePath: $resolver->stubsPath(),
            namespaces: $resolver->resolveNamespaces(),
            userModelImport: 'App\\Models\\User',
            userModelClass: 'User',
            force: false,
        );

        // 1. Fresh default Laravel User.php gets InteractsWithUsim + interfaces without cloning methods
        $vanillaUserPath = $tempDir.'/User.php';
        $files->put($vanillaUserPath, <<<'PHP'
<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $fillable = ['name', 'email', 'password'];
}
PHP);

        config()->set('usim.repositories.users', 'eloquent');
        $manager->configureUserModel(
            context: $context,
            publishStub: static function (string $stub, string $target, bool $autoForce, array $repl) use ($publisher): void {
                $publisher->publish($stub, $target, false, $autoForce, $repl);
            },
            line: static function (string $msg): void {},
            targetUserModelPath: $vanillaUserPath,
        );

        $modified = $files->get($vanillaUserPath);
        expect($modified)->toContain('InteractsWithUsim')
            ->and($modified)->toContain('UsimUserInterface')
            ->and($modified)->toContain('AuthorizableActorInterface')
            ->and($modified)->not->toContain('function usimUnits')
            ->and($modified)->not->toContain('function globalRoles');

        // 2. Non-Eloquent 'file' driver leaves missing/existing User.php untouched
        $nonEloquentPath = $tempDir.'/UntouchedUser.php';
        config()->set('usim.repositories.users', 'file');
        $manager->configureUserModel(
            context: $context,
            publishStub: static function (): void {},
            line: static function (string $msg): void {},
            targetUserModelPath: $nonEloquentPath,
        );

        expect($files->exists($nonEloquentPath))->toBeFalse();
    } finally {
        config()->set('usim.repositories.users', 'eloquent');
        $files->deleteDirectory($tempDir);
    }
});

it('resolves modular package migrations and schema readiness selectively per repository driver', function (): void {
    $migrationsRoot = base_path('packages/idei/usim/database/migrations');

    $allFilePaths = PackageMigrationPathResolver::resolve($migrationsRoot, [
        'languages' => 'file',
        'translations' => 'file',
        'units' => 'file',
        'permissions' => 'file',
        'roles' => 'file',
        'users' => 'file',
        'devices' => 'file',
    ]);
    expect($allFilePaths)->toBe([])
        ->and(PackageMigrationPathResolver::hasAnyEloquentDriver([
            'languages' => 'file',
            'translations' => 'file',
            'units' => 'file',
            'permissions' => 'file',
            'roles' => 'file',
            'users' => 'file',
            'devices' => 'file',
        ]))->toBeFalse();

    $languagesOnlyPaths = PackageMigrationPathResolver::resolve($migrationsRoot, [
        'languages' => 'eloquent',
        'translations' => 'file',
        'units' => 'file',
        'permissions' => 'file',
        'roles' => 'file',
        'users' => 'file',
        'devices' => 'file',
    ]);
    expect($languagesOnlyPaths)->toHaveCount(2)
        ->and($languagesOnlyPaths[0])->toEndWith('/core')
        ->and($languagesOnlyPaths[1])->toEndWith('/i18n/languages');

    // InstallMigrationStatusChecker reports ready immediately when all drivers are non-Eloquent
    $previousRepos = config('usim.repositories');
    try {
        config()->set('usim.repositories', [
            'languages' => 'memory',
            'translations' => 'memory',
            'units' => 'memory',
            'permissions' => 'memory',
            'roles' => 'memory',
            'users' => 'memory',
            'devices' => 'memory',
        ]);

        $assessment = (new InstallMigrationStatusChecker)->assess();
        expect($assessment['is_ready'])->toBeTrue()
            ->and($assessment['missing_tables'])->toBe([]);

        // Eloquent mode assessment against migrated in-memory SQLite reports ready
        config()->set('usim.repositories', [
            'languages' => 'eloquent',
            'translations' => 'eloquent',
            'units' => 'eloquent',
            'permissions' => 'eloquent',
            'roles' => 'eloquent',
            'users' => 'eloquent',
            'devices' => 'eloquent',
        ]);
        $eloquentAssessment = (new InstallMigrationStatusChecker)->assess();
        expect($eloquentAssessment['is_ready'])->toBeTrue()
            ->and($eloquentAssessment['database_exists'])->toBeTrue();
    } finally {
        config()->set('usim.repositories', $previousRepos);
    }
});

it('runs sync services, UsersManager, DevicesManager, pairing, and DeviceSecurityGuard end-to-end on the file driver with zero SQL actor rows', function (): void {
    /** @var TestCase $this */
    $tempDir = sys_get_temp_dir().'/usim_e2e_file_actors_'.bin2hex(random_bytes(6));
    File::makeDirectory($tempDir.'/storage', 0755, true);
    File::makeDirectory($tempDir.'/lang/en', 0755, true);

    $previousRepos = config('usim.repositories');
    $previousFiles = config('usim.persistence.files');

    // Wipe SQL actor/access tables so we prove zero SQL writes happen in file mode
    UsimDevice::query()->delete();
    User::query()->delete();
    UsimRole::query()->delete();
    Permission::query()->delete();
    UsimUnit::query()->delete();

    try {
        config()->set('usim.repositories', [
            'languages' => 'file',
            'translations' => 'file',
            'units' => 'file',
            'permissions' => 'file',
            'roles' => 'file',
            'users' => 'file',
            'devices' => 'file',
            'options' => [
                'storage_path' => $tempDir.'/storage',
                'lang_path' => $tempDir.'/lang',
            ],
        ]);
        config()->set('usim.persistence.files', [
            'languages' => $tempDir.'/storage/languages.php',
            'translations' => $tempDir.'/storage/translations',
        ]);
        config()->set('usim.units.predefined', true);
        config()->set('usim.units.structure', [
            'main' => ['type' => 'system'],
            'lobby' => ['type' => 'system'],
            'idei' => ['type' => 'institute'],
        ]);
        $devicesConfig = [
            'kiosk-1' => [
                'name' => 'Hallway Kiosk',
                'specs' => ['screen' => 'touch'],
                'unit_roles' => ['idei' => ['smart_tv']],
            ],
        ];
        config()->set('usim.devices', $devicesConfig);

        app()->forgetScopedInstances();

        // 1. Sync roles/permissions, units, users, and devices into JSON files
        app(RoleAndPermissionSyncService::class)->sync('web');
        app(RoleRepositoryInterface::class)->upsert(new RoleRecord(name: 'smart_tv', guardName: 'device'));
        app(UnitsSyncService::class)->sync(baseLangPath: $tempDir.'/lang');

        (new SeedAccessControl)->seed([
            'first_name' => 'Root',
            'last_name' => 'FileAdmin',
            'email' => 'root.file@example.test',
            'password' => 'RootSecret123!',
            'unit' => 'main',
        ]);

        $userSyncRes = app(UsersSyncService::class)->sync();
        $deviceSyncRes = app(DeviceSyncService::class)->sync($devicesConfig);

        expect($userSyncRes->errors)->toBe([])
            ->and($deviceSyncRes->errors)->toBe([])
            ->and(app(DeviceRepositoryInterface::class)->findByName('Hallway Kiosk'))->not->toBeNull();

        // Authenticate as the POPO UsimUserActor from the file repository
        $rootRecord = app(UserRepositoryInterface::class)->findByEmail('root.file@example.test');
        expect($rootRecord)->not->toBeNull();
        $rootActor = app(UserRepositoryInterface::class)->findAuthenticatable((string) $rootRecord?->identifier());
        expect($rootActor)->not->toBeNull();
        if ($rootActor !== null) {
            Auth::login($rootActor);
        }
        UIStateManager::setActiveUnit('idei');

        // 2. UsersManager invitation + update/delete in file mode
        /** @var UsersManager $usersScreen */
        $usersScreen = Screen::make(UsersManager::class);
        $usersScreen->render();
        $usersScreen->onStartCreate();
        $usersScreen->onSaveDetail([
            'input_invitation_label' => 'File Mode Operator',
            'chk_roles' => ['member'],
        ]);

        $createdOperator = app(UserRepositoryInterface::class)->upsert(new UserRecord(
            name: 'File Created Operator',
            email: 'operator.file@example.test',
            passwordHash: bcrypt('Operator123!'),
            emailVerifiedAt: now()->toAtomString(),
            unitRoles: ['idei' => ['member']],
            globalRoles: ['member'],
        ));
        expect($createdOperator)->not->toBeNull()
            ->and($createdOperator->name)->toBe('File Created Operator');

        $usersScreen->onItemSelected(['selected' => [(string) $createdOperator->identifier()]]);
        $usersScreen->onSaveDetail([
            'input_name' => 'File Updated Operator',
            'input_email' => 'operator.file@example.test',
            'chk_roles' => ['admin'],
        ]);
        $reloadedOperator = app(UserRepositoryInterface::class)->findByEmail('operator.file@example.test');
        expect($reloadedOperator?->name)->toBe('File Created Operator')
            ->and($reloadedOperator?->allRoleNames())->toContain('admin');

        $usersScreen->onConfirmDelete();
        expect(app(UserRepositoryInterface::class)->findByEmail('operator.file@example.test'))->toBeNull();

        // 3. DevicesManager CRUD + PIN pairing + DeviceSecurityGuard token resolution in file mode
        /** @var DevicesManager $devicesScreen */
        $devicesScreen = Screen::make(DevicesManager::class);
        $devicesScreen->render();
        $devicesScreen->onStartCreate();
        $devicesScreen->onSaveDetail([
            'input_name' => 'File Display 2',
            'chk_roles' => ['smart_tv'],
            'chk_units' => ['idei'],
        ]);

        $display = app(DeviceRepositoryInterface::class)->findByName('File Display 2');
        expect($display)->not->toBeNull()
            ->and($display?->isPaired())->toBeFalse();

        $pairingManager = app(DevicePairingManager::class);
        $pinData = $pairingManager->initiate();
        $devicesScreen->onPairDevice(['input_pin' => $pinData['pin']]);

        $pairedDisplay = app(DeviceRepositoryInterface::class)->findByName('File Display 2');
        expect($pairedDisplay?->isPaired())->toBeTrue()
            ->and($pairedDisplay?->deviceToken)->not->toBeNull();

        // DeviceMasterDetailService unit filtering in file mode
        $ideiList = app(DeviceMasterDetailService::class)->list();
        expect($ideiList->count())->toBeGreaterThanOrEqual(2);

        $resolvedActor = app(DeviceSecurityGuardInterface::class)->resolveDeviceByToken((string) $pairedDisplay?->deviceToken);
        expect($resolvedActor)->toBeInstanceOf(PairableActorInterface::class)
            ->and($resolvedActor?->isPaired())->toBeTrue();

        // Unpair and delete File Display 2 so Hallway Kiosk is ->first() for AdminDevicePairingScreen
        $devicesScreen->onUnpairDevice();
        expect(app(DeviceRepositoryInterface::class)->findByName('File Display 2')?->isPaired())->toBeFalse();

        $devicesScreen->onConfirmDelete();
        expect(app(DeviceRepositoryInterface::class)->findByName('File Display 2'))->toBeNull();

        // 4. AdminDevicePairingScreen approves pairing for Hallway Kiosk via real HTTP /api/ui-event in file mode
        $pinData2 = $pairingManager->initiate();

        /** @var AdminDevicePairingScreen $pairingScreen */
        $pairingScreen = Screen::make(AdminDevicePairingScreen::class);
        $pairingScreen->render();
        $btnId = UIIdGenerator::generateFromName(AdminDevicePairingScreen::class, 'btn_submit');

        $this->postJson('/api/ui-event', [
            'component_id' => $btnId,
            'event' => 'click',
            'action' => 'approve_pairing',
            'parameters' => ['input_pin' => $pinData2['pin']],
        ])->assertOk();

        expect(app(DeviceRepositoryInterface::class)->findByName('Hallway Kiosk')?->isPaired())->toBeTrue();

        // Zero SQL rows in any Eloquent table!
        expect(User::query()->count())->toBe(0)
            ->and(UsimDevice::query()->count())->toBe(0)
            ->and(UsimRole::query()->count())->toBe(0)
            ->and(Permission::query()->count())->toBe(0)
            ->and(UsimUnit::query()->count())->toBe(0);
    } finally {
        Auth::logout();
        UIStateManager::setActiveUnit(null);
        config()->set('usim.repositories', $previousRepos);
        config()->set('usim.persistence.files', $previousFiles);
        app()->forgetScopedInstances();
        File::deleteDirectory($tempDir);
    }
});
