<?php

declare(strict_types=1);

use Idei\Usim\Console\Commands\InstallCommand;
use Idei\Usim\Console\Commands\Support\Install\InstallConfigPatcher;
use Idei\Usim\Console\Commands\Support\Install\InstallPlan;
use Idei\Usim\Console\Commands\Support\InstallUserPolicyConfigurator;
use Idei\Usim\Console\Commands\Support\InstallWorkflowBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

it('registers all v4.9.0 modular flags on usim:install and runs policy.resolve-install-plan before scaffolding', function (): void {
    $command = app(InstallCommand::class);
    $definition = $command->getDefinition();

    foreach ([
        'user-mode',
        'with-approval',
        'without-approval',
        'with-devices',
        'without-devices',
        'with-device-api-keys',
        'without-device-api-keys',
        'with-personal-devices',
        'without-personal-devices',
        'with-i18n-management',
        'without-i18n-management',
        'with-invitations',
        'without-invitations',
        'with-username',
        'without-username',
        'membership-policy',
        'roles',
        'permissions',
    ] as $option) {
        expect($definition->hasOption($option))->toBeTrue("Missing option --{$option}");
    }

    $noop = static function (): void {};
    $steps = app(InstallWorkflowBuilder::class)->build(
        checkEnvironment: $noop,
        checkDatabaseReadiness: $noop,
        publishConfig: $noop,
        publishAssets: $noop,
        publishIcons: $noop,
        installCoreScreens: $noop,
        installAuthScaffolding: $noop,
        installViews: $noop,
        installResources: $noop,
        installLanguageStubs: $noop,
        installWebRoutes: $noop,
        appendEnvVars: $noop,
        configureRoot: $noop,
        registerHelpers: $noop,
        upsertAccessAndLanguages: $noop,
        discoverScreens: $noop,
        resolveInstallPlan: $noop,
    );

    $keys = array_column($steps, 'key');
    $policyIndex = array_search('policy.resolve-install-plan', $keys, true);
    $scaffoldIndex = array_search('scaffold.install-screens', $keys, true);

    expect($policyIndex)->toBeInt()
        ->and($scaffoldIndex)->toBeInt()
        ->and($policyIndex)->toBeLessThan($scaffoldIndex);
});

it('resolves CLI flags for single-unit mode with custom roles/permissions and patches config/usim.php cleanly', function (): void {
    $tempDir = sys_get_temp_dir().'/usim_install_plan_'.uniqid('', true);
    File::ensureDirectoryExists($tempDir);

    try {
        $cmd = Mockery::mock(Command::class);
        $options = [
            'user-mode' => 'none',
            'with-approval' => false,
            'without-approval' => true,
            'with-devices' => false,
            'without-devices' => true,
            'with-device-api-keys' => false,
            'without-device-api-keys' => false,
            'with-personal-devices' => false,
            'without-personal-devices' => false,
            'with-i18n-management' => false,
            'without-i18n-management' => true,
            'with-invitations' => false,
            'without-invitations' => true,
            'with-username' => false,
            'without-username' => false,
            'membership-policy' => null,
            'roles' => 'editor:articles.edit+home.access',
            'permissions' => 'reports.export',
            'no-interaction' => true,
        ];
        foreach ($options as $name => $value) {
            $cmd->shouldReceive('option')->with($name)->andReturn($value);
        }

        $configurator = new InstallUserPolicyConfigurator;
        $plan = $configurator->resolvePlanFromCommand($cmd, inputInteractive: false);

        expect($plan)->toBeInstanceOf(InstallPlan::class)
            ->and($plan?->unitMode)->toBe('none')
            ->and($plan?->unitsEnabled())->toBeFalse()
            ->and($plan?->registrationApproval)->toBeFalse()
            ->and($plan?->devicesEnabled)->toBeFalse()
            ->and($plan?->i18nManagementEnabled)->toBeFalse()
            ->and($plan?->invitationsEnabled)->toBeFalse()
            ->and($plan?->usernameEnabled)->toBeFalse();

        // Patch a copy of the package config blueprint and verify syntax + parsed output
        $configCopy = $tempDir.'/usim.php';
        $envCopy = $tempDir.'/.env';
        File::copy(base_path('packages/idei/usim/config/usim.php'), $configCopy);
        File::put($envCopy, "APP_NAME=Test\n");

        /** @var InstallPlan $plan */
        (new InstallConfigPatcher)->patch($configCopy, $plan);
        $configurator->applyEnv($plan, $envCopy);

        $lintOutput = [];
        $lintCode = 0;
        exec('php -l '.escapeshellarg($configCopy).' 2>&1', $lintOutput, $lintCode);
        expect($lintCode)->toBe(0, implode("\n", $lintOutput));

        /** @var array<string, mixed> $parsed */
        $parsed = require $configCopy;

        expect($parsed['units']['enabled'])->toBeFalse()
            ->and(array_keys($parsed['units']['structure']))->toBe(['main'])
            ->and($parsed['devices_enabled'])->toBeFalse()
            ->and($parsed['i18n']['management_enabled'])->toBeFalse()
            ->and($parsed['invitations']['enabled'])->toBeFalse()
            ->and($parsed['default_registering_role'])->toBe('user')
            ->and(array_keys($parsed['roles']))->toBe(['root', 'admin', 'developer', 'user', 'editor'])
            ->and($parsed['permissions'])->toHaveKeys(['manage.roles', 'reports.export', 'articles.edit'])
            ->and(config('permission.teams'))->toBeTrue();

        $envContents = File::get($envCopy);
        expect($envContents)->toContain('USIM_UNITS_ENABLED=false')
            ->and($envContents)->toContain('USIM_DEVICES_ENABLED=false')
            ->and($envContents)->toContain('USIM_I18N_MANAGEMENT_ENABLED=false')
            ->and($envContents)->toContain('USIM_INVITATIONS_ENABLED=false')
            ->and($envContents)->toContain('USIM_USERNAME_ENABLED=false');
    } finally {
        File::deleteDirectory($tempDir);
    }
});

