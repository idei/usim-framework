<?php

declare(strict_types=1);

use Idei\Usim\Console\Commands\Support\Install\InstallFeatureDescriptor;
use Idei\Usim\Console\Commands\Support\Install\InstallFeatureRegistry;
use Idei\Usim\Console\Commands\Support\Install\InstallPlan;
use Idei\Usim\Screens\Registered;

it('registers built-in installer features and supports extensible custom features via config or API', function (): void {
    config([
        'usim.install.features' => [
            'audit_log' => [
                'label' => 'Audit Log',
                'description' => 'Tracks user and device actions.',
                'category' => 'security',
                'default_enabled' => true,
                'env_key' => 'USIM_AUDIT_LOG_ENABLED',
                'config_key' => 'usim.audit_log.enabled',
                'admin_permissions' => ['admin.audit_log.access'],
            ],
        ],
    ]);

    $registry = new InstallFeatureRegistry;

    expect($registry->ids())->toContain(
        'units',
        'registration_approval',
        'devices',
        'i18n_management',
        'invitations',
        'username',
        'audit_log'
    );

    $audit = $registry->get('audit_log');
    expect($audit)->toBeInstanceOf(InstallFeatureDescriptor::class)
        ->and($audit?->defaultEnabled)->toBeTrue()
        ->and($audit?->envKeys)->toBe(['USIM_AUDIT_LOG_ENABLED'])
        ->and($audit?->configKeys)->toBe(['usim.audit_log.enabled'])
        ->and(array_keys($registry->customFeatures()))->toBe(['audit_log']);

    $registry->register(new InstallFeatureDescriptor(
        id: 'ai_assistant',
        label: 'Local AI Assistant',
        description: 'Optional dev-time LLM scaffolding helper.',
        defaultEnabled: false,
        envKeys: ['USIM_AI_ENABLED'],
        configKeys: ['usim.ai.enabled'],
    ));

    expect($registry->get('ai_assistant')?->label)->toBe('Local AI Assistant')
        ->and(array_keys($registry->customFeatures()))->toBe(['audit_log', 'ai_assistant']);
});

it('derives clean single-unit defaults without visible groups, approval, devices, i18n admin, or username', function (): void {
    $plan = new InstallPlan(
        unitMode: InstallPlan::normalizeUnitMode('single'),
        registrationApproval: InstallPlan::defaultRegistrationApproval(InstallPlan::UNIT_MODE_NONE),
        devicesEnabled: false,
        i18nManagementEnabled: false,
        invitationsEnabled: InstallPlan::defaultInvitationsEnabled(InstallPlan::UNIT_MODE_NONE),
        usernameEnabled: InstallPlan::defaultUsernameEnabled(InstallPlan::UNIT_MODE_NONE, 'invitation'),
        roles: InstallPlan::buildDefaultRoles(
            unitMode: InstallPlan::UNIT_MODE_NONE,
            registrationApproval: false,
            devicesEnabled: false,
            i18nManagementEnabled: false,
        ),
        permissions: InstallPlan::buildDefaultPermissions(),
    );

    expect($plan->unitMode)->toBe('none')
        ->and($plan->unitsEnabled())->toBeFalse()
        ->and($plan->registrationApproval)->toBeFalse()
        ->and($plan->registrationMode())->toBe('direct')
        ->and($plan->defaultUnit())->toBe('main')
        ->and($plan->defaultRegisteringRole())->toBe('user')
        ->and($plan->usernameEnabled)->toBeFalse()
        ->and($plan->invitationsEnabled)->toBeFalse()
        ->and(array_keys($plan->unitStructure()))->toBe(['main'])
        ->and(array_keys($plan->roles))->toBe(['root', 'admin', 'developer', 'user'])
        ->and($plan->roles['root']['permissions'])->not->toContain('admin.units_manager.access', 'admin.languages_manager.access')
        ->and($plan->roles['admin']['permissions'])->not->toContain('admin.admin_device_pairing.access', 'device.edit_device.access');
});

it('supports single-unit mode with manual role approval enabling vendor-first Registered', function (): void {
    $roles = InstallPlan::buildDefaultRoles(
        unitMode: InstallPlan::UNIT_MODE_NONE,
        registrationApproval: true,
        devicesEnabled: false,
        i18nManagementEnabled: false,
    );

    $plan = new InstallPlan(
        unitMode: InstallPlan::UNIT_MODE_NONE,
        registrationApproval: true,
        devicesEnabled: false,
        i18nManagementEnabled: false,
        invitationsEnabled: false,
        usernameEnabled: false,
        roles: $roles,
    );

    expect($plan->unitsEnabled())->toBeFalse()
        ->and(array_keys($plan->unitStructure()))->toBe(['main'])
        ->and($plan->defaultRegisteringRole())->toBe('registered')
        ->and($plan->roles)->toHaveKey('registered')
        ->and($plan->roles['registered']['home_screen'])->toBe(Registered::class);
});

