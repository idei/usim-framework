<?php

use App\Models\User;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Admin\RoleDetailDTO;
use Idei\Usim\DTOs\Admin\UserDetailDTO;
use Idei\Usim\Events\UserPermissionsChanged;
use Idei\Usim\Events\UsimTopicChanged;
use Idei\Usim\Listeners\HandleUserPermissionsChanged;
use Idei\Usim\Mail\UserPermissionsChangedMail;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Screens\Admin\RolesManager;
use Idei\Usim\Screens\Debug\LogViewerDialog;
use Idei\Usim\Screens\SidebarMenu;
use Idei\Usim\Screens\StatusBar;
use Idei\Usim\Services\Admin\RoleMasterDetailService;
use Idei\Usim\Services\Admin\UserMasterDetailService;
use Idei\Usim\Services\Units\UnitRoleManagementService;
use Idei\Usim\Services\Units\UnitWorkspaceService;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Idei\Usim\Support\UIIdGenerator;
use Idei\Usim\Support\UIStateManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

it('dispatches realtime notice and email when a user roles change in UserMasterDetailService, and skips no-op saves', function (): void {
    /** @var TestCase $this */
    Mail::fake();
    Event::fake([UsimTopicChanged::class]);
    config()->set('usim.broadcasting.enabled', true);
    config()->set('usim.notifications.permissions_changed.realtime', true);
    config()->set('usim.notifications.permissions_changed.email', true);

    app(RoleAndPermissionSyncService::class)->sync();
    $root = $this->createRootUser();
    $member = User::factory()->create(['email' => 'notify.member@example.test', 'name' => 'Notify Member']);
    $mainUnit = UsimUnit::firstOrCreate(['slug' => 'main']);
    setPermissionsTeamId($mainUnit->id);
    $member->assignRole('user');
    setPermissionsTeamId(null);
    $member->usimUnits()->syncWithoutDetaching([$mainUnit->id]);
    $this->actingAs($root);

    $service = app(UserMasterDetailService::class);
    $mainUnit = UsimUnit::where('slug', 'main')->firstOrFail();

    // No-op save with same roles should not send email or broadcast
    $initial = $service->findDetail($member->id);
    expect($initial)->not->toBeNull();
    $service->updateWithResult($member->id, new UserDetailDTO(
        id: $member->id,
        name: $member->name,
        email: $member->email,
        roles: $initial->roles,
        activeUnitId: $mainUnit->id,
        activeUnitSlug: 'main',
    ));

    Mail::assertNothingSent();
    Event::assertNotDispatched(UsimTopicChanged::class);

    // Promote user to admin -> cache notice + broadcast + email
    $service->updateWithResult($member->id, new UserDetailDTO(
        id: $member->id,
        name: $member->name,
        email: $member->email,
        roles: ['admin', 'user'],
        activeUnitId: $mainUnit->id,
        activeUnitSlug: 'main',
    ));

    $notice = Cache::get(HandleUserPermissionsChanged::noticeCacheKey($member->id));
    expect($notice)->toBeArray()
        ->and($notice['added_roles'] ?? [])->toContain('admin');

    $expectedTopic = HandleUserPermissionsChanged::topicForUser($member->id);
    Event::assertDispatched(UsimTopicChanged::class, static fn (UsimTopicChanged $e): bool => $e->topic === $expectedTopic);

    Mail::assertSent(UserPermissionsChangedMail::class, static function (UserPermissionsChangedMail $mail) use ($member): bool {
        return $mail->hasTo($member->email)
            && in_array('admin', $mail->event->addedRoles, true);
    });
});

it('notifies all non-root users holding a role when its permissions change in RoleMasterDetailService', function (): void {
    /** @var TestCase $this */
    Mail::fake();
    Event::fake([UsimTopicChanged::class]);
    config()->set('usim.broadcasting.enabled', true);

    app(RoleAndPermissionSyncService::class)->sync();
    $root = $this->createRootUser();
    $alice = User::factory()->create(['email' => 'alice.role@example.test', 'name' => 'Alice Role']);
    $bob = User::factory()->create(['email' => 'bob.role@example.test', 'name' => 'Bob Role']);

    $mainUnit = UsimUnit::firstOrCreate(['slug' => 'main']);
    $alice->usimUnits()->syncWithoutDetaching([$mainUnit->id]);
    $bob->usimUnits()->syncWithoutDetaching([$mainUnit->id]);
    $customRole = UsimRole::createWithHome('ops_notify_role', 'home', 40, 'web');
    $debugPerm = Permission::findOrCreate('debug', 'web');

    setPermissionsTeamId($mainUnit->id);
    $alice->syncRoles(['ops_notify_role']);
    $bob->syncRoles(['user']);
    setPermissionsTeamId(null);

    $this->actingAs($root);

    $roleService = app(RoleMasterDetailService::class);
    $roleService->updateWithResult($customRole->id, new RoleDetailDTO(
        id: $customRole->id,
        name: $customRole->name,
        displayName: 'Ops Notify Role',
        description: '',
        guardName: 'web',
        homeScreen: 'home',
        priority: 40,
        permissionIds: [$debugPerm->id],
    ));

    // Only Alice (not Bob, not Root) should be notified
    Event::assertDispatched(UsimTopicChanged::class, static fn (UsimTopicChanged $e): bool => $e->topic === HandleUserPermissionsChanged::topicForUser($alice->id));
    Event::assertNotDispatched(UsimTopicChanged::class, static fn (UsimTopicChanged $e): bool => $e->topic === HandleUserPermissionsChanged::topicForUser($bob->id));
    Event::assertNotDispatched(UsimTopicChanged::class, static fn (UsimTopicChanged $e): bool => $e->topic === HandleUserPermissionsChanged::topicForUser($root->id));

    Mail::assertSent(UserPermissionsChangedMail::class, 1);
    Mail::assertSent(UserPermissionsChangedMail::class, static function (UserPermissionsChangedMail $mail) use ($alice): bool {
        return $mail->hasTo($alice->email)
            && $mail->event->roleName === 'ops_notify_role'
            && in_array('debug', $mail->event->addedPermissions, true);
    });
});

