<?php

declare(strict_types=1);

use Idei\Usim\Console\Commands\Support\Install\InstallPlan;
use Idei\Usim\Console\Commands\Support\Install\InstallWebCommandRunner;
use Idei\Usim\Console\Commands\Support\Install\InstallWebStream;
use Idei\Usim\Console\Commands\Support\LocalWebSessionLauncher;
use Idei\Usim\Design\DesignSessionManager;
use Illuminate\Support\Facades\File;

it('blocks /_usim/install when environment is production or session token is invalid', function (): void {
    $previousEnv = app()->environment();

    try {
        // Invalid token when overlay is disabled -> 403
        config(['usim.design.overlay' => false]);
        app(DesignSessionManager::class)->revoke();
        $this->get('/_usim/install')->assertStatus(403);

        // Production environment -> 404
        app()->instance('env', 'production');
        $this->get('/_usim/install')->assertStatus(404);
    } finally {
        app()->instance('env', $previousEnv);
    }
});

it('streams Day-0 installer assets directly from package and blocks unknown asset names', function (): void {
    $token = app(DesignSessionManager::class)->createToken();

    try {
        $js = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->get('/_usim/install/assets/install-studio.js')
            ->assertOk();
        expect($js->headers->get('Content-Type'))->toContain('application/javascript');
        expect($js->getContent())->toContain('UsimInstallStudioModel');

        $css = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->get('/_usim/install/assets/install-studio.css')
            ->assertOk();
        expect($css->headers->get('Content-Type'))->toContain('text/css');

        $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->get('/_usim/install/assets/nonexistent.js')
            ->assertStatus(404);
    } finally {
        app(DesignSessionManager::class)->revoke();
    }
});

it('renders Install Studio, exposes state with presets/custom features, previews live diagrams, and links from /design', function (): void {
    config([
        'usim.install.features' => [
            'audit_log' => [
                'label' => 'Audit Log',
                'description' => 'Tracks user and device actions.',
                'default_enabled' => true,
                'env_key' => 'USIM_AUDIT_LOG_ENABLED',
                'config_key' => 'usim.audit_log.enabled',
            ],
        ],
    ]);

    $token = app(DesignSessionManager::class)->createToken();

    try {
        $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->get('/_usim/install')
            ->assertOk()
            ->assertSee('install-studio-app', false);

        $stateResp = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->getJson('/_usim/install/api/state?mode=day2')
            ->assertOk();

        expect($stateResp->json('mode'))->toBe('day2')
            ->and($stateResp->json('presets'))->toHaveCount(4)
            ->and(collect($stateResp->json('features'))->pluck('id')->all())->toContain('units', 'devices', 'audit_log')
            ->and($stateResp->json('preflight.spatie_teams'))->toBeTrue()
            ->and($stateResp->json('runtime'))->toHaveKeys(['os_family', 'start_command', 'mail_mode', 'mailpit_running', 'has_rr_cli', 'has_rr_binary', 'is_temporary_server'])
            ->and($stateResp->json('root_user'))->toHaveKeys(['first_name', 'last_name', 'username', 'email', 'has_password'])
            ->and($stateResp->json('root_user'))->not->toHaveKey('password')
            ->and($stateResp->json('cli_command'))->toContain('php artisan usim:install');

        $previewResp = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->postJson('/_usim/install/api/preview', [
                'plan' => [
                    'unit_mode' => 'none',
                    'registration_approval' => true,
                    'devices_enabled' => true,
                    'device_api_keys_enabled' => true,
                    'personal_devices_enabled' => true,
                    'i18n_management_enabled' => false,
                    'invitations_enabled' => false,
                    'username_enabled' => false,
                ],
            ])
            ->assertOk();

        $actorNames = collect($previewResp->json('diagram.actors'))->pluck('name')->all();
        $deviceNames = collect($previewResp->json('diagram.devices'))->pluck('name')->all();
        expect($actorNames)->toContain('guest', 'root', 'admin', 'user', 'registered')
            ->and($deviceNames)->toContain('smart_tv', 'sensor', 'personal_device')
            ->and($previewResp->json('cli_command'))->toContain('--with-approval')
            ->and($previewResp->json('cli_command'))->toContain('--with-devices')
            ->and($previewResp->json('cli_command'))->toContain('--with-device-api-keys')
            ->and($previewResp->json('cli_command'))->toContain('--with-personal-devices');

        // Day-2 link present inside Architecture Map (/design)
        $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->get('/design')
            ->assertOk()
            ->assertSee('dm-open-install-studio', false)
            ->assertSee('/_usim/install?mode=day2', false);
    } finally {
        app(DesignSessionManager::class)->revoke();
    }
});

