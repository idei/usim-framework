<?php

declare(strict_types=1);

use App\Models\User;
use Idei\Usim\Contracts\AuthorizableActorInterface;
use Idei\Usim\Contracts\Repositories\PermissionRepositoryInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\ScreenAuthorizerInterface;
use Idei\Usim\DTOs\Admin\RoleDetailDTO;
use Idei\Usim\DTOs\Admin\UnitDetailDTO;
use Idei\Usim\DTOs\Persistence\PermissionRecord;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Persistence\Eloquent\EloquentPermissionRepository;
use Idei\Usim\Persistence\Eloquent\EloquentRoleRepository;
use Idei\Usim\Persistence\Eloquent\EloquentUnitRepository;
use Idei\Usim\Persistence\File\PhpFilePermissionRepository;
use Idei\Usim\Persistence\File\PhpFileRoleRepository;
use Idei\Usim\Persistence\File\PhpFileUnitRepository;
use Idei\Usim\Persistence\Memory\InMemoryPermissionRepository;
use Idei\Usim\Persistence\Memory\InMemoryRoleRepository;
use Idei\Usim\Persistence\Memory\InMemoryUnitRepository;
use Idei\Usim\Screens\Admin\RolesManager;
use Idei\Usim\Screens\Admin\UnitsManager;
use Idei\Usim\Services\Admin\PermissionItemListService;
use Idei\Usim\Services\Admin\RoleMasterDetailService;
use Idei\Usim\Services\Admin\UnitMasterDetailService;
use Idei\Usim\Services\Units\UnitsSyncService;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Idei\Usim\Support\ScreenDiscoveryService;
use Idei\Usim\Support\ScreenRootRegistry;
use Idei\Usim\Support\SpatieScreenAuthorizer;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Instantiate an isolated (UnitRepositoryInterface, PermissionRepositoryInterface, RoleRepositoryInterface) triple.
 *
 * @return array{0: UnitRepositoryInterface, 1: PermissionRepositoryInterface, 2: RoleRepositoryInterface, 3: ?string}
 */
function buildAccessControlDriverTriple(string $driver): array
{
    if ($driver === 'memory') {
        $unitRepo = new InMemoryUnitRepository;
        $permRepo = new InMemoryPermissionRepository;
        $roleRepo = new InMemoryRoleRepository($permRepo);

        return [$unitRepo, $permRepo, $roleRepo, null];
    }

    if ($driver === 'file') {
        $tempDir = sys_get_temp_dir().'/usim_acl_file_driver_'.uniqid();
        File::makeDirectory($tempDir, 0755, true);
        $unitRepo = new PhpFileUnitRepository($tempDir, seedFromConfigWhenMissing: false);
        $permRepo = new PhpFilePermissionRepository($tempDir, seedFromConfigWhenMissing: false);
        $roleRepo = new PhpFileRoleRepository($permRepo, $tempDir, seedFromConfigWhenMissing: false);

        return [$unitRepo, $permRepo, $roleRepo, $tempDir];
    }

    UsimUnit::query()->delete();
    UsimRole::query()->delete();
    Permission::query()->delete();

    return [
        new EloquentUnitRepository,
        new EloquentPermissionRepository,
        new EloquentRoleRepository,
        null,
    ];
}

function makeNonEloquentRootActor(): Authenticatable&AuthorizableActorInterface
{
    return new class implements Authenticatable, AuthorizableActorInterface
    {
        public string $name = 'Popo Root';

        public string $email = 'popo-root@example.test';

        public function getAuthIdentifierName(): string
        {
            return 'id';
        }

        public function getAuthIdentifier(): mixed
        {
            return 'popo-root';
        }

        public function getAuthPasswordName(): string
        {
            return 'password';
        }

        public function getAuthPassword(): string
        {
            return '';
        }

        public function getRememberToken(): ?string
        {
            return null;
        }

        public function setRememberToken($value): void {}

        public function getRememberTokenName(): string
        {
            return 'remember_token';
        }

        public function isRoot(): bool
        {
            return true;
        }

        public function hasPermissionTo(string $permission): bool
        {
            return true;
        }

        public function hasRole(string|array $roles): bool
        {
            return true;
        }

        public function hasAnyRole(string|array $roles): bool
        {
            return true;
        }
    };
}

beforeEach(function () {
    $this->useFullPackageUsimConfig();
});

