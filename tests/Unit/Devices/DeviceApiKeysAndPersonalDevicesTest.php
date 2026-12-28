<?php

declare(strict_types=1);

use Idei\Usim\Contracts\DelegatedDeviceActorInterface;
use Idei\Usim\Contracts\Repositories\DeviceRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\DeviceRecord;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Persistence\Eloquent\EloquentDeviceRepository;
use Idei\Usim\Persistence\Eloquent\EloquentRoleRepository;
use Idei\Usim\Persistence\Eloquent\EloquentUserRepository;
use Idei\Usim\Persistence\File\PhpFileDeviceRepository;
use Idei\Usim\Persistence\File\PhpFileRoleRepository;
use Idei\Usim\Persistence\File\PhpFileUnitRepository;
use Idei\Usim\Persistence\File\PhpFileUserRepository;
use Idei\Usim\Persistence\Memory\InMemoryDeviceRepository;
use Idei\Usim\Persistence\Memory\InMemoryRoleRepository;
use Idei\Usim\Persistence\Memory\InMemoryUnitRepository;
use Idei\Usim\Persistence\Memory\InMemoryUserRepository;
use Idei\Usim\Services\Device\DeviceApiKeyService;
use Idei\Usim\Services\Device\PersonalDeviceService;
use Idei\Usim\Support\Config\DevicesPolicyConfig;
use Idei\Usim\Support\DevicePairingManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

/**
 * @return array{devices: DeviceRepositoryInterface, users: UserRepositoryInterface, cleanup: callable(): void}
 */
function makeDevicesV2Drivers(string $driver): array
{
    if ($driver === 'memory') {
        $units = new InMemoryUnitRepository;
        $roles = new InMemoryRoleRepository;
        $roles->upsert(new RoleRecord(name: 'sensor', guardName: 'device'));
        $roles->upsert(new RoleRecord(name: 'member', guardName: 'web'));

        return [
            'devices' => new InMemoryDeviceRepository($units, $roles),
            'users' => new InMemoryUserRepository($roles),
            'cleanup' => static function (): void {},
        ];
    }

    if ($driver === 'file') {
        $tmpDir = sys_get_temp_dir().'/usim_devices_v2_'.uniqid('', true);
        File::ensureDirectoryExists($tmpDir);
        $units = new PhpFileUnitRepository($tmpDir);
        $roles = new PhpFileRoleRepository(null, $tmpDir);
        $roles->upsert(new RoleRecord(name: 'sensor', guardName: 'device'));
        $roles->upsert(new RoleRecord(name: 'member', guardName: 'web'));

        return [
            'devices' => new PhpFileDeviceRepository($units, $roles, $tmpDir),
            'users' => new PhpFileUserRepository($roles, $tmpDir),
            'cleanup' => static function () use ($tmpDir): void {
                File::deleteDirectory($tmpDir);
            },
        ];
    }

    \Idei\Usim\Models\UsimUnit::firstOrCreate(['slug' => 'main'], ['type' => 'system']);
    $roles = new EloquentRoleRepository;
    $roles->upsert(new RoleRecord(name: 'sensor', guardName: 'device'));
    $roles->upsert(new RoleRecord(name: 'member', guardName: 'web'));

    return [
        'devices' => new EloquentDeviceRepository,
        'users' => new EloquentUserRepository,
        'cleanup' => static function (): void {},
    ];
}