it('applies Day-2 plan sync cleanly via POST /_usim/install/api/apply and restores workspace files', function (): void {
    $envPath = base_path('.env');
    $configPath = config_path('usim.php');
    $unitEnPath = lang_path('en/unit.php');
    $unitEsPath = lang_path('es/unit.php');
    $envBackup = File::exists($envPath) ? File::get($envPath) : null;
    $configBackup = File::exists($configPath) ? File::get($configPath) : null;
    $unitEnBackup = File::exists($unitEnPath) ? File::get($unitEnPath) : null;
    $unitEsBackup = File::exists($unitEsPath) ? File::get($unitEsPath) : null;

    $token = app(DesignSessionManager::class)->createToken();

    try {
        $resp = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->postJson('/_usim/install/api/apply', [
                'action' => 'sync',
                'plan' => [
                    'unit_mode' => 'none',
                    'registration_approval' => false,
                    'devices_enabled' => false,
                    'device_api_keys_enabled' => false,
                    'personal_devices_enabled' => false,
                    'i18n_management_enabled' => false,
                    'invitations_enabled' => false,
                    'username_enabled' => true,
                ],
            ])
            ->assertOk();

        expect($resp->json('applied'))->toBeTrue()
            ->and($resp->json('action'))->toBe('sync')
            ->and(config('usim.units.enabled'))->toBeFalse()
            ->and(config('usim.identity.username.enabled'))->toBeTrue()
            ->and(config('permission.teams'))->toBeTrue();
    } finally {
        app(DesignSessionManager::class)->revoke();
        if ($envBackup !== null) {
            File::put($envPath, $envBackup);
        }
        if ($configBackup !== null) {
            File::put($configPath, $configBackup);
        }
        if ($unitEnBackup !== null) {
            File::put($unitEnPath, $unitEnBackup);
        }
        if ($unitEsBackup !== null) {
            File::put($unitEsPath, $unitEsBackup);
        }
    }
});

it('launches signed Web Installer URL via php artisan usim:install --web --no-open', function (): void {
    try {
        $this->artisan('usim:install --web --no-open --no-serve')
            ->expectsOutputToContain('/_usim/install?token=')
            ->assertSuccessful();
    } finally {
        app(DesignSessionManager::class)->revoke();
    }
});

it('executes install action via CLI subprocess runner with root user overrides and returns output', function (): void {
    $envPath = base_path('.env');
    $configPath = config_path('usim.php');
    $envBackup = File::exists($envPath) ? File::get($envPath) : null;
    $configBackup = File::exists($configPath) ? File::get($configPath) : null;

    $captured = [
        'plan' => null,
        'root_user' => null,
        'force' => null,
        'sync_targets' => [],
    ];

    $fakeRunner = new class($captured) extends InstallWebCommandRunner
    {
        /** @param array<string, mixed> $captured */
        public function __construct(public array &$captured) {}

        public function runInstall(
            InstallPlan $plan,
            array $rootUser = [],
            bool $force = false,
            ?callable $onOutput = null,
        ): array {
            $this->captured['plan'] = $plan;
            $this->captured['root_user'] = $rootUser;
            $this->captured['force'] = $force;

            $line = "[1/17] Installing USIM scaffolding...\nUSIM installed successfully!\n";
            if ($onOutput !== null) {
                $onOutput($line);
            }

            return [
                'exit_code' => 0,
                'output' => $line,
                'command' => 'php artisan usim:install '.implode(' ', $plan->toCliArguments(force: $force)),
            ];
        }

        public function runSync(string $target = 'all', ?callable $onOutput = null): array
        {
            $this->captured['sync_targets'][] = $target;

            return [
                'exit_code' => 0,
                'output' => "Synced {$target}.",
            ];
        }
    };

    app()->instance(InstallWebCommandRunner::class, $fakeRunner);
    $token = app(DesignSessionManager::class)->createToken();

    try {
        $resp = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->postJson('/_usim/install/api/apply', [
                'action' => 'install',
                'force' => true,
                'plan' => [
                    'unit_mode' => 'none',
                    'registration_approval' => false,
                    'devices_enabled' => false,
                    'i18n_management_enabled' => false,
                    'invitations_enabled' => false,
                    'username_enabled' => true,
                ],
                'root_user' => [
                    'first_name' => 'Ada',
                    'last_name' => 'Lovelace',
                    'username' => '@Ada_Root',
                    'email' => 'ada@example.com',
                    'password' => 'SuperSecret123!',
                ],
            ])
            ->assertOk();

        expect($resp->json('applied'))->toBeTrue()
            ->and($resp->json('action'))->toBe('install')
            ->and($resp->json('exit_code'))->toBe(0)
            ->and($resp->json('output'))->toContain('USIM installed successfully!')
            ->and($resp->json('output'))->toContain('Synced roles.')
            ->and($resp->json('output'))->toContain('Synced units.')
            ->and($resp->json('command'))->toContain('--force')
            ->and($captured['force'])->toBeTrue()
            ->and($captured['sync_targets'])->toBe(['roles', 'units'])
            ->and($captured['root_user'])->toBe([
                'first_name' => 'Ada',
                'last_name' => 'Lovelace',
                'username' => 'ada_root',
                'email' => 'ada@example.com',
                'password' => 'SuperSecret123!',
            ]);
    } finally {
        app()->forgetInstance(InstallWebCommandRunner::class);
        app(DesignSessionManager::class)->revoke();
        if ($envBackup !== null) {
            File::put($envPath, $envBackup);
        }
        if ($configBackup !== null) {
            File::put($configPath, $configBackup);
        }
    }
});

