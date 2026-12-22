<?php

declare(strict_types=1);

use Idei\Usim\Contracts\RegisterActionInterface;
use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\Contracts\UsimUserInterface;
use Idei\Usim\DTOs\Admin\UserDetailDTO;
use Idei\Usim\DTOs\DetailMutationResult;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\DTOs\RegisterData;
use Idei\Usim\DTOs\RegistrationResult;
use Idei\Usim\Enums\Style;
use Idei\Usim\Persistence\Memory\InMemoryRoleRepository;
use Idei\Usim\Persistence\Memory\InMemoryUnitRepository;
use Idei\Usim\Persistence\Memory\InMemoryUserRepository;
use Idei\Usim\Services\Admin\UserMasterDetailService;
use Idei\Usim\Services\Units\RepositoryUnitContextResolver;
use Idei\Usim\Support\UIStateManager;
use Illuminate\Support\Facades\Auth;
use Mockery\MockInterface;

/**
 * @return array{
 *     service: UserMasterDetailService,
 *     users: InMemoryUserRepository,
 *     units: InMemoryUnitRepository,
 *     roles: InMemoryRoleRepository,
 *     unitResolver: UnitContextResolverInterface
 * }
 */
function makeUserMasterDetailSut(?RegisterActionInterface $register = null, ?UnitContextResolverInterface $unitResolver = null): array
{
    $units = new InMemoryUnitRepository;
    $roles = new InMemoryRoleRepository;
    $users = new InMemoryUserRepository($roles);
    $resolver = $unitResolver ?? new RepositoryUnitContextResolver($units);

    $service = new UserMasterDetailService(
        users: $users,
        units: $units,
        roles: $roles,
        unitContextResolver: $resolver,
        registerService: $register,
    );

    return [
        'service' => $service,
        'users' => $users,
        'units' => $units,
        'roles' => $roles,
        'unitResolver' => $resolver,
    ];
}

beforeEach(function () {
    $this->useFullPackageUsimConfig();
});

it('lists sorted and searched users with expected badge styles across modes', function (): void {
    $sut = makeUserMasterDetailSut();
    $sut['units']->upsert(new UnitRecord(slug: 'main', type: 'system'));
    $sut['units']->upsert(new UnitRecord(slug: 'lobby', type: 'system'));

    $sut['users']->upsert(new UserRecord(
        name: 'Lobby User',
        email: 'lobby@example.com',
        unitRoles: ['lobby' => ['registered']],
        globalRoles: ['registered'],
        id: 1,
    ));
    $sut['users']->upsert(new UserRecord(
        name: 'Verified Admin',
        email: 'admin@example.com',
        emailVerifiedAt: '2026-01-01T00:00:00+00:00',
        unitRoles: ['main' => ['admin', 'member']],
        globalRoles: ['admin', 'member'],
        id: 2,
    ));
    $sut['users']->upsert(new UserRecord(
        name: 'Unverified Member',
        email: 'member@example.com',
        emailVerifiedAt: null,
        unitRoles: ['main' => ['member']],
        globalRoles: ['member'],
        id: 3,
    ));
    $sut['users']->upsert(new UserRecord(
        name: 'No Role',
        email: 'norole@example.com',
        emailVerifiedAt: null,
        unitRoles: [],
        globalRoles: [],
        id: 4,
    ));

    $items = $sut['service']->list('   ');

    // Sorted alphabetically by name: Lobby User, No Role, Unverified Member, Verified Admin
    expect($items)->toHaveCount(4)
        ->and($items[0]?->label)->toBe('Lobby User')
        ->and($items[0]?->badgeStyle)->toBe(Style::WARNING)
        ->and($items[1]?->label)->toBe('No Role')
        ->and($items[1]?->badge)->toBe(t('role.none'))
        ->and($items[1]?->badgeStyle)->toBe(Style::SECONDARY)
        ->and($items[2]?->label)->toBe('Unverified Member')
        ->and($items[2]?->badgeStyle)->toBe(Style::INFO)
        ->and($items[3]?->label)->toBe('Verified Admin')
        ->and($items[3]?->badge)->toContain('(+1)')
        ->and($items[3]?->badgeStyle)->toBe(Style::INFO);

    // Search branch + operational units mode where roleless user gets DEFAULT empty badge
    $sut['units']->upsert(new UnitRecord(slug: 'idei', type: 'institute'));

    $searched = $sut['service']->list('  norole  ');
    expect($searched)->toHaveCount(1)
        ->and($searched[0]?->badge)->toBeNull()
        ->and($searched[0]?->badgeStyle)->toBe(Style::DEFAULT);
});

