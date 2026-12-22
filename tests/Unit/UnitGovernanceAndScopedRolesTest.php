<?php

declare(strict_types=1);

use App\Models\User;
use Idei\Usim\Contracts\Repositories\PermissionRepositoryInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitInvitationRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\DTOs\Persistence\UnitInvitationRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Persistence\Eloquent\EloquentPermissionRepository;
use Idei\Usim\Persistence\Eloquent\EloquentRoleRepository;
use Idei\Usim\Persistence\Eloquent\EloquentUnitInvitationRepository;
use Idei\Usim\Persistence\Eloquent\EloquentUnitRepository;
use Idei\Usim\Persistence\Eloquent\EloquentUserRepository;
use Idei\Usim\Persistence\File\PhpFilePermissionRepository;
use Idei\Usim\Persistence\File\PhpFileRoleRepository;
use Idei\Usim\Persistence\File\PhpFileUnitInvitationRepository;
use Idei\Usim\Persistence\File\PhpFileUnitRepository;
use Idei\Usim\Persistence\File\PhpFileUserRepository;
use Idei\Usim\Persistence\Memory\InMemoryPermissionRepository;
use Idei\Usim\Persistence\Memory\InMemoryRoleRepository;
use Idei\Usim\Persistence\Memory\InMemoryUnitInvitationRepository;
use Idei\Usim\Persistence\Memory\InMemoryUnitRepository;
use Idei\Usim\Persistence\Memory\InMemoryUserRepository;
use Idei\Usim\Services\Units\UnitGovernancePolicy;
use Idei\Usim\Services\Units\UnitInvitationService;
use Idei\Usim\Services\Units\UnitRoleManagementService;
use Idei\Usim\Services\Units\UnitsSyncService;
use Idei\Usim\Services\Units\UnitWorkspaceService;
use Idei\Usim\Support\Config\SelfManagedUnitsConfig;
use Idei\Usim\Support\SpatieScreenAuthorizer;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * @return array{
 *     units: UnitRepositoryInterface,
 *     users: UserRepositoryInterface,
 *     roles: RoleRepositoryInterface,
 *     permissions: PermissionRepositoryInterface,
 *     invitations: UnitInvitationRepositoryInterface
 * }
 */
function makeGovernanceStack(string $driver, string $tempDir): array
{
    if ($driver === 'eloquent') {
        return [
            'units' => new EloquentUnitRepository,
            'users' => new EloquentUserRepository,
            'roles' => new EloquentRoleRepository,
            'permissions' => new EloquentPermissionRepository,
            'invitations' => new EloquentUnitInvitationRepository,
        ];
    }

    if ($driver === 'file') {
        $permissions = new PhpFilePermissionRepository($tempDir);
        $roles = new PhpFileRoleRepository($permissions, $tempDir);

        return [
            'units' => new PhpFileUnitRepository($tempDir),
            'users' => new PhpFileUserRepository($roles, $tempDir),
            'roles' => $roles,
            'permissions' => $permissions,
            'invitations' => new PhpFileUnitInvitationRepository($tempDir),
        ];
    }

    $permissions = new InMemoryPermissionRepository;
    $roles = new InMemoryRoleRepository($permissions);

    return [
        'units' => new InMemoryUnitRepository,
        'users' => new InMemoryUserRepository($roles),
        'roles' => $roles,
        'permissions' => $permissions,
        'invitations' => new InMemoryUnitInvitationRepository,
    ];
}

beforeEach(function () {
    config(['usim.units.enabled' => true]);
});