it('validates root_user fields and reports non-zero CLI subprocess errors in install action', function (): void {
    $failingRunner = new class extends InstallWebCommandRunner
    {
        public function runInstall(
            InstallPlan $plan,
            array $rootUser = [],
            bool $force = false,
            ?callable $onOutput = null,
        ): array {
            return [
                'exit_code' => 1,
                'output' => 'Database does not exist.',
                'command' => 'php artisan usim:install --no-interaction',
            ];
        }
    };

    app()->instance(InstallWebCommandRunner::class, $failingRunner);
    $token = app(DesignSessionManager::class)->createToken();

    try {
        // Invalid email -> 422
        $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->postJson('/_usim/install/api/apply', [
                'action' => 'install',
                'plan' => ['unit_mode' => 'none'],
                'root_user' => ['email' => 'not-an-email'],
            ])
            ->assertStatus(422)
            ->assertJsonPath('applied', false);

        // Short password -> 422
        $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->postJson('/_usim/install/api/apply', [
                'action' => 'install',
                'plan' => ['unit_mode' => 'none'],
                'root_user' => ['password' => 'short'],
            ])
            ->assertStatus(422)
            ->assertJsonPath('applied', false);

        // Empty root_user is allowed (uses defaults) and propagates subprocess failure cleanly
        $failResp = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->postJson('/_usim/install/api/apply', [
                'action' => 'install',
                'plan' => ['unit_mode' => 'none'],
                'root_user' => [
                    'first_name' => '',
                    'last_name' => '',
                    'username' => '',
                    'email' => '',
                    'password' => '',
                ],
            ])
            ->assertStatus(500);

        expect($failResp->json('applied'))->toBeFalse()
            ->and($failResp->json('exit_code'))->toBe(1)
            ->and($failResp->json('output'))->toContain('Database does not exist.');
    } finally {
        app()->forgetInstance(InstallWebCommandRunner::class);
        app(DesignSessionManager::class)->revoke();
    }
});

it('streams terminal activity incrementally via InstallWebStream and builds exact CLI arguments', function (): void {
    $tempFile = sys_get_temp_dir().'/usim_web_stream_'.uniqid('', true).'.log';
    $stream = new InstallWebStream($tempFile);

    try {
        $stream->reset();
        $offset = 0;

        $stream->appendLine("\e[32mStep 1\e[0m");
        $first = $stream->readFromOffset($offset);
        expect($first)->toContain('Step 1')
            ->and(InstallWebStream::stripAnsi($first))->toBe("Step 1\n")
            ->and($stream->readFromOffset($offset))->toBe('');

        $stream->appendLine('Step 2');
        expect($stream->readFromOffset($offset))->toBe("Step 2\n");

        // Stream reset resets offset cleanly
        $stream->reset();
        $stream->appendLine('Fresh session');
        expect($stream->readFromOffset($offset))->toBe("Fresh session\n");
    } finally {
        @unlink($tempFile);
    }

    $plan = InstallPlan::fromArray([
        'unit_mode' => 'collaborative',
        'membership_policy' => 'invitation',
        'registration_approval' => false,
        'devices_enabled' => true,
        'device_api_keys_enabled' => true,
        'personal_devices_enabled' => false,
        'i18n_management_enabled' => false,
        'invitations_enabled' => true,
        'username_enabled' => true,
    ]);

    $args = $plan->toCliArguments(force: true);
    expect($args)->toContain(
        '--user-mode=collaborative',
        '--without-approval',
        '--with-devices',
        '--with-device-api-keys',
        '--without-personal-devices',
        '--membership-policy=invitation',
        '--force',
        '--no-interaction',
    );
});