it('notifies affected unit members on direct add, role update, removal, custom role update, and custom role deletion', function (): void {
    /** @var TestCase $this */
    Mail::fake();
    config()->set('usim.units.enabled', true);
    config()->set('usim.units.self_managed.enabled', true);
    config()->set('usim.units.self_managed.membership_policy', 'direct');
    config()->set('usim.units.self_managed.min_members', 1);
    config()->set('usim.units.self_managed.allow_custom_roles', true);
    config()->set('usim.units.self_managed.assignable_permissions', ['custom.unit.view', 'custom.unit.edit']);

    app(RoleAndPermissionSyncService::class)->sync();
    Permission::findOrCreate('custom.unit.view', 'web');
    Permission::findOrCreate('custom.unit.edit', 'web');

    $owner = User::factory()->create(['email' => 'owner.unit@example.test', 'name' => 'Unit Owner']);
    $member = User::factory()->create(['email' => 'member.unit@example.test', 'name' => 'Unit Member']);
    $userRepo = app(UserRepositoryInterface::class);
    $ownerRecord = $userRepo->find($owner->id);
    expect($ownerRecord)->not->toBeNull();

    $workspace = app(UnitWorkspaceService::class);
    $roleMgmt = app(UnitRoleManagementService::class);

    $created = $workspace->createUnit($ownerRecord, 'Notify Unit', 'Desc', 'users', []);
    expect($created->ok)->toBeTrue();
    $slug = (string) $created->unit?->slug;
    $ownerRecord = $userRepo->find($owner->id);
    expect($ownerRecord)->not->toBeNull();

    // 1. Direct add
    expect($workspace->addOrInviteMember($ownerRecord, $slug, $member->id, ['member'])->ok)->toBeTrue();
    // 2. Save new custom role, then update its permissions
    expect($roleMgmt->saveCustomRole($ownerRecord, $slug, 'reviewer', ['custom.unit.view'])->ok)->toBeTrue();
    expect($workspace->updateMemberRoles($ownerRecord, $slug, $member->id, ['reviewer'])->ok)->toBeTrue();
    expect($roleMgmt->saveCustomRole($ownerRecord, $slug, 'reviewer', ['custom.unit.view', 'custom.unit.edit'])->ok)->toBeTrue();
    // 3. Delete custom role
    expect($roleMgmt->deleteCustomRole($ownerRecord, $slug, 'reviewer')->ok)->toBeTrue();
    // 4. Remove member
    expect($workspace->removeMember($ownerRecord, $slug, $member->id)->ok)->toBeTrue();

    Mail::assertSent(UserPermissionsChangedMail::class, 5);
    Mail::assertSent(UserPermissionsChangedMail::class, static fn (UserPermissionsChangedMail $m): bool => $m->event->reason === 'unit_member_added' && $m->hasTo($member->email));
    Mail::assertSent(UserPermissionsChangedMail::class, static fn (UserPermissionsChangedMail $m): bool => $m->event->reason === 'unit_member_roles_updated' && $m->hasTo($member->email));
    Mail::assertSent(UserPermissionsChangedMail::class, static fn (UserPermissionsChangedMail $m): bool => $m->event->reason === 'unit_role_permissions_updated' && $m->hasTo($member->email));
    Mail::assertSent(UserPermissionsChangedMail::class, static fn (UserPermissionsChangedMail $m): bool => $m->event->reason === 'unit_role_deleted' && $m->hasTo($member->email));
    Mail::assertSent(UserPermissionsChangedMail::class, static fn (UserPermissionsChangedMail $m): bool => $m->event->reason === 'unit_member_removed' && $m->hasTo($member->email));
});

it('authorizes user-scoped permission channels exclusively for the matching user', function (): void {
    /** @var TestCase $this */
    UsimTopicChanged::registerDefaultChannel();
    $alice = User::factory()->create(['email' => 'alice.chan@example.test', 'name' => 'Alice Chan']);
    $bob = User::factory()->create(['email' => 'bob.chan@example.test', 'name' => 'Bob Chan']);

    $aliceChannel = 'private-'.UsimTopicChanged::channelNameFor(HandleUserPermissionsChanged::topicForUser($alice->id));

    $this->actingAs($alice)
        ->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $aliceChannel,
        ])
        ->assertOk();

    $this->actingAs($bob)
        ->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $aliceChannel,
        ])
        ->assertForbidden();
});