it('preserves user-created units while pruning obsolete predefined units during sync across all 3 drivers', function (string $driver) {
    $tempDir = sys_get_temp_dir().'/usim_unit_sync_preserve_'.uniqid();
    $tempLang = sys_get_temp_dir().'/usim_unit_sync_lang_'.uniqid();
    File::ensureDirectoryExists($tempDir);
    File::ensureDirectoryExists($tempLang);

    try {
        config([
            'permission.teams' => true,
            'usim.units.predefined' => false,
            'usim.units.registration_mode' => 'direct',
            'usim.units.default_unit' => 'general',
            'usim.units.self_managed.enabled' => true,
        ]);

        $stack = makeGovernanceStack($driver, $tempDir);
        $units = $stack['units'];

        $units->upsert(new UnitRecord(slug: 'obsolete-predefined', type: 'department', isPredefined: true));
        $units->upsert(new UnitRecord(
            slug: 'mesa-entradas',
            type: 'unit',
            name: 'Mesa de Entradas',
            icon: 'inbox',
            createdBy: 42,
            isPredefined: false,
        ));

        $sync = new UnitsSyncService($units);
        $result = $sync->sync(baseLangPath: $tempLang);

        expect($result->isSuccess())->toBeTrue()
            ->and($result->deletedCount)->toBe(1)
            ->and($units->findBySlug('obsolete-predefined'))->toBeNull()
            ->and($units->findBySlug('main'))->not->toBeNull()
            ->and($units->findBySlug('general'))->not->toBeNull()
            ->and($units->findBySlug('mesa-entradas'))->not->toBeNull()
            ->and($units->findBySlug('mesa-entradas')?->icon)->toBe('inbox')
            ->and($units->findBySlug('mesa-entradas')?->isPredefined)->toBeFalse();
    } finally {
        File::deleteDirectory($tempDir);
        File::deleteDirectory($tempLang);
    }
})->with(['eloquent', 'file', 'memory']);

it('isolates unit-scoped roles by unit without collisions and hides them from global role lists across all 3 drivers', function (string $driver) {
    $tempDir = sys_get_temp_dir().'/usim_scoped_roles_'.uniqid();
    File::ensureDirectoryExists($tempDir);

    try {
        config(['permission.teams' => true]);
        $stack = makeGovernanceStack($driver, $tempDir);

        $unitA = $stack['units']->upsert(new UnitRecord(slug: 'mesa-entradas', type: 'unit', name: 'Mesa de Entradas', createdBy: 1, isPredefined: false));
        $unitB = $stack['units']->upsert(new UnitRecord(slug: 'contable', type: 'unit', name: 'Contable', createdBy: 2, isPredefined: false));

        $stack['permissions']->ensure('demo.intake', 'web');
        $stack['permissions']->ensure('demo.audit', 'web');

        $stack['roles']->upsert(new RoleRecord(name: 'member', guardName: 'web'));
        $stack['roles']->upsert(new RoleRecord(
            name: 'revisor',
            guardName: 'web',
            permissionNames: ['demo.intake'],
            unitId: $unitA->id,
            unitSlug: $unitA->slug,
        ));
        $stack['roles']->upsert(new RoleRecord(
            name: 'revisor',
            guardName: 'web',
            permissionNames: ['demo.audit'],
            unitId: $unitB->id,
            unitSlug: $unitB->slug,
        ));

        // Global roles MUST NOT include unit-scoped roles
        $globalNames = array_map(static fn (RoleRecord $r): string => $r->name, $stack['roles']->all('web'));
        expect($globalNames)->toContain('member')
            ->and($globalNames)->not->toContain('revisor')
            ->and($stack['roles']->findByName('revisor', 'web'))->toBeNull();

        // Each unit resolves its own distinct 'revisor' permissions cleanly
        $roleA = $stack['roles']->findByNameForUnit('revisor', $unitA->slug, 'web');
        $roleB = $stack['roles']->findByNameForUnit('revisor', $unitB->slug, 'web');
        expect($roleA)->not->toBeNull()
            ->and($roleA?->permissionNames)->toBe(['demo.intake'])
            ->and($roleB)->not->toBeNull()
            ->and($roleB?->permissionNames)->toBe(['demo.audit']);

        // Only custom roles of unitA appear in allForUnit(..., includeGlobal: false)
        $unitACustom = $stack['roles']->allForUnit($unitA->slug, 'web', includeGlobal: false);
        expect($unitACustom)->toHaveCount(1)
            ->and($unitACustom[0]->name)->toBe('revisor')
            ->and($unitACustom[0]->permissionNames)->toBe(['demo.intake']);
    } finally {
        File::deleteDirectory($tempDir);
    }
})->with(['eloquent', 'file', 'memory']);

it('enforces deny-by-default assignable_permissions allowlist in UnitGovernancePolicy', function () {
    $policy = new UnitGovernancePolicy;

    $denyAll = new SelfManagedUnitsConfig(enabled: true, assignablePermissions: []);
    expect($policy->isPermissionAssignable('home.access', $denyAll))->toBeFalse()
        ->and($policy->isPermissionAssignable('demo.intake', $denyAll))->toBeFalse();

    $allowlist = new SelfManagedUnitsConfig(
        enabled: true,
        assignablePermissions: ['home.access', 'demo.*'],
    );
    expect($policy->isPermissionAssignable('home.access', $allowlist))->toBeTrue()
        ->and($policy->isPermissionAssignable('demo.intake', $allowlist))->toBeTrue()
        ->and($policy->isPermissionAssignable('demo.reports.view', $allowlist))->toBeTrue()
        ->and($policy->isPermissionAssignable('admin.users.access', $allowlist))->toBeFalse()
        ->and($policy->isPermissionAssignable('manage.roles', $allowlist))->toBeFalse()
        ->and($policy->filterAssignablePermissions(['home.access', 'demo.a', 'admin.users.access', 'manage.roles'], $allowlist))
        ->toBe(['demo.a', 'home.access']);
});

