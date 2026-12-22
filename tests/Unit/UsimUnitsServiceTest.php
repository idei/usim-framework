<?php

use App\Models\User;
use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Services\Units\RepositoryUnitContextResolver;

beforeEach(function () {
    $this->useFullPackageUsimConfig();
});

it('returns empty array when user has no units or roles', function () {
    $user = User::factory()->create();
    $resolver = app(RepositoryUnitContextResolver::class);

    $result = $resolver->userUnitsWithRoles($user);

    expect($result)->toBe([]);
});

it('returns units with empty role list when user has membership but no roles assigned', function () {
    $user = User::factory()->create();
    $unit = UsimUnit::firstOrCreate(['slug' => 'sales']);
    $user->usimUnits()->sync([$unit->id]);

    $resolver = app(UnitContextResolverInterface::class);
    $result = $resolver->userUnitsWithRoles($user);

    expect($result)->toHaveKey('sales');
    expect($result['sales'])->toBe([]);
});

it('returns units with their assigned roles for the user', function () {
    $user = User::factory()->create();
    $unitA = UsimUnit::firstOrCreate(['slug' => 'hq']);
    $unitB = UsimUnit::firstOrCreate(['slug' => 'branch']);

    $user->usimUnits()->sync([$unitA->id, $unitB->id]);

    $roleAdmin = UsimRole::findOrCreate('admin', 'web');
    $roleEditor = UsimRole::findOrCreate('editor', 'web');
    $roleViewer = UsimRole::findOrCreate('viewer', 'web');

    // Assign roles in unitA
    setPermissionsTeamId($unitA->id);
    $user->assignRole($roleAdmin, $roleEditor);

    // Assign roles in unitB
    setPermissionsTeamId($unitB->id);
    $user->assignRole($roleViewer);

    $resolver = app(RepositoryUnitContextResolver::class);
    $result = $resolver->userUnitsWithRoles($user);

    expect($result)->toHaveKeys(['hq', 'branch']);
    expect($result['hq'])->toContain('admin', 'editor');
    expect($result['hq'])->not->toContain('viewer');
    expect($result['branch'])->toBe(['viewer']);
});

it('resolves available non-system units for root and non-root users', function () {
    UsimUnit::firstOrCreate(['slug' => 'main'], ['type' => 'system']);
    $hq = UsimUnit::firstOrCreate(['slug' => 'hq'], ['type' => 'department']);
    UsimUnit::firstOrCreate(['slug' => 'branch'], ['type' => 'department']);

    $regularUser = User::factory()->create();
    $regularUser->usimUnits()->sync([$hq->id]);

    $resolver = app(RepositoryUnitContextResolver::class);
    $regularUnits = array_map(static fn ($u) => $u->slug, $resolver->availableOperationalUnits($regularUser));

    expect($regularUnits)->toBe(['hq']);
});