it('satisfies the UnitRepositoryInterface contract identically across memory, file, and eloquent drivers', function (string $driver): void {
    [$unitRepo, , , $tempDir] = buildAccessControlDriverTriple($driver);

    try {
        expect(fn () => $unitRepo->upsert(new UnitRecord(slug: '   ')))
            ->toThrow(InvalidArgumentException::class);

        expect($unitRepo->hasOperationalUnits())->toBeFalse()
            ->and($unitRepo->firstOperational())->toBeNull()
            ->and($unitRepo->findBySlug(''))->toBeNull()
            ->and($unitRepo->findById(''))->toBeNull()
            ->and($unitRepo->findBySlugs([]))->toBe([]);

        $main = $unitRepo->upsert(new UnitRecord(slug: 'main', type: 'system'));
        $hq = $unitRepo->upsert(new UnitRecord(slug: 'hq', type: 'headquarters'));
        $eng = $unitRepo->upsert(new UnitRecord(slug: 'engineering', type: 'department', parentSlug: 'hq'));
        $selfParent = $unitRepo->upsert(new UnitRecord(slug: 'qa', type: 'team', parentSlug: 'qa'));

        expect($main->isSystem())->toBeTrue()
            ->and($main->isOperational())->toBeFalse()
            ->and($hq->isOperational())->toBeTrue()
            ->and($eng->parentSlug)->toBe('hq')
            ->and($selfParent->parentSlug)->toBeNull()
            ->and($unitRepo->hasOperationalUnits())->toBeTrue()
            ->and($unitRepo->firstOperational()?->slug)->toBe('hq')
            ->and($unitRepo->all(operationalOnly: false))->toHaveCount(4)
            ->and($unitRepo->all(operationalOnly: true))->toHaveCount(3)
            ->and($unitRepo->findById($hq->identifier())?->slug)->toBe('hq')
            ->and(array_keys($unitRepo->findBySlugs(['hq', 'missing', 'engineering'])))->toBe(['hq', 'engineering']);

        // Deleting parent ('hq') detaches child ('engineering') instead of cascading deletion
        expect($unitRepo->delete('missing'))->toBeFalse()
            ->and($unitRepo->delete('hq'))->toBeTrue()
            ->and($unitRepo->findBySlug('hq'))->toBeNull()
            ->and($unitRepo->findBySlug('engineering')?->parentSlug)->toBeNull();

        // Re-link 'qa' under 'engineering' and prune obsolete units keeping only 'main' & 'qa'
        $unitRepo->upsert(new UnitRecord(slug: 'qa', type: 'team', parentSlug: 'engineering'));
        expect($unitRepo->findBySlug('qa')?->parentSlug)->toBe('engineering');

        $deleted = $unitRepo->deleteNotInSlugs(['main', 'qa']);
        expect($deleted)->toBe(1)
            ->and($unitRepo->findBySlug('engineering'))->toBeNull()
            ->and($unitRepo->findBySlug('qa')?->parentSlug)->toBeNull();
    } finally {
        if ($tempDir !== null && File::exists($tempDir)) {
            File::deleteDirectory($tempDir);
        }
    }
})->with(['memory', 'file', 'eloquent']);