it('satisfies UnitInvitationRepositoryInterface contract identically across all 3 drivers', function (string $driver) {
    $tempDir = sys_get_temp_dir().'/usim_unit_inv_repo_'.uniqid();
    File::ensureDirectoryExists($tempDir);

    try {
        $stack = makeGovernanceStack($driver, $tempDir);
        $invRepo = $stack['invitations'];

        $created = $invRepo->create(new UnitInvitationRecord(
            unitSlug: 'mesa-entradas',
            inviteeUserId: 101,
            roles: ['member', 'revisor'],
            expiresAt: now()->addDays(7)->toIso8601String(),
            inviterUserId: 100,
            status: UnitInvitationRecord::STATUS_PENDING,
        ));

        expect($created->id)->not->toBeNull()
            ->and($invRepo->find($created->id ?? 0)?->roles)->toBe(['member', 'revisor'])
            ->and($invRepo->findActivePending('mesa-entradas', 101))->not->toBeNull()
            ->and($invRepo->listPendingForUser(101))->toHaveCount(1)
            ->and($invRepo->listPendingForUnit('mesa-entradas'))->toHaveCount(1);

        $accepted = $invRepo->updateStatus($created->id ?? 0, UnitInvitationRecord::STATUS_ACCEPTED, now()->toIso8601String());
        expect($accepted?->status)->toBe(UnitInvitationRecord::STATUS_ACCEPTED)
            ->and($invRepo->listPendingForUser(101))->toBe([])
            ->and($invRepo->findActivePending('mesa-entradas', 101))->toBeNull();

        $invRepo->create(new UnitInvitationRecord(
            unitSlug: 'mesa-entradas',
            inviteeUserId: 102,
            roles: ['member'],
            expiresAt: now()->addDays(7)->toIso8601String(),
            inviterUserId: 100,
            status: UnitInvitationRecord::STATUS_PENDING,
        ));
        expect($invRepo->deleteForUnit('mesa-entradas'))->toBeGreaterThanOrEqual(2);
    } finally {
        File::deleteDirectory($tempDir);
    }
})->with(['eloquent', 'file', 'memory']);

