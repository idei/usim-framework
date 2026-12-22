<?php

use Idei\Usim\Contracts\RegisterActionInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\DTOs\RegisterData;
use Idei\Usim\DTOs\RegistrationResult;
use Idei\Usim\Persistence\Memory\InMemoryRoleRepository;
use Idei\Usim\Persistence\Memory\InMemoryUnitRepository;
use Idei\Usim\Persistence\Memory\InMemoryUserRepository;
use Idei\Usim\Screen;
use Idei\Usim\Screens\Admin\UsersManager;

it('allows UsersManager to update user roles in memory while preserving read-only identity fields', function () {
    $users = new InMemoryUserRepository;
    $units = new InMemoryUnitRepository;
    $roles = new InMemoryRoleRepository;

    $units->upsert(new UnitRecord(slug: 'main', type: 'system', id: 1));
    $roles->upsert(new RoleRecord(name: 'member', guardName: 'web', id: 1));
    $roles->upsert(new RoleRecord(name: 'editor', guardName: 'web', id: 2));
    $saved = $users->upsert(new UserRecord(
        name: 'John Doe',
        email: 'john@example.com',
        unitRoles: ['main' => ['member']],
        globalRoles: ['member'],
    ));

    app()->instance(UserRepositoryInterface::class, $users);
    app()->instance(UnitRepositoryInterface::class, $units);
    app()->instance(RoleRepositoryInterface::class, $roles);

    /** @var UsersManager $screen */
    $screen = Screen::make(UsersManager::class);
    $screen->render();

    $screen->onItemSelected(['selected' => [$saved->identifier()]]);
    $screen->getUiChanges()->reset();

    $screen->onSaveDetail([
        'input_name' => 'Jane Doe',
        'input_email' => 'john@example.com',
        'chk_roles' => ['editor'],
    ]);

    $changes = $screen->getUiChanges()->all();
    expect($changes)->toHaveKey('toast');
    expect($changes['toast']['type'])->toBe('success');
    $updated = $users->find($saved->identifier());
    expect($updated?->name)->toBe('John Doe')
        ->and($updated?->allRoleNames())->toBe(['editor']);
});

it('allows UsersManager to delete a user in memory via InMemoryUserRepository', function () {
    $users = new InMemoryUserRepository;
    $units = new InMemoryUnitRepository;
    $roles = new InMemoryRoleRepository;

    $units->upsert(new UnitRecord(slug: 'main', type: 'system', id: 1));
    $roles->upsert(new RoleRecord(name: 'member', guardName: 'web', id: 1));
    $saved = $users->upsert(new UserRecord(
        name: 'John Doe',
        email: 'john@example.com',
        unitRoles: ['main' => ['member']],
        globalRoles: ['member'],
    ));

    app()->instance(UserRepositoryInterface::class, $users);
    app()->instance(UnitRepositoryInterface::class, $units);
    app()->instance(RoleRepositoryInterface::class, $roles);

    /** @var UsersManager $screen */
    $screen = Screen::make(UsersManager::class);
    $screen->render();

    $screen->onItemSelected(['selected' => [$saved->identifier()]]);
    $screen->getUiChanges()->reset();

    $screen->onConfirmDelete();

    $changes = $screen->getUiChanges()->all();
    expect($changes)->toHaveKey('toast');
    expect($changes['toast']['type'])->toBe('success');
    expect($users->find($saved->identifier()))->toBeNull();
});

it('allows UsersManager to generate an invitation code in memory', function () {
    config(['usim.invitations.enabled' => true]);
    /** @var UsersManager $screen */
    $screen = Screen::make(UsersManager::class);
    $screen->render();

    $screen->onStartCreate();
    $screen->onSaveDetail([
        'input_invitation_label' => 'New Invited Member',
        'chk_roles' => ['member'],
    ]);

    $changes = $screen->getUiChanges()->all();

    expect($changes)->toHaveKey('toast');
    expect($changes['toast']['type'])->toBe('success');
});