it('satisfies PermissionRepositoryInterface and RoleRepositoryInterface contracts identically across memory, file, and eloquent drivers', function (string $driver): void {
    [, $permRepo, $roleRepo, $tempDir] = buildAccessControlDriverTriple($driver);

    try {
        expect(fn () => $permRepo->upsert(new PermissionRecord(name: '   ')))
            ->toThrow(InvalidArgumentException::class)
            ->and(fn () => $roleRepo->upsert(new RoleRecord(name: '   ')))
            ->toThrow(InvalidArgumentException::class);

        $firstEnsure = $permRepo->ensure('users.view', 'web');
        $secondEnsure = $permRepo->ensure('users.view', 'web');
        $editPerm = $permRepo->upsert(new PermissionRecord(name: 'users.edit', guardName: 'web'));
        $devicePerm = $permRepo->upsert(new PermissionRecord(name: 'kiosk.open', guardName: 'device'));

        expect($firstEnsure['created'])->toBeTrue()
            ->and($secondEnsure['created'])->toBeFalse()
            ->and($permRepo->all())->toHaveCount(3)
            ->and($permRepo->all('web'))->toHaveCount(2)
            ->and($permRepo->all('device'))->toHaveCount(1)
            ->and($permRepo->find($editPerm->identifier())?->name)->toBe('users.edit')
            ->and($permRepo->find('web:users.view')?->name)->toBe('users.view');

        // Create roles with different priorities and verify sorting (priority asc, then name asc)
        $editor = $roleRepo->upsert(new RoleRecord(
            name: 'editor',
            guardName: 'web',
            homeScreen: 'App\\UI\\Screens\\Home',
            priority: 20,
            permissionNames: ['users.view'],
        ));
        $admin = $roleRepo->upsert(new RoleRecord(
            name: 'admin',
            guardName: 'web',
            homeScreen: 'Idei\\Usim\\Screens\\Admin\\RolesManager',
            priority: 5,
        ));
        $kiosk = $roleRepo->upsert(new RoleRecord(
            name: 'kiosk',
            guardName: 'device',
            homeScreen: 'kiosk',
            priority: 10,
        ));

        expect(array_map(static fn (RoleRecord $r): string => $r->name, $roleRepo->all()))
            ->toBe(['admin', 'kiosk', 'editor'])
            ->and(array_map(static fn (RoleRecord $r): string => $r->name, $roleRepo->all('web')))
            ->toBe(['admin', 'editor'])
            ->and($editor->permissionNames)->toBe(['users.view'])
            ->and($editor->formattedHomeScreen())->toBe('Home')
            ->and($admin->formattedHomeScreen())->toBe('Admin\\RolesManager');

        // Updating role metadata preserves existing permissions
        $updatedEditor = $roleRepo->upsert(new RoleRecord(
            name: 'editor',
            guardName: 'web',
            homeScreen: 'dashboard',
            priority: 15,
        ));
        expect($updatedEditor->priority)->toBe(15)
            ->and($updatedEditor->homeScreen)->toBe('dashboard')
            ->and($updatedEditor->permissionNames)->toBe(['users.view']);

        // Syncing permissions scopes strictly to the role's guard ('web' ignores 'device' permissions)
        $synced = $roleRepo->syncPermissions(
            $editor->identifier(),
            [$firstEnsure['record']->identifier(), $editPerm->identifier(), $devicePerm->identifier()],
            'web'
        );
        expect($synced?->permissionNames)->toBe(['users.edit', 'users.view']);

        // Deleting a permission cascades cleanly out of assigned roles
        expect($permRepo->delete($editPerm->identifier(), 'web'))->toBeTrue()
            ->and($permRepo->delete('missing.perm', 'web'))->toBeFalse()
            ->and($roleRepo->find($editor->identifier())?->permissionNames)->toBe(['users.view']);

        // Delete role
        expect($roleRepo->delete($kiosk->identifier(), 'device'))->toBeTrue()
            ->and($roleRepo->delete('missing_role', 'web'))->toBeFalse()
            ->and($roleRepo->findByName('kiosk', 'device'))->toBeNull();
    } finally {
        if ($tempDir !== null && File::exists($tempDir)) {
            File::deleteDirectory($tempDir);
        }
    }
})->with(['memory', 'file', 'eloquent']);

