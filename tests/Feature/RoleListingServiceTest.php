<?php

use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Models\UsimRole;
use Spatie\Permission\Models\Permission;

it('returns all permission IDs associated with a role by id, string id and name via RoleRepositoryInterface', function () {
    $role = UsimRole::createWithHome('test_perm_role', 'test_home', 20);

    $perm1 = Permission::findOrCreate('perm_role_test_1');
    $perm2 = Permission::findOrCreate('perm_role_test_2');
    $perm3 = Permission::findOrCreate('perm_role_test_3');

    $role->syncPermissions([$perm1, $perm3]);

    $repo = app(RoleRepositoryInterface::class);
    $expectedIds = [(int) $perm1->id, (int) $perm3->id];
    sort($expectedIds);

    $byIntId = $repo->find((int) $role->id);
    $intPerms = $byIntId !== null ? $byIntId->permissionIds : [];
    sort($intPerms);
    expect($intPerms)->toBe($expectedIds);

    $byStringId = $repo->find((string) $role->id);
    $stringPerms = $byStringId !== null ? $byStringId->permissionIds : [];
    sort($stringPerms);
    expect($stringPerms)->toBe($expectedIds);

    $byName = $repo->findByName('test_perm_role');
    $namePerms = $byName !== null ? $byName->permissionIds : [];
    sort($namePerms);
    expect($namePerms)->toBe($expectedIds);

    expect($repo->find(999999))->toBeNull();
    expect($repo->findByName('non_existent_role_xyz'))->toBeNull();

    $emptyRole = UsimRole::createWithHome('empty_perm_role', 'empty_home', 30);
    expect($repo->find((int) $emptyRole->id)?->permissionIds)->toBe([]);
});

it('syncs permissions for a role by IDs and names via RoleRepositoryInterface', function () {
    $role = UsimRole::createWithHome('test_toggle_role', 'test_home', 10);
    $perm = Permission::findOrCreate('perm_toggle_test');

    $repo = app(RoleRepositoryInterface::class);

    expect($repo->find((int) $role->id)?->permissionIds)->not->toContain($perm->id);

    $afterAttach = $repo->syncPermissions((int) $role->id, [(int) $perm->id]);
    expect($afterAttach?->permissionIds)->toContain($perm->id);

    $afterDetach = $repo->syncPermissions('test_toggle_role', []);
    expect($afterDetach?->permissionIds)->not->toContain($perm->id);

    $afterByName = $repo->syncPermissions('test_toggle_role', ['perm_toggle_test']);
    expect($afterByName?->permissionIds)->toContain($perm->id);

    expect($repo->syncPermissions(999999, [(int) $perm->id]))->toBeNull();
});
