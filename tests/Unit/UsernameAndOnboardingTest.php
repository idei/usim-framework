<?php

declare(strict_types=1);

use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UserDirectoryEntry;
use Idei\Usim\DTOs\Persistence\UserInvitationRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Persistence\Eloquent\EloquentUserRepository;
use Idei\Usim\Persistence\File\PhpFilePermissionRepository;
use Idei\Usim\Persistence\File\PhpFileRoleRepository;
use Idei\Usim\Persistence\File\PhpFileUserRepository;
use Idei\Usim\Persistence\Memory\InMemoryUserRepository;
use Idei\Usim\Services\Auth\RegistrationOnboardingResolver;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Idei\Usim\Support\Config\UsernameConfig;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;

function makeUserDriver(string $driver, string $tempDir): UserRepositoryInterface
{
    if ($driver === 'eloquent') {
        return new EloquentUserRepository;
    }

    if ($driver === 'file') {
        $perms = new PhpFilePermissionRepository($tempDir);
        $roles = new PhpFileRoleRepository($perms, $tempDir);

        return new PhpFileUserRepository($roles, $tempDir);
    }

    return new InMemoryUserRepository;
}

it('normalizes and validates usernames according to UsernameConfig policy', function () {
    $config = new UsernameConfig(
        enabled: true,
        required: true,
        allowLogin: true,
        minLength: 3,
        maxLength: 20,
        pattern: '/^[a-z0-9._-]+$/',
    );

    expect(UsernameNormalizer::normalize('  @Maria.Lopez  '))->toBe('maria.lopez')
        ->and(UsernameNormalizer::normalize(''))->toBeNull()
        ->and(UsernameNormalizer::normalize(null))->toBeNull()
        ->and(UsernameNormalizer::formatHandle('maria.lopez'))->toBe('@maria.lopez')
        ->and(UsernameNormalizer::formatHandle('@maria.lopez'))->toBe('@maria.lopez')
        ->and(UsernameNormalizer::validate('maria.lopez', $config))->toBeNull()
        ->and(UsernameNormalizer::validate('', $config))->not->toBeNull()
        ->and(UsernameNormalizer::validate('ab', $config))->not->toBeNull()
        ->and(UsernameNormalizer::validate('bad handle!', $config))->not->toBeNull()
        ->and(UsernameNormalizer::validate('root', $config, allowReserved: false))->not->toBeNull()
        ->and(UsernameNormalizer::validate('root', $config, allowReserved: true))->toBeNull();

    $optionalConfig = new UsernameConfig(enabled: true, required: false);
    expect(UsernameNormalizer::validate('', $optionalConfig))->toBeNull()
        ->and(UsernameNormalizer::validate(null, $optionalConfig))->toBeNull();
});