it('issues, authenticates, rotates, expires, and revokes IoT API keys identically across memory, file, and eloquent drivers', function (string $driver): void {
    config([
        'usim.devices_enabled' => true,
        'usim.devices_policy.api_keys_enabled' => true,
        'usim.devices_policy.api_key_prefix' => 'usim_iot_',
    ]);

    $ctx = makeDevicesV2Drivers($driver);
    $devices = $ctx['devices'];
    $service = new DeviceApiKeyService($devices);

    try {
        $sensor = $devices->upsert(new DeviceRecord(
            name: 'Lab Temp Sensor',
            unitSlugs: ['main'],
            roles: ['sensor'],
            provisioningMode: 'api_key',
        ));

        $issued = $service->issue($sensor->identifier(), expiresInDays: 30);
        expect($issued['plain_text_key'])->toStartWith('usim_iot_')
            ->and($issued['prefix'])->toStartWith('usim_iot_')
            ->and($issued['expires_at'])->not->toBeNull()
            ->and($issued['device']->apiKeyHash)->toBe(hash('sha256', $issued['plain_text_key']))
            ->and($issued['device']->isPaired())->toBeTrue();

        // Authenticate valid key and verify last_used_at is recorded
        $authed = $service->authenticate($issued['plain_text_key']);
        expect($authed)->not->toBeNull()
            ->and($authed?->isPaired())->toBeTrue();

        $afterUse = $devices->find($sensor->identifier());
        expect($afterUse?->apiKeyLastUsedAt)->not->toBeNull();

        // Rotate invalidates previous key and accepts new key
        $rotated = $service->rotate($sensor->identifier());
        expect($rotated['plain_text_key'])->not->toBe($issued['plain_text_key'])
            ->and($service->authenticate($issued['plain_text_key']))->toBeNull()
            ->and($service->authenticate($rotated['plain_text_key']))->not->toBeNull();

        // Expired key fails authentication
        $devices->saveApiKeyCredentials(
            $sensor->identifier(),
            $rotated['prefix'],
            hash('sha256', $rotated['plain_text_key']),
            now()->subMinute()->toIso8601String(),
        );
        expect($service->authenticate($rotated['plain_text_key']))->toBeNull()
            ->and($devices->find($sensor->identifier())?->isPaired())->toBeFalse();

        // Revoke removes key completely
        expect($service->revoke($sensor->identifier()))->toBeTrue();
        $revoked = $devices->find($sensor->identifier());
        expect($revoked?->apiKeyHash)->toBeNull()
            ->and($revoked?->isPaired())->toBeFalse();

        // Disabled policy rejects issuance
        config(['usim.devices_policy.api_keys_enabled' => false]);
        expect(fn () => $service->issue($sensor->identifier()))->toThrow(\RuntimeException::class);
    } finally {
        ($ctx['cleanup'])();
    }
})->with(['memory', 'file', 'eloquent']);