it('computes smart username and unit-structure defaults across institutional and collaborative modes', function (): void {
    expect(InstallPlan::defaultUsernameEnabled(InstallPlan::UNIT_MODE_COLLABORATIVE, 'invitation'))->toBeTrue()
        ->and(InstallPlan::defaultUsernameEnabled(InstallPlan::UNIT_MODE_COLLABORATIVE, 'direct'))->toBeFalse()
        ->and(InstallPlan::defaultUsernameEnabled(InstallPlan::UNIT_MODE_INSTITUTIONAL, 'invitation'))->toBeFalse()
        ->and(InstallPlan::defaultUsernameEnabled(InstallPlan::UNIT_MODE_NONE, 'invitation'))->toBeFalse()
        ->and(InstallPlan::defaultRegistrationApproval(InstallPlan::UNIT_MODE_INSTITUTIONAL))->toBeTrue()
        ->and(InstallPlan::defaultRegistrationApproval(InstallPlan::UNIT_MODE_COLLABORATIVE))->toBeFalse();

    $instDirect = new InstallPlan(
        unitMode: InstallPlan::UNIT_MODE_INSTITUTIONAL,
        registrationApproval: false,
        devicesEnabled: true,
        i18nManagementEnabled: true,
        invitationsEnabled: true,
        usernameEnabled: false,
        roles: InstallPlan::buildDefaultRoles(InstallPlan::UNIT_MODE_INSTITUTIONAL, false, true, true),
    );

    expect($instDirect->registrationMode())->toBe('direct')
        ->and(array_keys($instDirect->unitStructure()))->toBe(['main', 'general'])
        ->and($instDirect->roles)->not->toHaveKey('registered')
        ->and($instDirect->roles)->toHaveKeys(['root', 'admin', 'developer', 'translator', 'member', 'smart_tv', 'sensor']);
});

it('parses custom roles and permissions and roundtrips through toArray/fromArray', function (): void {
    $customRoles = InstallPlan::parseRolesSpec('editor:articles.edit+home.access, viewer , invalid!');
    $customPerms = InstallPlan::parsePermissionsSpec('reports.export, billing.manage, reports.export');

    expect($customRoles)->toBe([
        'editor' => ['articles.edit', 'home.access'],
        'viewer' => [],
        'invalid' => [],
    ])->and($customPerms)->toBe(['reports.export', 'billing.manage']);

    $plan = new InstallPlan(
        unitMode: InstallPlan::UNIT_MODE_NONE,
        registrationApproval: false,
        devicesEnabled: false,
        i18nManagementEnabled: false,
        invitationsEnabled: false,
        usernameEnabled: true,
        roles: InstallPlan::buildDefaultRoles(InstallPlan::UNIT_MODE_NONE, false, false, false, $customRoles),
        permissions: InstallPlan::buildDefaultPermissions($customPerms, $customRoles),
        extraFeatures: ['audit_log' => true],
    );

    expect($plan->roles)->toHaveKeys(['editor', 'viewer'])
        ->and($plan->roles['editor']['permissions'])->toBe(['articles.edit', 'home.access'])
        ->and($plan->roles['viewer']['permissions'])->toBe(['home.access', 'viewer.access'])
        ->and($plan->permissions)->toHaveKeys(['manage.roles', 'reports.export', 'billing.manage', 'articles.edit'])
        ->and($plan->permissions)->not->toHaveKey('home.access');

    $rehydrated = InstallPlan::fromArray($plan->toArray());
    expect($rehydrated->toArray())->toBe($plan->toArray());

    $registry = new InstallFeatureRegistry(loadConfigured: false);
    $registry->register(new InstallFeatureDescriptor(
        id: 'audit_log',
        label: 'Audit Log',
        description: '',
        envKeys: ['USIM_AUDIT_LOG_ENABLED'],
        configKeys: ['usim.audit_log.enabled'],
    ));

    expect($rehydrated->toEnvVariables($registry))->toMatchArray([
        'USIM_UNITS_ENABLED' => 'false',
        'USIM_DEVICES_ENABLED' => 'false',
        'USIM_I18N_MANAGEMENT_ENABLED' => 'false',
        'USIM_INVITATIONS_ENABLED' => 'false',
        'USIM_USERNAME_ENABLED' => 'true',
        'USIM_AUDIT_LOG_ENABLED' => 'true',
    ])->and($rehydrated->toLiveConfig($registry))->toMatchArray([
        'usim.units.enabled' => false,
        'usim.audit_log.enabled' => true,
    ]);
});