it('resolves findDetail across invalid IDs, operational unit fallback, and lobby role filtering', function (): void {
    /** @var MockInterface&UnitContextResolverInterface $mockResolver */
    $mockResolver = Mockery::mock(UnitContextResolverInterface::class);
    $sut = makeUserMasterDetailSut(unitResolver: $mockResolver);

    expect($sut['service']->findDetail(''))->toBeNull()
        ->and($sut['service']->findDetail(999))->toBeNull();

    config()->set('usim.default_registering_role', 'registered');
    $ideiUnit = $sut['units']->upsert(new UnitRecord(slug: 'idei', type: 'institute', id: 7));
    $sut['units']->upsert(new UnitRecord(slug: 'lobby', type: 'system', id: 2));

    $sut['users']->upsert(new UserRecord(
        name: 'Pending User',
        email: 'pending@example.com',
        profileImage: 'avatar.png',
        emailVerifiedAt: null,
        unitRoles: [
            'lobby' => ['registered'],
            'idei' => ['registered', 'member'],
        ],
        globalRoles: ['registered', 'member'],
        id: 10,
    ));

    $mockResolver->shouldReceive('resolveUserUnit')->once()->andReturn(null);

    $dto = $sut['service']->findDetail(10);

    expect($dto)->toBeInstanceOf(UserDetailDTO::class)
        ->and($dto?->id)->toBe(10)
        ->and($dto?->profileImage)->toBe('avatar.png')
        ->and($dto?->isInLobby)->toBeTrue()
        ->and($dto?->activeUnitId)->toBe(7)
        ->and($dto?->activeUnitSlug)->toBe('idei')
        ->and($dto?->activeUnitName)->toBe($ideiUnit->resolvedDisplayName())
        ->and($dto?->roles)->toBe(['member']);

    // Direct/fallback roles when no active unit exists and user is not in lobby
    $sut['units']->delete('idei');
    $sut['users']->upsert(new UserRecord(
        name: 'Direct',
        email: 'direct@example.com',
        profileImage: null,
        emailVerifiedAt: '2026-01-01T00:00:00+00:00',
        unitRoles: [],
        globalRoles: ['admin'],
        id: 11,
    ));

    $mockResolver->shouldReceive('resolveUserUnit')->once()->andReturn(null);

    $directDto = $sut['service']->findDetail('11');
    expect($directDto?->profileImage)->toBeNull()
        ->and($directDto?->roles)->toBe(['admin']);
});

it('handles createDetail and createWithResult contracts including default roles, profileImage, and errors', function (): void {
    /** @var MockInterface&RegisterActionInterface $mockRegister */
    $mockRegister = Mockery::mock(RegisterActionInterface::class);
    $sut = makeUserMasterDetailSut(register: $mockRegister);

    expect(static function () use ($sut): void {
        /** @phpstan-ignore argument.type */
        $sut['service']->createDetail(new stdClass);
    })->toThrow(InvalidArgumentException::class);

    $sut['units']->upsert(new UnitRecord(slug: 'lobby', type: 'system', id: 2));
    UIStateManager::setActiveUnit('lobby');

    $mockRegister->shouldReceive('execute')
        ->once()
        ->withArgs(static function (RegisterData $data): bool {
            return $data->roles === ['member']
                && $data->unit === null
                && $data->profileImage === 'pic.jpg';
        })
        ->andReturnUsing(function (RegisterData $data) use ($sut): RegistrationResult {
            $saved = $sut['users']->upsert(new UserRecord(
                name: $data->name,
                email: $data->email,
                profileImage: $data->profileImage,
                unitRoles: ['main' => ['member']],
                globalRoles: ['member'],
                id: 55,
            ));

            $actor = $sut['users']->findAuthenticatable($saved->identifier());

            return RegistrationResult::success('OK', $actor instanceof UsimUserInterface ? $actor : null);
        });

    $createdDto = $sut['service']->createDetail(new UserDetailDTO(
        profileImage: '  pic.jpg  ',
        name: 'Created',
        email: 'created@example.com',
        password: 'secret123',
        passwordConfirmation: 'secret123',
        roles: [],
    ));

    expect($createdDto->id)->toBe(55)
        ->and($createdDto->profileImage)->toBe('pic.jpg');

    $mockRegister->shouldReceive('execute')
        ->once()
        ->andReturn(RegistrationResult::failed('Email duplicado', ['email' => ['Taken']]));

    expect(fn () => $sut['service']->createDetail(new UserDetailDTO(
        name: 'Dup',
        email: 'created@example.com',
        password: 'secret123',
        passwordConfirmation: 'secret123',
    )))->toThrow(RuntimeException::class, 'Email duplicado');

    $normalized = DetailMutationResult::failed('Bad', [
        'email' => 'Scalar message',
        'roles' => ['First', '', null],
        'empty' => '',
        'ignored' => new stdClass,
    ]);
    expect($normalized->errors)->toBe([
        'email' => ['Scalar message'],
        'roles' => ['First'],
    ]);
});