it('updates StatusBar debug buttons, closes unauthorized modals, redirects away from revoked screens, and updates SidebarMenu live', function (): void {
    /** @var TestCase $this */
    Mail::fake();
    app(RoleAndPermissionSyncService::class)->sync();

    $root = $this->createRootUser();
    $user = User::factory()->create(['email' => 'live.sync@example.test', 'name' => 'Live Sync']);
    $mainUnit = UsimUnit::firstOrCreate(['slug' => 'main']);
    $user->usimUnits()->syncWithoutDetaching([$mainUnit->id]);

    $roleRepo = app(RoleRepositoryInterface::class);
    $debugPerm = Permission::findOrCreate('debug', 'web');
    $rolesPerm = Permission::findOrCreate('admin.roles_manager.access', 'web');
    $customRole = UsimRole::createWithHome('live_sync_role', 'home', 30, 'web');

    setPermissionsTeamId($mainUnit->id);
    $user->syncRoles(['live_sync_role']);
    setPermissionsTeamId(null);

    // 1. Grant debug + roles_manager access while user is logged in
    $this->actingAs($user->fresh());
    $statusUi = uiScenario($this, StatusBar::class, ['reset' => true]);
    $statusUi->component('btn_debug_logs')->expect('visible')->toBeFalse();
    $statusUi->component('btn_debug_client_sim')->expect('visible')->toBeFalse();
    $statusUi->component('tmr_permissions_sync')->expect('enabled')->toBeTrue();
    $statusUi->component('tmr_permissions_sync')->expect('topics')->toBe([HandleUserPermissionsChanged::topicForUser($user->id)]);

    $this->actingAs($root);
    app(RoleMasterDetailService::class)->updateWithResult($customRole->id, new RoleDetailDTO(
        id: $customRole->id,
        name: $customRole->name,
        displayName: 'Live Sync Role',
        description: '',
        guardName: 'web',
        homeScreen: 'home',
        priority: 30,
        permissionIds: [$debugPerm->id, $rolesPerm->id],
    ));

    // User receives live sync event -> debug buttons appear + info toast
    $this->actingAs($user->fresh());
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $syncGrant = $statusUi->action('tmr_permissions_sync', 'permissions_sync', []);
    $syncGrant->assertOk();
    $statusUi->component('btn_debug_logs')->expect('visible')->toBeTrue();
    $statusUi->component('btn_debug_client_sim')->expect('visible')->toBeTrue();
    expect($syncGrant->json('toast.type'))->toBe('info');

    // Focus with same version is a fast no-op (no toast)
    $focusNoop = $statusUi->action('tmr_permissions_sync', 'permissions_sync', ['source' => 'focus']);
    $focusNoop->assertOk();
    expect($focusNoop->json('toast'))->toBeNull();

    // 2. Revoke debug + roles_manager while user has RolesManager open and LogViewerDialog modal open
    $this->actingAs($root);
    $roleRepo->syncPermissions($customRole->id, [], 'web');
    $revokedNotice = [
        'version' => 'revoked-v2',
        'reason' => 'role_permissions_updated',
        'role_name' => 'live_sync_role',
    ];
    Cache::put(HandleUserPermissionsChanged::noticeCacheKey($user->id), $revokedNotice, now()->addMinutes(10));

    $this->actingAs($user->fresh());
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    // Simulate client currently viewing RolesManager with LogViewerDialog open
    $clientId = (string) session()->get(UIStateManager::CLIENT_ID_COOKIE);
    UIStateManager::setClientCurrentScreen(RolesManager::getRoutePath(), RolesManager::class, $clientId);
    UIStateManager::storeClientActiveModal(LogViewerDialog::class, null, null, [], null, $clientId);

    $revokeRes = $statusUi->action('tmr_permissions_sync', 'permissions_sync', []);
    $revokeRes->assertOk();

    $statusUi->component('btn_debug_logs')->expect('visible')->toBeFalse();
    $statusUi->component('btn_debug_client_sim')->expect('visible')->toBeFalse();
    expect($revokeRes->json('debug_client_context.mode'))->toBe('clear')
        ->and($revokeRes->json('action'))->toBe('close_modal')
        ->and($revokeRes->json('toast.type'))->toBe('warning')
        ->and($revokeRes->json('navigate.url'))->not->toBeNull();

    // SidebarMenu also updates NavTree cleanly on permissions_updated
    $sidebarScreen = \Idei\Usim\Screen::make(SidebarMenu::class);
    $sidebarScreen->render();
    $sidebarScreen->onPermissionsUpdated(['user_id' => $user->id, 'version' => 'revoked-v2']);
    $navId = UIIdGenerator::generateFromName(SidebarMenu::class, 'main_menu');
    $navItemsJson = json_encode($sidebarScreen->getUiChanges()->all()[$navId]['items'] ?? []);
    expect($navItemsJson)->not->toContain('RolesManager');
});
