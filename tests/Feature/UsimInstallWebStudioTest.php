<?php

declare(strict_types=1);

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