it('runs sync services, RolesManager, and UnitsManager end-to-end on the file driver with zero Eloquent rows', function (): void {
    /** @var TestCase $this */
    $tempDir = sys_get_temp_dir().'/usim_acl_full_file_mode_'.uniqid();
    $tempLangDir = sys_get_temp_dir().'/usim_acl_lang_'.uniqid();
    File::makeDirectory($tempDir, 0755, true);
    File::makeDirectory($tempLangDir, 0755, true);

    try {
        UsimUnit::query()->delete();
        UsimRole::query()->delete();
        Permission::query()->delete();

        config([
            'permission.teams' => true,
            'usim.units.predefined' => true,
            'usim.repositories.units' => 'file',
            'usim.repositories.permissions' => 'file',
            'usim.repositories.roles' => 'file',
            'usim.repositories.options.storage_path' => $tempDir,
            'usim.units.structure' => [
                'main' => ['type' => 'system'],
                'lobby' => ['type' => 'system'],
                'hq' => [
                    'type' => 'headquarters',
                    'default_translations' => ['en' => ['display_name' => 'Headquarters']],
                ],
                'rnd' => ['type' => 'department', 'parent' => 'hq'],
            ],
        ]);

        app()->forgetScopedInstances();

        // 1. Sync units and roles/permissions into JSON manifests without touching SQL tables
        $unitSync = app(UnitsSyncService::class)->sync(baseLangPath: $tempLangDir);
        $roleSync = app(RoleAndPermissionSyncService::class)->sync();

        expect($unitSync->isSuccess())->toBeTrue()
            ->and($unitSync->upsertedCount)->toBe(4)
            ->and($roleSync->rolesUpdated)->toBeGreaterThanOrEqual(1)
            ->and(File::exists($tempDir.'/usim_units.json'))->toBeTrue()
            ->and(File::exists($tempDir.'/usim_permissions.json'))->toBeTrue()
            ->and(File::exists($tempDir.'/usim_roles.json'))->toBeTrue()
            ->and(UsimUnit::query()->count())->toBe(0)
            ->and(UsimRole::query()->count())->toBe(0)
            ->and(Permission::query()->count())->toBe(0);

        // 2. Prune orphaned '.access' permissions via ScreenDiscoveryService on file driver
        /** @var PermissionRepositoryInterface $permRepo */
        $permRepo = app(PermissionRepositoryInterface::class);
        $permRepo->ensure('legacy.obsolete_screen.access', 'web');
        $pruned = app(ScreenDiscoveryService::class)->pruneOrphanedPermissions(['home.access']);
        expect($pruned)->toBeGreaterThanOrEqual(1)
            ->and($permRepo->findByName('legacy.obsolete_screen.access', 'web'))->toBeNull();

        // 3. Verify SpatieScreenAuthorizer resolves file-backed unit slugs with a pure POPO actor
        $actor = makeNonEloquentRootActor();
        $authorizer = new SpatieScreenAuthorizer(app(UnitRepositoryInterface::class));
        expect($authorizer->can($actor, 'admin.roles_manager.access', 'hq'))->toBeTrue()
            ->and($authorizer->hasRole($actor, 'root', 'hq'))->toBeTrue();

        // Authenticate a Sanctum-capable user with a zero-SQL ScreenAuthorizerInterface
        $sanctumUser = User::factory()->create();
        $this->actingAs($sanctumUser, 'web');
        app()->instance(ScreenAuthorizerInterface::class, new class implements ScreenAuthorizerInterface
        {
            public function can(?object $actor, string $permission, mixed $unit = null): bool
            {
                return $actor !== null;
            }

            public function hasRole(?object $actor, string|array $roles, mixed $unit = null): bool
            {
                return $actor !== null;
            }
        });

        // 4. Drive RolesManager UI on the file driver
        $rolesUi = uiScenario($this, RolesManager::class, ['reset' => true]);
        $rolesUi->action('lst_items', 'item_selected', [
            'selected' => ['web:admin'],
        ])->assertOk();

        $rolesUi->action('lst_permissions', 'permissions_selected', [
            'selected' => ['web:admin.users_manager.access'],
        ])->assertOk();

        $rolesUi->action('btn_save', 'save_detail', [
            'lst_permissions' => ['web:admin.users_manager.access'],
        ])->assertOk();

        /** @var RoleRepositoryInterface $roleRepo */
        $roleRepo = app(RoleRepositoryInterface::class);
        expect($roleRepo->findByName('admin', 'web')?->permissionNames)->toBe(['admin.users_manager.access']);
        $rolesUi->assertNoIssues();

        // 5. Drive UnitsManager UI on the file driver (create, edit, validation, delete)
        $unitsUi = uiScenario($this, UnitsManager::class, ['reset' => true]);
        $unitsUi->action('btn_new', 'start_create', [])->assertOk();

        // Invalid slug validation error
        $unitsUi->action('btn_save', 'save_detail', [
            'input_slug' => '!',
        ])->assertOk();
        expect($unitsUi->component('input_slug')->data()['error'] ?? null)->not->toBeNull();

        // Valid creation under parent 'hq'
        $unitsUi->action('btn_save', 'save_detail', [
            'input_slug' => 'ops_team',
            'input_type' => 'team',
            'sel_parent' => 'hq',
        ])->assertOk();

        /** @var UnitRepositoryInterface $unitRepo */
        $unitRepo = app(UnitRepositoryInterface::class);
        expect($unitRepo->findBySlug('ops_team')?->parentSlug)->toBe('hq');

        // Edit type and clear parent
        $unitsUi->action('btn_save', 'save_detail', [
            'input_type' => 'division',
            'sel_parent' => '',
        ])->assertOk();
        expect($unitRepo->findBySlug('ops_team')?->type)->toBe('division')
            ->and($unitRepo->findBySlug('ops_team')?->parentSlug)->toBeNull();

        // Delete created unit
        $unitsUi->action('btn_delete', 'request_delete', [])->assertOk();
        $unitsUi->action('btn_confirm', 'confirm_delete', [])->assertOk();
        expect($unitRepo->findBySlug('ops_team'))->toBeNull()
            ->and(UsimUnit::query()->count())->toBe(0)
            ->and(UsimRole::query()->count())->toBe(0)
            ->and(Permission::query()->count())->toBe(0);

        $unitsUi->assertNoIssues();
    } finally {
        if (File::exists($tempDir)) {
            File::deleteDirectory($tempDir);
        }
        if (File::exists($tempLangDir)) {
            File::deleteDirectory($tempLangDir);
        }
    }
});