it('uses smart interactive defaults for none and collaborative invitation modes', function (): void {
    // 1. Single-unit (`none`) defaults approval=false, devices=false, i18n=false, invitations=false, username=false
    $cmdNone = Mockery::mock(Command::class);
    foreach ([
        'user-mode' => null,
        'with-approval' => false,
        'without-approval' => false,
        'with-devices' => false,
        'without-devices' => false,
        'with-device-api-keys' => false,
        'without-device-api-keys' => false,
        'with-personal-devices' => false,
        'without-personal-devices' => false,
        'with-i18n-management' => false,
        'without-i18n-management' => false,
        'with-invitations' => false,
        'without-invitations' => false,
        'with-username' => false,
        'without-username' => false,
        'membership-policy' => null,
        'roles' => null,
        'permissions' => null,
        'no-interaction' => false,
    ] as $name => $value) {
        $cmdNone->shouldReceive('option')->with($name)->andReturn($value);
    }
    $cmdNone->shouldReceive('choice')->once()->andReturn('none');
    $cmdNone->shouldReceive('confirm')->with(Mockery::pattern('/role approval/i'), false)->once()->andReturn(false);
    $cmdNone->shouldReceive('confirm')->with(Mockery::pattern('/devices/i'), false)->once()->andReturn(false);
    $cmdNone->shouldReceive('confirm')->with(Mockery::pattern('/translation administration/i'), false)->once()->andReturn(false);
    $cmdNone->shouldReceive('confirm')->with(Mockery::pattern('/invitation codes/i'), false)->once()->andReturn(false);
    $cmdNone->shouldReceive('confirm')->with(Mockery::pattern('/@username/i'), false)->once()->andReturn(false);
    $cmdNone->shouldReceive('ask')->twice()->andReturn('');

    $planNone = (new InstallUserPolicyConfigurator)->resolvePlanFromCommand($cmdNone, inputInteractive: true);
    expect($planNone?->unitMode)->toBe('none')
        ->and($planNone?->registrationApproval)->toBeFalse()
        ->and($planNone?->usernameEnabled)->toBeFalse();

    // 2. Collaborative + invitation defaults invitations=true, username=true
    $cmdCollab = Mockery::mock(Command::class);
    foreach ([
        'user-mode' => null,
        'with-approval' => false,
        'without-approval' => false,
        'with-devices' => false,
        'without-devices' => false,
        'with-device-api-keys' => false,
        'without-device-api-keys' => false,
        'with-personal-devices' => false,
        'without-personal-devices' => false,
        'with-i18n-management' => false,
        'without-i18n-management' => false,
        'with-invitations' => false,
        'without-invitations' => false,
        'with-username' => false,
        'without-username' => false,
        'membership-policy' => null,
        'roles' => null,
        'permissions' => null,
        'no-interaction' => false,
    ] as $name => $value) {
        $cmdCollab->shouldReceive('option')->with($name)->andReturn($value);
    }
    $cmdCollab->shouldReceive('choice')->twice()->andReturn('collaborative', 'invitation');
    $cmdCollab->shouldReceive('confirm')->with(Mockery::pattern('/unit\/role approval/i'), false)->once()->andReturn(false);
    $cmdCollab->shouldReceive('confirm')->with(Mockery::pattern('/devices/i'), false)->once()->andReturn(false);
    $cmdCollab->shouldReceive('confirm')->with(Mockery::pattern('/translation administration/i'), false)->once()->andReturn(false);
    $cmdCollab->shouldReceive('confirm')->with(Mockery::pattern('/invitation codes/i'), true)->once()->andReturn(true);
    $cmdCollab->shouldReceive('confirm')->with(Mockery::pattern('/@username/i'), true)->once()->andReturn(true);
    $cmdCollab->shouldReceive('ask')->twice()->andReturn('');

    $planCollab = (new InstallUserPolicyConfigurator)->resolvePlanFromCommand($cmdCollab, inputInteractive: true);
    expect($planCollab?->unitMode)->toBe('collaborative')
        ->and($planCollab?->membershipPolicy)->toBe('invitation')
        ->and($planCollab?->invitationsEnabled)->toBeTrue()
        ->and($planCollab?->usernameEnabled)->toBeTrue();
});
