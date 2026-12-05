<?php

use Idei\Usim\Console\Commands\Support\InstallScaffoldingManager;
use Idei\Usim\Models\UsimDevice;
use Idei\Usim\UsimServiceProvider;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Config;
use Spatie\Permission\PermissionRegistrar;

it('declares spatie/laravel-permission in package composer.json require', function () {
    $composerJsonPath = base_path('packages/idei/usim/composer.json');
    $decoded = json_decode((string) file_get_contents($composerJsonPath), true, 512, JSON_THROW_ON_ERROR);

    expect($decoded['require'] ?? [])
        ->toHaveKey('spatie/laravel-permission')
        ->and($decoded['require']['spatie/laravel-permission'])
        ->toContain('^6.0')
        ->toContain('^7.0')
        ->toContain('^8.0');
});

it('does not eagerly autoload App\\Models\\User or App\\Models\\Device from package config/usim.php', function () {
    $configContents = (string) file_get_contents(base_path('packages/idei/usim/config/usim.php'));

    expect($configContents)
        ->not->toContain("class_exists('App\\\\Models\\\\User')")
        ->not->toContain("class_exists('App\\\\Models\\\\Device')")
        ->toContain("is_file(app_path('Models/User.php'))")
        ->toContain("is_file(app_path('Models/Device.php'))");
});

it('injects device auth guard lazily with UsimDevice fallback when custom model does not exist', function () {
    $provider = new class(app()) extends UsimServiceProvider
    {
        public function runInjectUsimAuthGuards(): void
        {
            $this->injectUsimAuthGuards();
        }
    };

    Config::set('usim.models.device', UsimDevice::class);
    $provider->runInjectUsimAuthGuards();
    expect(config('auth.providers.devices.model'))->toBe(UsimDevice::class);
    expect(config('auth.guards.device.provider'))->toBe('devices');

    Config::set('usim.models.device', 'App\\Models\\NonExistentDeviceClass');
    $provider->runInjectUsimAuthGuards();
    expect(config('auth.providers.devices.model'))->toBe(UsimDevice::class);
});