it('validates RoleMasterDetailService, PermissionItemListService, and UnitMasterDetailService edge cases in memory', function (): void {
    $permRepo = new InMemoryPermissionRepository([
        new PermissionRecord(name: 'alpha.read', guardName: 'web'),
        new PermissionRecord(name: 'beta.write', guardName: 'web'),
        new PermissionRecord(name: 'sensor.ping', guardName: 'device'),
    ]);
    $roleRepo = new InMemoryRoleRepository($permRepo, [
        new RoleRecord(name: 'root', guardName: 'web', priority: 1),
    ]);
    $unitRepo = new InMemoryUnitRepository([
        new UnitRecord(slug: 'main', type: 'system'),
        new UnitRecord(slug: 'corp', type: 'organization'),
        new UnitRecord(slug: 'eng', type: 'department', parentSlug: 'corp'),
    ]);

    $permList = new PermissionItemListService($permRepo);
    expect($permList->list('', ['guard_name' => 'web']))->toHaveCount(2)
        ->and($permList->list('sensor', ['guard_name' => 'device']))->toHaveCount(1);

    $roleService = new RoleMasterDetailService($roleRepo);
    expect(fn () => $roleService->createDetail(new stdClass))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $roleService->updateDetail('web:root', new stdClass))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $roleService->createDetail(new RoleDetailDTO(id: null, name: '!', displayName: '')))->toThrow(RuntimeException::class)
        ->and(fn () => $roleService->createDetail(new RoleDetailDTO(id: null, name: 'root', displayName: 'Root')))->toThrow(RuntimeException::class)
        ->and($roleService->deleteDetail('web:root'))->toBeFalse();

    $auditor = $roleService->createDetail(new RoleDetailDTO(
        id: null,
        name: 'auditor',
        displayName: 'Auditor',
        guardName: 'web',
        homeScreen: 'audit',
        priority: 25,
        permissionIds: ['web:alpha.read'],
    ));
    expect($auditor->permissionIds)->toBe(['web:alpha.read'])
        ->and($roleService->list('auditor'))->toHaveCount(1)
        ->and($roleService->deleteDetail('web:auditor'))->toBeTrue();

    $unitService = new UnitMasterDetailService($unitRepo);
    expect(fn () => $unitService->createDetail(new stdClass))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $unitService->updateDetail('corp', new stdClass))->toThrow(InvalidArgumentException::class)
        ->and($unitService->deleteDetail('main'))->toBeFalse();

    // Prevent hierarchy cycle: 'corp' cannot become a child of its own child 'eng'
    $cycleAttempt = $unitService->updateWithResult('corp', new UnitDetailDTO(
        id: 'corp',
        slug: 'corp',
        type: 'organization',
        parentSlug: 'eng',
    ));
    expect($cycleAttempt->isSuccess())->toBeFalse()
        ->and($cycleAttempt->errors)->toHaveKey('parent');

    // System unit cannot be assigned as parent
    $systemParentAttempt = $unitService->createWithResult(new UnitDetailDTO(
        id: null,
        slug: 'sub_unit',
        type: 'team',
        parentSlug: 'main',
    ));
    expect($systemParentAttempt->isSuccess())->toBeFalse()
        ->and($systemParentAttempt->errors)->toHaveKey('parent');

    expect(ScreenRootRegistry::resolveScreenClass('admin/roles-manager'))->toBe(RolesManager::class)
        ->and(ScreenRootRegistry::resolveScreenClass('admin/units-manager'))->toBe(UnitsManager::class);
});