it('handles updateDetail and updateWithResult across not-found, unit role transitions, and validation errors', function (): void {
    $sut = makeUserMasterDetailSut();
    config()->set('permission.teams', true);

    $sut['units']->upsert(new UnitRecord(slug: 'main', type: 'system', id: 1));
    $sut['units']->upsert(new UnitRecord(slug: 'idei', type: 'institute', id: 42));
    $sut['units']->upsert(new UnitRecord(slug: 'oafa', type: 'institute', id: 43));
    $sut['roles']->upsert(new RoleRecord(name: 'member', guardName: 'web'));
    $sut['roles']->upsert(new RoleRecord(name: 'admin', guardName: 'web'));

    expect(static function () use ($sut): void {
        /** @phpstan-ignore argument.type */
        $sut['service']->updateDetail(1, new stdClass);
    })->toThrow(InvalidArgumentException::class);

    expect($sut['service']->updateDetail(999, new UserDetailDTO))->toBeNull();

    $sut['users']->upsert(new UserRecord(
        name: 'Bob',
        email: 'bob@example.com',
        unitRoles: ['idei' => ['member'], 'oafa' => ['admin']],
        globalRoles: ['member', 'admin'],
        id: 20,
    ));
    $sut['users']->upsert(new UserRecord(
        name: 'Taken',
        email: 'taken@example.com',
        unitRoles: ['main' => ['member']],
        globalRoles: ['member'],
        id: 21,
    ));

    // 1. Explicit activeUnitId updates roles in that unit and preserves other units
    $updated = $sut['service']->updateDetail(20, new UserDetailDTO(
        name: 'Bob Updated',
        email: 'bob@example.com',
        roles: ['admin'],
        activeUnitId: 42,
    ));
    expect($updated?->id)->toBe(20)
        ->and($updated?->name)->toBe('Bob Updated')
        ->and($sut['users']->find(20)?->unitRoles)->toBe(['idei' => ['admin'], 'oafa' => ['admin']]);

    // 2. Clearing roles in one unit succeeds when user belongs to another operational unit
    $cleared = $sut['service']->updateWithResult(20, new UserDetailDTO(
        name: 'Bob Updated',
        email: 'bob@example.com',
        roles: [],
        activeUnitSlug: 'idei',
    ));
    expect($cleared->isSuccess())->toBeTrue()
        ->and($sut['users']->find(20)?->unitRoles)->toBe(['oafa' => ['admin']]);

    // 2b. Approving a lobby user without explicit activeUnitSlug falls back cleanly
    $sut['users']->upsert(new UserRecord(
        name: 'Lobby Applicant',
        email: 'applicant@example.com',
        unitRoles: ['lobby' => ['registered']],
        globalRoles: ['registered'],
        id: 25,
    ));
    $approvedLobby = $sut['service']->updateWithResult(25, new UserDetailDTO(
        name: 'Lobby Applicant',
        email: 'applicant@example.com',
        roles: ['member'],
    ));
    expect($approvedLobby->isSuccess())->toBeTrue()
        ->and($sut['users']->find(25)?->isInLobby())->toBeFalse();

    // 3. Domain validation failures (invalid email, duplicate email, unknown role)
    expect(fn () => $sut['service']->updateDetail(20, new UserDetailDTO(
        name: 'Bob',
        email: 'bad-email',
        roles: ['admin'],
        activeUnitSlug: 'oafa',
    )))->toThrow(RuntimeException::class);

    $dupRes = $sut['service']->updateWithResult(20, new UserDetailDTO(
        name: 'Bob',
        email: 'taken@example.com',
        roles: ['admin'],
        activeUnitSlug: 'oafa',
    ));
    expect($dupRes->isSuccess())->toBeFalse()
        ->and($dupRes->errors)->toHaveKey('email');

    $unknownRoleRes = $sut['service']->updateWithResult(20, new UserDetailDTO(
        name: 'Bob',
        email: 'bob@example.com',
        roles: ['ghost_role'],
        activeUnitSlug: 'oafa',
    ));
    expect($unknownRoleRes->isSuccess())->toBeFalse()
        ->and($unknownRoleRes->errors)->toHaveKey('roles');
});