it('blocks concurrent apply requests with 409 Conflict when execution lock is held', function (): void {
    $lockPath = storage_path('framework/usim-install-web.lock');
    File::ensureDirectoryExists(dirname($lockPath));
    $handle = fopen($lockPath, 'c+');
    expect($handle)->not->toBeFalse();
    /** @var resource $handle */
    expect(flock($handle, LOCK_EX | LOCK_NB))->toBeTrue();

    $token = app(DesignSessionManager::class)->createToken();

    try {
        $resp = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->postJson('/_usim/install/api/apply', [
                'action' => 'install',
                'plan' => ['unit_mode' => 'none'],
            ])
            ->assertStatus(409);

        expect($resp->json('applied'))->toBeFalse()
            ->and($resp->json('message'))->toContain('already in progress');
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
        @unlink($lockPath);
        app(DesignSessionManager::class)->revoke();
    }
});

it('finds an available localhost port and rejects unresponsive servers when probing', function (): void {
    $freePort = LocalWebSessionLauncher::findAvailableLocalPort('127.0.0.1', 49152, 25);

    expect($freePort)->toBeInt()
        ->and($freePort)->toBeGreaterThanOrEqual(49152)
        ->and(LocalWebSessionLauncher::probeUsimInstallerServer('127.0.0.1', (int) $freePort, 'invalid-token'))->toBeFalse();
});

it('persists local mail_mode (log vs mailpit) and triggers temporary server shutdown via API', function (): void {
    $envPath = base_path('.env');
    $configPath = config_path('usim.php');
    $unitEnPath = lang_path('en/unit.php');
    $unitEsPath = lang_path('es/unit.php');
    $envBackup = File::exists($envPath) ? File::get($envPath) : null;
    $configBackup = File::exists($configPath) ? File::get($configPath) : null;
    $unitEnBackup = File::exists($unitEnPath) ? File::get($unitEnPath) : null;
    $unitEsBackup = File::exists($unitEsPath) ? File::get($unitEsPath) : null;

    $tempStreamPath = sys_get_temp_dir().'/usim_web_shutdown_'.uniqid('', true).'.log';
    $stream = new InstallWebStream($tempStreamPath);
    $stream->reset(temporaryServer: true);
    app()->instance(InstallWebStream::class, $stream);

    $token = app(DesignSessionManager::class)->createToken();

    try {
        // Invalid mail_mode -> 422
        $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->postJson('/_usim/install/api/apply', [
                'action' => 'sync',
                'plan' => ['unit_mode' => 'none'],
                'mail_mode' => 'invalid_driver',
            ])
            ->assertStatus(422)
            ->assertJsonPath('applied', false);

        // Valid mail_mode=log persists MAIL_MAILER=log
        $syncResp = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->postJson('/_usim/install/api/apply', [
                'action' => 'sync',
                'plan' => ['unit_mode' => 'none'],
                'mail_mode' => 'log',
            ])
            ->assertOk();

        expect($syncResp->json('applied'))->toBeTrue()
            ->and($syncResp->json('runtime.mail_mode'))->toBe('log')
            ->and($syncResp->json('runtime.is_temporary_server'))->toBeTrue()
            ->and(File::get($envPath))->toContain('MAIL_MAILER=log');

        // Shutdown endpoint sets shutdown signal file cleanly
        expect($stream->isShutdownRequested())->toBeFalse();

        $shutdownResp = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->postJson('/_usim/install/api/shutdown')
            ->assertOk();

        expect($shutdownResp->json('stopping'))->toBeTrue()
            ->and($shutdownResp->json('temporary_server'))->toBeTrue()
            ->and($stream->isShutdownRequested())->toBeTrue();
    } finally {
        $stream->clearSession();
        @unlink($tempStreamPath);
        app()->forgetInstance(InstallWebStream::class);
        app(DesignSessionManager::class)->revoke();
        if ($envBackup !== null) {
            File::put($envPath, $envBackup);
        }
        if ($configBackup !== null) {
            File::put($configPath, $configBackup);
        }
        if ($unitEnBackup !== null) {
            File::put($unitEnPath, $unitEnBackup);
        }
        if ($unitEsBackup !== null) {
            File::put($unitEsPath, $unitEsBackup);
        }
    }
});
