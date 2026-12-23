<?php

declare(strict_types=1);

use Idei\Usim\Contracts\Repositories\UsernameReservationRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UserDirectoryEntry;
use Idei\Usim\DTOs\Persistence\UserInvitationRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Persistence\Eloquent\EloquentUsernameReservationRepository;
use Idei\Usim\Persistence\Eloquent\EloquentUserRepository;
use Idei\Usim\Persistence\File\PhpFilePermissionRepository;
use Idei\Usim\Persistence\File\PhpFileRoleRepository;
use Idei\Usim\Persistence\File\PhpFileUsernameReservationRepository;
use Idei\Usim\Persistence\File\PhpFileUserRepository;
use Idei\Usim\Persistence\Memory\InMemoryUsernameReservationRepository;
use Idei\Usim\Persistence\Memory\InMemoryUserRepository;
use Idei\Usim\Services\Auth\RegistrationOnboardingResolver;
use Idei\Usim\Services\Auth\UsernameAvailabilityService;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Idei\Usim\Support\Config\UsernameConfig;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;

function makeReservationDriver(string $driver, string $tempDir): UsernameReservationRepositoryInterface
{
    if ($driver === 'eloquent') {
        return new EloquentUsernameReservationRepository;
    }

    if ($driver === 'file') {
        return new PhpFileUsernameReservationRepository($tempDir);
    }

    return new InMemoryUsernameReservationRepository;
}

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

beforeEach(function () {
    $this->useFullPackageUsimConfig();
});

it('normalizes and validates usernames according to strict lowercase underscore >= 5 chars policy', function () {
    $config = new UsernameConfig(
        enabled: true,
        required: true,
        allowLogin: true,
        minLength: 5,
        maxLength: 30,
        pattern: '/^[a-z0-9][a-z0-9_]*$/',
    );

    expect(UsernameNormalizer::normalize('  @Maria_Lopez_01  '))->toBe('maria_lopez_01')
        ->and(UsernameNormalizer::normalize(''))->toBeNull()
        ->and(UsernameNormalizer::normalize(null))->toBeNull()
        ->and(UsernameNormalizer::formatHandle('maria_lopez_01'))->toBe('@maria_lopez_01')
        ->and(UsernameNormalizer::formatHandle('@maria_lopez_01'))->toBe('@maria_lopez_01')
        ->and(UsernameNormalizer::validate('maria', $config))->toBeNull()
        ->and(UsernameNormalizer::validate('maria_lopez', $config))->toBeNull()
        ->and(UsernameNormalizer::validate('juan_1234', $config))->toBeNull()
        ->and(UsernameNormalizer::validate('', $config))->not->toBeNull()
        ->and(UsernameNormalizer::validate('juan', $config))->not->toBeNull() // < 5 chars
        ->and(UsernameNormalizer::validate('_maria_lopez', $config))->not->toBeNull() // starts with _
        ->and(UsernameNormalizer::validate('maria lopez', $config))->not->toBeNull() // contains space
        ->and(UsernameNormalizer::validate(' maria_lopez', $config))->not->toBeNull() // leading space
        ->and(UsernameNormalizer::validate('maria.lopez', $config))->not->toBeNull() // dot not allowed
        ->and(UsernameNormalizer::validate('maria-lopez', $config))->not->toBeNull() // hyphen not allowed
        ->and(UsernameNormalizer::validate('maria$lopez', $config))->not->toBeNull() // special char not allowed
        ->and(UsernameNormalizer::validate('root', $config, allowReserved: false))->not->toBeNull()
        ->and(UsernameNormalizer::validate('root', $config, allowReserved: true))->toBeNull();

    $optionalConfig = new UsernameConfig(enabled: true, required: false);
    expect(UsernameNormalizer::validate('', $optionalConfig))->toBeNull()
        ->and(UsernameNormalizer::validate(null, $optionalConfig))->toBeNull();
});