it('enforces min_members, invitation workflow, custom roles, isolation, and automatic earliest-joined admin succession across all 3 drivers', function (string $driver) {
    $tempDir = sys_get_temp_dir().'/usim_unit_gov_flow_'.uniqid();
    File::ensureDirectoryExists($tempDir);

    try {
        config([
            'permission.teams' => true,
            'usim.units.predefined' => false,
            'usim.units.registration_mode' => 'direct',
            'usim.units.default_unit' => 'general',
            'usim.units.default_direct_role' => 'member',
            'usim.units.self_managed' => [
                'enabled' => true,
                'min_members' => 2,
                'membership_policy' => 'invitation',
                'allow_admin_delegation' => true,
                'allow_custom_roles' => true,
                'assignable_permissions' => ['home.access', 'demo.*'],
                'default_admin_role' => 'admin',
                'default_member_role' => 'member',
                'default_icon' => 'users',
                'invitation_ttl_days' => 14,
            ],
        ]);

        $stack = makeGovernanceStack($driver, $tempDir);
        $stack['units']->upsert(new UnitRecord(slug: 'main', type: 'system', isPredefined: true));
        $stack['units']->upsert(new UnitRecord(slug: 'general', type: 'department', icon: 'globe', isPredefined: true));
        $stack['roles']->upsert(new RoleRecord(name: 'admin', guardName: 'web'));
        $stack['roles']->upsert(new RoleRecord(name: 'member', guardName: 'web'));
        $stack['permissions']->ensure('home.access', 'web');
        $stack['permissions']->ensure('demo.intake', 'web');
        $stack['permissions']->ensure('admin.users.access', 'web');

        $policy = new UnitGovernancePolicy;
        $roleManager = new UnitRoleManagementService($stack['units'], $stack['roles'], $stack['permissions'], $stack['users'], $policy);
        $invService = new UnitInvitationService($stack['invitations'], $stack['units'], $stack['users'], $stack['roles'], $policy);
        $workspace = new UnitWorkspaceService($stack['units'], $stack['users'], $stack['roles'], $stack['invitations'], $invService, $policy);

        $alice = $stack['users']->upsert(new UserRecord(name: 'Alice', email: 'alice@example.test', passwordHash: bcrypt('pw'), unitRoles: ['general' => ['member']], username: 'alice'));
        $bob = $stack['users']->upsert(new UserRecord(name: 'Bob', email: 'bob@example.test', passwordHash: bcrypt('pw'), unitRoles: ['general' => ['member']], username: 'bob'));
        $carol = $stack['users']->upsert(new UserRecord(name: 'Carol', email: 'carol@example.test', passwordHash: bcrypt('pw'), unitRoles: ['general' => ['member']], username: 'carol'));
        $outsider = $stack['users']->upsert(new UserRecord(name: 'Outsider', email: 'outsider@example.test', passwordHash: bcrypt('pw'), unitRoles: ['general' => ['member']], username: 'outsider'));

        // 1. Fails when min_members = 2 is not satisfied (0 initial targets)
        $tooSmall = $workspace->createUnit($alice, 'Solo Group', null, 'inbox', []);
        expect($tooSmall->ok)->toBeFalse();

        // 2. Succeeds with 1 initial invited member -> starts Pending (1/2) until Bob accepts
        $created = $workspace->createUnit($alice, 'Mesa de Entradas', 'Derivación documental', 'inbox', [
            ['user_id' => $bob->identifier(), 'roles' => ['member']],
        ]);
        expect($created->ok)->toBeTrue()
            ->and($created->unit)->not->toBeNull()
            ->and($created->unit?->icon)->toBe('inbox');

        $unitSlug = (string) $created->unit?->slug;
        $summaryPending = $workspace->findUnitSummary($stack['users']->find($alice->identifier()) ?? $alice, $unitSlug);
        expect($summaryPending)->not->toBeNull()
            ->and($summaryPending?->isPendingActivation())->toBeTrue()
            ->and($summaryPending?->activeMemberCount)->toBe(1)
            ->and($summaryPending?->pendingInvitationCount)->toBe(1);

        // 3. Bob accepts invitation -> unit becomes Active (2/2)
        $bobIncoming = $invService->listIncomingForUser($bob->identifier());
        expect($bobIncoming)->toHaveCount(1);
        $acceptRes = $invService->accept($bob, $bobIncoming[0]->id);
        expect($acceptRes->ok)->toBeTrue();

        $summaryActive = $workspace->findUnitSummary($stack['users']->find($alice->identifier()) ?? $alice, $unitSlug);
        expect($summaryActive?->isPendingActivation())->toBeFalse()
            ->and($summaryActive?->activeMemberCount)->toBe(2);

        // 4. Custom unit-scoped role creation rejects admin.* escalation and accepts demo.intake
        $aliceFresh = $stack['users']->find($alice->identifier()) ?? $alice;
        $escalated = $roleManager->saveCustomRole($aliceFresh, $unitSlug, 'derivador', ['admin.users.access']);
        expect($escalated->ok)->toBeFalse();

        $customOk = $roleManager->saveCustomRole($aliceFresh, $unitSlug, 'derivador', ['demo.intake', 'home.access']);
        expect($customOk->ok)->toBeTrue();

        // Outsider cannot manage roles or invite into Alice's unit (strict isolation)
        expect($roleManager->saveCustomRole($outsider, $unitSlug, 'rogue', ['home.access'])->ok)->toBeFalse();
        expect($workspace->addOrInviteMember($outsider, $unitSlug, $carol->identifier(), ['member'])->ok)->toBeFalse();

        // 5. Invite Carol later (she joins AFTER Bob -> Bob must be earliest successor)
        $inviteCarol = $workspace->addOrInviteMember($aliceFresh, $unitSlug, $carol->identifier(), ['member', 'derivador']);
        expect($inviteCarol->ok)->toBeTrue();
        $carolIncoming = $invService->listIncomingForUser($carol->identifier());
        expect($carolIncoming)->toHaveCount(1);
        expect($invService->accept($carol, $carolIncoming[0]->id)->ok)->toBeTrue();

        // Verify Carol received multi-roles ['member', 'derivador']
        $carolFresh = $stack['users']->find($carol->identifier());
        expect($carolFresh?->rolesForUnit($unitSlug))->toContain('member', 'derivador');

        // 6. Alice (creator & sole admin) leaves -> Bob (earliest-joined) is automatically promoted to admin!
        $aliceLeave = $workspace->leaveUnit($aliceFresh, $unitSlug);
        expect($aliceLeave->ok)->toBeTrue()
            ->and($aliceLeave->promotedAdminUserId)->toBe($bob->identifier());

        $bobAfter = $stack['users']->find($bob->identifier());
        $carolAfter = $stack['users']->find($carol->identifier());
        expect($bobAfter?->rolesForUnit($unitSlug))->toContain('admin')
            ->and($carolAfter?->rolesForUnit($unitSlug))->not->toContain('admin');

        // 7. Voluntary exit never traps non-admin: Carol leaves a 2-person unit -> unit reverts to Pending (1/2)
        $carolLeave = $workspace->leaveUnit($carolAfter ?? $carol, $unitSlug);
        expect($carolLeave->ok)->toBeTrue();
        $summaryReverted = $workspace->findUnitSummary($bobAfter ?? $bob, $unitSlug);
        expect($summaryReverted?->activeMemberCount)->toBe(1)
            ->and($summaryReverted?->isPendingActivation())->toBeTrue();

        // 8. Last remaining member (Bob) leaves -> unit is dissolved cleanly
        $bobLeave = $workspace->leaveUnit($bobAfter ?? $bob, $unitSlug);
        expect($bobLeave->ok)->toBeTrue()
            ->and($bobLeave->dissolved)->toBeTrue()
            ->and($stack['units']->findBySlug($unitSlug))->toBeNull();
    } finally {
        File::deleteDirectory($tempDir);
    }
})->with(['eloquent', 'file', 'memory']);