it('publishes and configures config/permission.php for USIM units on clean install', function () {
    $files = new Filesystem;
    $tempDir = sys_get_temp_dir().'/usim_perm_cfg_'.uniqid('', true);
    $files->makeDirectory($tempDir, 0755, true);
    $permissionConfigPath = $tempDir.'/permission.php';

    $previousTeams = config('permission.teams');
    $previousForeignKey = config('permission.column_names.team_foreign_key');

    try {
        Config::set('permission.teams', false);
        Config::set('permission.column_names.team_foreign_key', 'team_id');

        $registrar = app(PermissionRegistrar::class);
        $registrar->initializeCache();
        expect($registrar->teams)->toBeFalse();
        expect($registrar->teamsKey)->toBe('team_id');

        $publishedCalls = [];
        $lines = [];
        $manager = new InstallScaffoldingManager($files);

        $manager->ensureSpatiePermissionConfig(
            line: static function (string $message) use (&$lines): void {
                $lines[] = $message;
            },
            callSilently: static function (string $command, array $arguments) use (&$publishedCalls, $files, $permissionConfigPath): void {
                $publishedCalls[] = [$command, $arguments];
                $files->put($permissionConfigPath, <<<'PHP'
<?php

return [
    'column_names' => [
        'team_foreign_key' => 'team_id',
    ],
    'teams' => false,
];
PHP);
            },
            permissionConfigPath: $permissionConfigPath,
        );

        expect($publishedCalls)->toHaveCount(1);
        expect($publishedCalls[0][0])->toBe('vendor:publish');
        expect($publishedCalls[0][1])->toMatchArray([
            '--provider' => 'Spatie\\Permission\\PermissionServiceProvider',
            '--tag' => 'permission-config',
        ]);

        $written = $files->get($permissionConfigPath);
        expect($written)
            ->toContain("'teams' => true,")
            ->toContain("'team_foreign_key' => 'usim_unit_id',");

        expect(config('permission.teams'))->toBeTrue();
        expect(config('permission.column_names.team_foreign_key'))->toBe('usim_unit_id');
        expect($registrar->teams)->toBeTrue();
        expect($registrar->teamsKey)->toBe('usim_unit_id');
        expect(collect($lines)->some(fn (string $l): bool => str_contains($l, 'configured for USIM units')))->toBeTrue();
    } finally {
        Config::set('permission.teams', $previousTeams);
        Config::set('permission.column_names.team_foreign_key', $previousForeignKey);
        if (app()->resolved(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->initializeCache();
        }
        $files->deleteDirectory($tempDir);
    }
});

it('preserves custom team_foreign_key and remains idempotent when config/permission.php already exists', function () {
    $files = new Filesystem;
    $tempDir = sys_get_temp_dir().'/usim_perm_custom_'.uniqid('', true);
    $files->makeDirectory($tempDir, 0755, true);
    $permissionConfigPath = $tempDir.'/permission.php';

    $previousTeams = config('permission.teams');
    $previousForeignKey = config('permission.column_names.team_foreign_key');

    try {
        Config::set('permission.teams', false);
        Config::set('permission.column_names.team_foreign_key', 'org_unit_id');

        $files->put($permissionConfigPath, <<<'PHP'
<?php

return [
    'column_names' => [
        'team_foreign_key' => 'org_unit_id',
    ],
    'teams' => false,
];
PHP);

        $publishCalled = false;
        $manager = new InstallScaffoldingManager($files);

        $manager->ensureSpatiePermissionConfig(
            line: static function (string $message): void {},
            callSilently: static function () use (&$publishCalled): void {
                $publishCalled = true;
            },
            permissionConfigPath: $permissionConfigPath,
        );

        expect($publishCalled)->toBeFalse();
        expect($files->get($permissionConfigPath))
            ->toContain("'teams' => true,")
            ->toContain("'team_foreign_key' => 'org_unit_id',");
        expect(config('permission.teams'))->toBeTrue();
        expect(config('permission.column_names.team_foreign_key'))->toBe('org_unit_id');

        $secondRunLines = [];
        $manager->ensureSpatiePermissionConfig(
            line: static function (string $message) use (&$secondRunLines): void {
                $secondRunLines[] = $message;
            },
            callSilently: static function () use (&$publishCalled): void {
                $publishCalled = true;
            },
            permissionConfigPath: $permissionConfigPath,
        );

        expect($publishCalled)->toBeFalse();
        expect(collect($secondRunLines)->some(fn (string $l): bool => str_contains($l, 'already configured')))->toBeTrue();
    } finally {
        Config::set('permission.teams', $previousTeams);
        Config::set('permission.column_names.team_foreign_key', $previousForeignKey);
        if (app()->resolved(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->initializeCache();
        }
        $files->deleteDirectory($tempDir);
    }
});

it('ships only mandatory system units and one generic example unit in package config and lang stubs', function () {
    $packageConfig = require base_path('packages/idei/usim/config/usim.php');
    $unitSlugs = array_keys($packageConfig['units']['structure'] ?? []);

    expect($unitSlugs)->toBe(['main', 'lobby', 'general'])
        ->and($packageConfig['units']['structure']['main']['type'])->toBe('system')
        ->and($packageConfig['units']['structure']['lobby']['type'])->toBe('system')
        ->and($packageConfig['units']['structure']['general']['type'])->toBe('department')
        ->and($packageConfig['devices'] ?? [])->toBe([]);

    foreach (['es', 'en'] as $locale) {
        $unitLang = require base_path("packages/idei/usim/stubs/lang/{$locale}/unit.php");
        expect(array_keys($unitLang))->toBe(['main', 'lobby', 'general']);
    }
});

it('renders installation HomeStub and landing playbook blade view across all three developer topics', function () {
    $stubSource = (string) file_get_contents(base_path('packages/idei/usim/stubs/screens/HomeStub.php.stub'));
    $renderedPhp = str_replace('{{ namespace }}', 'Tests\\Fixtures\\InstallHomeCheck', $stubSource);

    $tempFile = sys_get_temp_dir().'/usim_home_stub_check_'.uniqid('', true).'.php';
    file_put_contents($tempFile, $renderedPhp);

    try {
        // Syntax check the generated Home.php stub
        $output = [];
        $exitCode = 0;
        exec('php -l '.escapeshellarg($tempFile).' 2>&1', $output, $exitCode);
        expect($exitCode)->toBe(0, implode("\n", $output));

        // Verify all 3 developer topics render cleanly from the package landing stub
        $bladePath = base_path('packages/idei/usim/stubs/views/landing.blade.php');
        $topics = [
            'users' => 'InteractsWithUsim',
            'cruds' => 'usim:crud --model=Project',
            'platform' => 'requirePermission',
        ];

        foreach ($topics as $topic => $expectedSnippet) {
            $html = view()->file($bladePath, [
                'topic' => $topic,
                'title' => 'My USIM App',
            ])->render();

            expect($html)
                ->toContain('class="wf"')
                ->toContain('html[data-theme="light"] .wf')
                ->toContain($expectedSnippet);
        }

        // Verify ES and EN landing translation stubs expose the same top-level keys
        $es = require base_path('packages/idei/usim/stubs/lang/es/landing.php');
        $en = require base_path('packages/idei/usim/stubs/lang/en/landing.php');

        expect(array_keys($es))->toBe(array_keys($en))
            ->and(array_keys($es['tabs']))->toBe(['users', 'cruds', 'platform'])
            ->and(array_keys($en['tabs']))->toBe(['users', 'cruds', 'platform']);
    } finally {
        @unlink($tempFile);
    }
});