it('prevents concurrent race conditions with atomic username reservations across all 3 drivers', function (string $driver) {
    $tempDir = sys_get_temp_dir().'/usim_username_res_test_'.uniqid();
    File::ensureDirectoryExists($tempDir);

    try {
        config([
            'usim.identity.username.enabled' => true,
            'usim.identity.username.min_length' => 5,
            'usim.identity.username.pattern' => '/^[a-z0-9][a-z0-9_]*$/',
            'usim.identity.username.reservation_ttl_minutes' => 15,
        ]);

        $users = makeUserDriver($driver, $tempDir);
        $reservations = makeReservationDriver($driver, $tempDir);
        $service = new UsernameAvailabilityService($users, $reservations);

        // 1. Owner A validates & reserves 'maria_garcia_01'
        $resA = $service->checkAndReserve('Maria_Garcia_01', 'owner-a');
        expect($resA['ok'])->toBeTrue()
            ->and($resA['username'] ?? null)->toBe('maria_garcia_01')
            ->and($service->isReservedByOwner('maria_garcia_01', 'owner-a'))->toBeTrue();

        // 2. Concurrent Owner B trying the exact same username is BLOCKED immediately
        $resB = $service->checkAndReserve('maria_garcia_01', 'owner-b');
        expect($resB['ok'])->toBeFalse()
            ->and($service->isReservedByOwner('maria_garcia_01', 'owner-b'))->toBeFalse();

        // 3. Same Owner A re-verifying refreshes their own hold cleanly
        expect($service->checkAndReserve('maria_garcia_01', 'owner-a')['ok'])->toBeTrue();

        // 4. Owner A switches to a different username -> previous hold is automatically released!
        expect($service->checkAndReserve('maria_garcia_02', 'owner-a')['ok'])->toBeTrue()
            ->and($reservations->findActive('maria_garcia_01'))->toBeNull();

        // 5. Now Owner B can reserve 'maria_garcia_01'
        expect($service->checkAndReserve('maria_garcia_01', 'owner-b')['ok'])->toBeTrue();

        // 6. Expired reservation is auto-cleaned and available to another user
        $reservations->reserve('expired_user_01', 'owner-old', now()->subMinute());
        expect($service->checkAndReserve('expired_user_01', 'owner-c')['ok'])->toBeTrue();

        // 7. Consuming removes reservation upon registration
        expect($service->consume('maria_garcia_01', 'owner-b'))->toBeTrue()
            ->and($reservations->findActive('maria_garcia_01'))->toBeNull();
    } finally {
        File::deleteDirectory($tempDir);
    }
})->with(['eloquent', 'file', 'memory']);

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

        // 2. Privacy-safe directory search: scoped strictly to username when enabled, never leaks emails, excludes root & excluded IDs
        $matches = $repo->searchDirectory('bruno', excludeIds: [$ana->identifier()], limit: 10);
        expect($matches)->toHaveCount(1);
        foreach ($matches as $entry) {
            expect($entry)->toBeInstanceOf(UserDirectoryEntry::class)
                ->and($entry->username)->toBe('bruno_d')
                ->and($entry->username)->not->toBe('root')
                ->and($entry->id)->not->toBe($ana->identifier());
            expect(property_exists($entry, 'email'))->toBeFalse();
        }

        // Searching by real name or email must not match when username mode is enabled
        expect($repo->searchDirectory('Diaz'))->toBe([])
            ->and($repo->searchDirectory('ana.secret'))->toBe([]);

        // Verify root never appears even when searched directly
        expect($repo->searchDirectory('root'))->toBe([]);
        expect($repo->searchDirectory('@bruno_d'))->toHaveCount(1)
            ->and($repo->searchDirectory('@bruno_d')[0]->username)->toBe('bruno_d');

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

it('validates passwords and generates dynamic help text according to configurable PasswordPolicyConfig', function () {
    // 1. Default policy: minimum 8 characters only
    $defaultPolicy = new \Idei\Usim\Support\Config\PasswordPolicyConfig;
    expect(\Idei\Usim\Services\Auth\PasswordPolicyValidator::validate('1234567', $defaultPolicy))->not->toBeNull()
        ->and(\Idei\Usim\Services\Auth\PasswordPolicyValidator::validate('12345678', $defaultPolicy))->toBeNull()
        ->and(\Idei\Usim\Services\Auth\PasswordPolicyValidator::helpText($defaultPolicy))->toContain('8');

    // 2. Customized strong policy: min 10, uppercase, lowercase, numbers, symbols, no spaces
    $strongPolicy = new \Idei\Usim\Support\Config\PasswordPolicyConfig(
        minLength: 10,
        maxLength: 64,
        requireUppercase: true,
        requireLowercase: true,
        requireNumbers: true,
        requireSymbols: true,
        allowSpaces: false,
    );

    expect(\Idei\Usim\Services\Auth\PasswordPolicyValidator::validate('Short1!a', $strongPolicy))->not->toBeNull()
        ->and(\Idei\Usim\Services\Auth\PasswordPolicyValidator::validate('alllowercase1!', $strongPolicy))->not->toBeNull()
        ->and(\Idei\Usim\Services\Auth\PasswordPolicyValidator::validate('ALLUPPERCASE1!', $strongPolicy))->not->toBeNull()
        ->and(\Idei\Usim\Services\Auth\PasswordPolicyValidator::validate('NoNumbersHere!', $strongPolicy))->not->toBeNull()
        ->and(\Idei\Usim\Services\Auth\PasswordPolicyValidator::validate('NoSymbols1234', $strongPolicy))->not->toBeNull()
        ->and(\Idei\Usim\Services\Auth\PasswordPolicyValidator::validate('Has Space1!a', $strongPolicy))->not->toBeNull()
        ->and(\Idei\Usim\Services\Auth\PasswordPolicyValidator::validate('StrongPass1!', $strongPolicy))->toBeNull();

    $help = \Idei\Usim\Services\Auth\PasswordPolicyValidator::helpText($strongPolicy);
    expect($help)->toContain('10');
});