it('evaluates unit-scoped custom role permissions independently per unit via SpatieScreenAuthorizer', function () {
    config([
        'permission.teams' => true,
        'usim.units.self_managed.enabled' => true,
        'usim.units.self_managed.allow_custom_roles' => true,
        'usim.units.self_managed.assignable_permissions' => ['demo.*'],
    ]);

    setPermissionsTeamId(null);
    Permission::findOrCreate('demo.intake', 'web');
    Permission::findOrCreate('demo.audit', 'web');
    Role::findOrCreate('admin', 'web');
    Role::findOrCreate('member', 'web');

    $unitA = UsimUnit::create(['slug' => 'mesa-entradas', 'name' => 'Mesa de Entradas', 'type' => 'unit', 'is_predefined' => false, 'created_by' => 1]);
    $unitB = UsimUnit::create(['slug' => 'contable', 'name' => 'Contable', 'type' => 'unit', 'is_predefined' => false, 'created_by' => 1]);

    $rolesRepo = app(RoleRepositoryInterface::class);
    $rolesRepo->upsert(new RoleRecord(name: 'revisor', guardName: 'web', permissionNames: ['demo.intake'], unitId: $unitA->id, unitSlug: $unitA->slug));
    $rolesRepo->upsert(new RoleRecord(name: 'revisor', guardName: 'web', permissionNames: ['demo.audit'], unitId: $unitB->id, unitSlug: $unitB->slug));

    $user = User::factory()->create(['name' => 'Multi Unit User', 'username' => 'multi_unit_u']);
    $usersRepo = app(UserRepositoryInterface::class);
    $userRecord = $usersRepo->find($user->id);
    expect($userRecord)->not->toBeNull();

    $usersRepo->upsert(new UserRecord(
        name: $userRecord->name,
        email: $userRecord->email,
        passwordHash: $userRecord->passwordHash,
        emailVerifiedAt: $userRecord->emailVerifiedAt,
        unitRoles: [
            'mesa-entradas' => ['revisor'],
            'contable' => ['revisor'],
        ],
        id: $userRecord->id,
        username: $userRecord->username,
    ));

    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $freshUser = $user->fresh();
    expect($freshUser)->not->toBeNull();

    $authorizer = new SpatieScreenAuthorizer;
    expect($authorizer->can($freshUser, 'demo.intake', 'mesa-entradas'))->toBeTrue()
        ->and($authorizer->can($freshUser, 'demo.audit', 'mesa-entradas'))->toBeFalse()
        ->and($authorizer->can($freshUser, 'demo.audit', 'contable'))->toBeTrue()
        ->and($authorizer->can($freshUser, 'demo.intake', 'contable'))->toBeFalse();
});