it('supports personal device self-pairing, assisted pairing, ownership enforcement, and forbidden-scope stripping across all 3 drivers', function (string $driver): void {
    config([
        'usim.devices_enabled' => true,
        'usim.devices_policy.personal_devices_enabled' => true,
        'usim.devices_policy.allow_self_pairing' => true,
        'usim.devices_policy.allow_assisted_pairing' => true,
        'usim.devices_policy.max_personal_devices_per_user' => 2,
    ]);

    $ctx = makeDevicesV2Drivers($driver);
    $devices = $ctx['devices'];
    $users = $ctx['users'];
    $pairing = new DevicePairingManager;
    $service = new PersonalDeviceService($devices, $users, $pairing);

    try {
        $owner = $users->upsert(new UserRecord(
            name: 'Elena Elder',
            email: 'elena@example.test',
            passwordHash: Hash::make('Secret123!'),
            unitRoles: ['main' => ['member']],
            globalRoles: ['member'],
        ));
        $caregiver = $users->upsert(new UserRecord(
            name: 'Carlos Caregiver',
            email: 'carlos@example.test',
            passwordHash: Hash::make('Secret123!'),
            unitRoles: ['main' => ['member']],
            globalRoles: ['member'],
        ));

        // 1. Invalid PIN leaves zero orphan device records
        $badResult = $service->pairPersonalDevice(
            ownerUserId: $owner->identifier(),
            pin: '9999',
            deviceName: 'Ghost Tablet',
            actingUserId: $owner->identifier(),
        );
        expect($badResult['success'])->toBeFalse()
            ->and($service->listForUser($owner->identifier()))->toBe([]);

        // 2. Self-pairing strips forbidden scopes (admin.*, manage.roles, auth.change_email)
        $selfPin = $pairing->initiate()['pin'];
        $selfResult = $service->pairPersonalDevice(
            ownerUserId: $owner->identifier(),
            pin: $selfPin,
            deviceName: 'Elena VR Headset',
            scopes: ['home.access', 'device.personal.activity', 'admin.users_manager.access', 'manage.roles', 'auth.change_email'],
            actingUserId: $owner->identifier(),
        );

        expect($selfResult['success'])->toBeTrue()
            ->and($selfResult['assisted'])->toBeFalse()
            ->and($selfResult['device']?->isPersonal())->toBeTrue()
            ->and($selfResult['device']?->isPaired())->toBeTrue()
            ->and($selfResult['device']?->delegatedScopes)->toBe(['home.access', 'device.personal.activity'])
            ->and((string) $selfResult['device']?->pairedByUserId)->toBe((string) $owner->identifier());

        $vrActor = $devices->findAuthenticatable($selfResult['device']->identifier());
        expect($vrActor)->toBeInstanceOf(DelegatedDeviceActorInterface::class)
            ->and($vrActor?->allowsDelegatedScope('home.access'))->toBeTrue()
            ->and($vrActor?->allowsDelegatedScope('admin.users_manager.access'))->toBeFalse()
            ->and($vrActor?->allowsDelegatedScope('manage.roles'))->toBeFalse();

        // 3. Assisted pairing records caregiver as pairedByUserId
        $assistedPin = $pairing->initiate()['pin'];
        $assistedResult = $service->pairPersonalDevice(
            ownerUserId: $owner->identifier(),
            pin: $assistedPin,
            deviceName: 'Elena Assistive Button',
            scopes: ['device.personal.request'],
            actingUserId: $caregiver->identifier(),
        );

        expect($assistedResult['success'])->toBeTrue()
            ->and($assistedResult['assisted'])->toBeTrue()
            ->and((string) $assistedResult['device']?->pairedByUserId)->toBe((string) $caregiver->identifier());

        // 4. Max personal devices cap (2) enforced
        $thirdPin = $pairing->initiate()['pin'];
        expect(fn () => $service->pairPersonalDevice(
            ownerUserId: $owner->identifier(),
            pin: $thirdPin,
            deviceName: 'Third Device',
            actingUserId: $owner->identifier(),
        ))->toThrow(\RuntimeException::class);

        // 5. Ownership check blocks unauthorized revoke & scope update
        $vrId = $selfResult['device']->identifier();
        expect($service->revokePersonalDevice($vrId, $caregiver->identifier(), isAdmin: false))->toBeFalse()
            ->and($service->updateScopes($vrId, ['home.access'], $caregiver->identifier(), isAdmin: false))->toBeNull();

        // Owner can update scopes (forbidden scopes stripped again) and revoke
        $updated = $service->updateScopes($vrId, ['home.access', 'admin.roles_manager.access'], $owner->identifier());
        expect($updated?->delegatedScopes)->toBe(['home.access'])
            ->and($service->revokePersonalDevice($vrId, $owner->identifier()))->toBeTrue()
            ->and($service->listForUser($owner->identifier()))->toHaveCount(1);
    } finally {
        ($ctx['cleanup'])();
    }
})->with(['memory', 'file', 'eloquent']);

it('filters forbidden personal device scopes including wildcard prefixes in DevicesPolicyConfig', function (): void {
    $policy = DevicesPolicyConfig::fromConfig(true, [
        'forbidden_personal_scopes' => ['admin.*', 'manage.roles', 'auth.change_email'],
    ]);

    expect($policy->isScopeForbiddenForPersonalDevice('admin.users_manager.access'))->toBeTrue()
        ->and($policy->isScopeForbiddenForPersonalDevice('ADMIN.devices_manager.access'))->toBeTrue()
        ->and($policy->isScopeForbiddenForPersonalDevice('manage.roles'))->toBeTrue()
        ->and($policy->isScopeForbiddenForPersonalDevice('home.access'))->toBeFalse()
        ->and($policy->filterAllowedPersonalScopes(['home.access', 'admin.x', 'home.access', 'device.personal.activity']))
        ->toBe(['home.access', 'device.personal.activity']);
});