it('handles deleteDetail and deleteWithResult including self-delete and self-admin protection', function (): void {
    $sut = makeUserMasterDetailSut();
    $sut['roles']->upsert(new RoleRecord(name: 'admin', guardName: 'web'));
    $sut['roles']->upsert(new RoleRecord(name: 'member', guardName: 'web'));

    expect($sut['service']->deleteDetail(999))->toBeFalse();

    $sut['users']->upsert(new UserRecord(
        name: 'Self Admin',
        email: 'self@example.com',
        unitRoles: ['main' => ['admin']],
        globalRoles: ['admin'],
        id: 1,
    ));

    $actor = $sut['users']->findAuthenticatable(1);
    expect($actor)->not->toBeNull();
    if ($actor !== null) {
        Auth::login($actor);
    }

    // Cannot remove own admin role or delete self
    $selfDemote = $sut['service']->updateWithResult(1, new UserDetailDTO(
        name: 'Self Admin',
        email: 'self@example.com',
        roles: ['member'],
        activeUnitSlug: 'main',
    ));
    expect($selfDemote->isSuccess())->toBeFalse()
        ->and($selfDemote->errors)->toHaveKey('roles');

    expect($sut['service']->deleteDetail(1))->toBeFalse();

    Auth::logout();
    expect($sut['service']->deleteDetail(1))->toBeTrue();
});

it('formats other memberships and resolves active unit labels cleanly', function (): void {
    $sut = makeUserMasterDetailSut();

    expect($sut['service']->formatOtherMemberships([
        'lobby' => ['registered'],
        'main' => ['member'],
        'idei' => ['admin'],
    ], 'idei'))->toBe([]);

    $oafaUnit = $sut['units']->upsert(new UnitRecord(slug: 'oafa', type: 'institute'));
    $sut['units']->upsert(new UnitRecord(slug: 'astrolab', type: 'lab'));

    $formatted = $sut['service']->formatOtherMemberships([
        'oafa' => ['admin'],
        'astrolab' => ['member'],
        'geology' => [],
        'lobby' => ['registered'],
    ], 'idei');

    expect($formatted)->toHaveCount(3)
        ->and($formatted[0])->toStartWith($oafaUnit->resolvedDisplayName().' (')
        ->and($formatted[1])->toStartWith('Astrolab (')
        ->and($formatted[2])->toBe('Geology ('.t('role.none').')');

    $sut['units']->delete('oafa');
    $sut['units']->delete('astrolab');
    expect($sut['service']->resolveActiveUnitLabel())->toBeNull();

    $rootRecord = $sut['users']->upsert(new UserRecord(
        name: 'Root',
        email: 'root@example.com',
        unitRoles: ['main' => ['root']],
        globalRoles: ['root'],
        id: 99,
    ));
    $rootActor = $sut['users']->findAuthenticatable($rootRecord->identifier());
    if ($rootActor !== null) {
        Auth::login($rootActor);
    }

    $sut['units']->upsert(new UnitRecord(slug: 'astrolab', type: 'lab'));
    UIStateManager::setActiveUnit('astrolab');
    expect($sut['service']->resolveActiveUnitLabel())->toBe('Astrolab');
    Auth::logout();
});