it('supports orthogonal username lookup, privacy-safe directory search, and chronological unit members across all 3 drivers', function (string $driver) {
    $tempDir = sys_get_temp_dir().'/usim_user_driver_test_'.uniqid();
    File::ensureDirectoryExists($tempDir);

    try {
        config(['permission.teams' => true]);
        if ($driver === 'eloquent') {
            setPermissionsTeamId(null);
            Role::findOrCreate('root', 'web');
            Role::findOrCreate('admin', 'web');
            Role::findOrCreate('member', 'web');
            UsimUnit::firstOrCreate(['slug' => 'main'], ['type' => 'system', 'is_predefined' => true]);
            UsimUnit::firstOrCreate(['slug' => 'mesa-entradas'], ['type' => 'unit', 'is_predefined' => false]);
        }

        $repo = makeUserDriver($driver, $tempDir);

        $repo->upsert(new UserRecord(
            name: 'System Root',
            email: 'root.dir@example.test',
            passwordHash: bcrypt('secret'),
            unitRoles: ['main' => ['root']],
            globalRoles: ['root'],
            username: 'root',
        ));

        $ana = $repo->upsert(new UserRecord(
            name: 'Ana Garcia',
            email: 'ana.secret@example.test',
            passwordHash: bcrypt('secret'),
            unitRoles: ['mesa-entradas' => ['admin']],
            username: 'ana.garcia',
            unitJoinedAt: ['mesa-entradas' => '2026-01-01T10:00:00+00:00'],
        ));

        $repo->upsert(new UserRecord(
            name: 'Bruno Diaz',
            email: 'bruno.secret@example.test',
            passwordHash: bcrypt('secret'),
            unitRoles: ['mesa-entradas' => ['member']],
            username: 'bruno_d',
            unitJoinedAt: ['mesa-entradas' => '2026-01-02T10:00:00+00:00'],
        ));

        // 1. Lookup by username & unified identifier (email or @username)
        expect($repo->findByUsername('@ANA.GARCIA')?->email)->toBe('ana.secret@example.test')
            ->and($repo->findByIdentifier('@bruno_d')?->name)->toBe('Bruno Diaz')
            ->and($repo->findByIdentifier('ana.secret@example.test')?->username)->toBe('ana.garcia')
            ->and($repo->usernameExists('ana.garcia'))->toBeTrue()
            ->and($repo->usernameExists('ana.garcia', ignoreId: $ana->identifier()))->toBeFalse();

        // 2. Privacy-safe directory search: never leaks emails, excludes root & excluded IDs
        $matches = $repo->searchDirectory('a', excludeIds: [$ana->identifier()], limit: 10);
        expect($matches)->not->toBeEmpty();
        foreach ($matches as $entry) {
            expect($entry)->toBeInstanceOf(UserDirectoryEntry::class)
                ->and($entry->username)->not->toBe('root')
                ->and($entry->id)->not->toBe($ana->identifier());
            expect(property_exists($entry, 'email'))->toBeFalse();
        }

        // Verify root never appears even when searched directly
        expect($repo->searchDirectory('root'))->toBe([]);
        expect($repo->searchDirectory('bruno'))->toHaveCount(1)
            ->and($repo->searchDirectory('bruno')[0]->username)->toBe('bruno_d');

        // 3. Chronological members of unit
        $members = $repo->membersOfUnit('mesa-entradas');
        expect($members)->toHaveCount(2)
            ->and($members[0]->user->username)->toBe('ana.garcia')
            ->and($members[0]->roles)->toBe(['admin'])
            ->and($members[1]->user->username)->toBe('bruno_d')
            ->and($members[1]->roles)->toBe(['member']);

        // 4. Orthogonal username works identically when permission.teams = false
        config(['permission.teams' => false]);
        expect($repo->findByIdentifier('@ana.garcia')?->name)->toBe('Ana Garcia')
            ->and($repo->usernameExists('bruno_d'))->toBeTrue();
    } finally {
        File::deleteDirectory($tempDir);
    }
})->with(['eloquent', 'file', 'memory']);

it('resolves onboarding targets cleanly for lobby, direct, invitation, and teams-disabled modes', function () {
    // 1. Direct mode
    config([
        'permission.teams' => true,
        'usim.units.registration_mode' => 'direct',
        'usim.units.default_unit' => 'general',
        'usim.units.default_direct_role' => 'member',
    ]);
    expect(RegistrationOnboardingResolver::resolveForSelfRegistration())->toBe([
        'unit' => 'general',
        'roles' => ['member'],
    ]);

    // 2. Lobby mode
    config([
        'permission.teams' => true,
        'usim.units.registration_mode' => 'lobby',
        'usim.default_registering_role' => 'registered',
    ]);
    expect(RegistrationOnboardingResolver::resolveForSelfRegistration())->toBe([
        'unit' => 'lobby',
        'roles' => ['registered'],
    ]);

    // 3. Explicit pre-registration invitation takes precedence over both modes
    $invite = new UserInvitationRecord(
        code: 'INV-TEST',
        roles: ['editor'],
        unitSlug: 'editorial',
        expiresAt: now()->addDays(7)->toIso8601String(),
    );
    expect(RegistrationOnboardingResolver::resolveForSelfRegistration($invite))->toBe([
        'unit' => 'editorial',
        'roles' => ['editor'],
    ]);

    // 4. Direct role resolution remains consistent regardless of teams flag (RepositoryRegisterAction skips unit attachment when teams=false)
    config([
        'permission.teams' => false,
        'usim.units.registration_mode' => 'direct',
        'usim.units.default_unit' => 'general',
        'usim.units.default_direct_role' => 'member',
    ]);
    expect(RegistrationOnboardingResolver::resolveForSelfRegistration())->toBe([
        'unit' => 'general',
        'roles' => ['member'],
    ]);
});
