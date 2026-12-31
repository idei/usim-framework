<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Install;

use Idei\Usim\Console\Commands\Support\InstallEnvironmentManager;
use Idei\Usim\Console\Commands\Support\InstallMigrationStatusChecker;
use Idei\Usim\Console\Commands\Support\InstallStateManager;
use Idei\Usim\Console\Commands\Support\LocalWebSessionLauncher;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Filesystem\Filesystem;

/**
 * Inspects current environment/config state and supplies curated archetype presets
 * for both Day-0 installation and Day-2 visual access/feature reconfiguration.
 */
final class InstallPlanStateReader
{
    public function __construct(
        private readonly Filesystem $files = new Filesystem,
        private readonly ?InstallMigrationStatusChecker $migrationChecker = null,
        private readonly ?InstallStateManager $stateManager = null,
    ) {}

    /**
     * @return array{
     *     installed: bool,
     *     env_exists: bool,
     *     config_published: bool,
     *     db_connected: bool,
     *     db_issue: ?string,
     *     spatie_teams: bool
     * }
     */
    public function preflight(): array
    {
        $configPublished = $this->files->isFile(config_path('usim.php'));
        $envExists = $this->files->isFile(base_path('.env'));

        $stateMgr = $this->stateManager ?? app(InstallStateManager::class);
        $state = $stateMgr->read();
        $webRoutesPath = base_path('routes/web.php');
        $routesInstalled = $this->files->isFile($webRoutesPath)
            && str_contains($this->files->get($webRoutesPath), 'ui.catchall');
        $installed = $configPublished && ($state !== null
            ? ($state['status'] ?? '') === 'completed'
            : $routesInstalled);

        $dbConnected = false;
        $dbIssue = null;
        try {
            $checker = $this->migrationChecker ?? app(InstallMigrationStatusChecker::class);
            $assessment = $checker->assessConnectivity();
            $dbConnected = $assessment['exists'];
            $dbIssue = $assessment['issue'];
        } catch (\Throwable $e) {
            $dbConnected = false;
            $dbIssue = $e->getMessage();
        }

        return [
            'installed' => $installed,
            'env_exists' => $envExists,
            'config_published' => $configPublished,
            'db_connected' => $dbConnected,
            'db_issue' => $dbIssue,
            'spatie_teams' => (bool) config('permission.teams', true),
        ];
    }

    /**
     * @return array{first_name: string, last_name: string, username: string, email: string, has_password: bool}
     */
    public function rootUserDefaults(): array
    {
        return (new InstallEnvironmentManager($this->files))->readRootUserDefaults();
    }

    /**
     * Detect local runtime tooling (launcher scripts, RoadRunner binary, Mailpit status,
     * and whether `/_usim/install` is running on a temporary installer server) to guide
     * post-install next steps in both Web UI and terminal.
     *
     * @return array{
     *     os_family: string,
     *     has_usim_ps1: bool,
     *     has_usim_sh: bool,
     *     has_rr_cli: bool,
     *     has_rr_binary: bool,
     *     rr_binary_name: string,
     *     start_command: string,
     *     mail_mailer: string,
     *     mail_mode: 'mailpit'|'log',
     *     mail_host: string,
     *     mail_port: int,
     *     mailpit_running: bool,
     *     is_temporary_server: bool,
     *     app_url: string
     * }
     */
    public function runtimeStatus(?InstallWebStream $stream = null): array
    {
        $isWindows = PHP_OS_FAMILY === 'Windows';
        $hasUsimPs1 = $this->files->isFile(base_path('usim.ps1'));
        $hasUsimSh = $this->files->isFile(base_path('usim.sh'));
        $hasRrCli = $this->files->isFile(base_path('vendor/bin/rr'));
        $rrBinaryName = $isWindows ? 'rr.exe' : 'rr';
        $hasRrBinary = $this->files->isFile(base_path($rrBinaryName));

        $startCommand = match (true) {
            $isWindows && $hasUsimPs1 => '.\\usim.ps1 -OpenBrowser',
            ! $isWindows && $hasUsimSh => './usim.sh --open-browser',
            $hasUsimSh => './usim.sh --open-browser',
            $hasUsimPs1 => '.\\usim.ps1 -OpenBrowser',
            default => 'php artisan serve',
        };

        $mail = (new InstallEnvironmentManager($this->files))->readLocalMailConfig();
        $mailpitRunning = false;
        if (! app()->environment('testing')
            && in_array(strtolower($mail['host']), ['127.0.0.1', 'localhost', '::1'], true)
        ) {
            $mailpitRunning = LocalWebSessionLauncher::isServerListening(
                strtolower($mail['host']) === 'localhost' ? '127.0.0.1' : $mail['host'],
                $mail['port']
            );
        }

        $rawAppUrl = config('app.url', 'http://localhost:8000');
        $appUrl = is_string($rawAppUrl) && trim($rawAppUrl) !== '' ? rtrim(trim($rawAppUrl), '/') : 'http://localhost:8000';
        $webStream = $stream ?? app(InstallWebStream::class);

        return [
            'os_family' => PHP_OS_FAMILY,
            'has_usim_ps1' => $hasUsimPs1,
            'has_usim_sh' => $hasUsimSh,
            'has_rr_cli' => $hasRrCli,
            'has_rr_binary' => $hasRrBinary,
            'rr_binary_name' => $rrBinaryName,
            'start_command' => $startCommand,
            'mail_mailer' => $mail['mailer'],
            'mail_mode' => $mail['mode'],
            'mail_host' => $mail['host'],
            'mail_port' => $mail['port'],
            'mailpit_running' => $mailpitRunning,
            'is_temporary_server' => $webStream->isTemporaryServerSession(),
            'app_url' => $appUrl,
        ];
    }

    /**
     * @return list<array{
     *     id: string,
     *     label: string,
     *     description: string,
     *     icon: string,
     *     plan: array<string, mixed>
     * }>
     */
    public function presets(): array
    {
        $simple = new InstallPlan(
            unitMode: InstallPlan::UNIT_MODE_NONE,
            registrationApproval: false,
            devicesEnabled: false,
            i18nManagementEnabled: false,
            invitationsEnabled: false,
            usernameEnabled: false,
            roles: InstallPlan::buildDefaultRoles(InstallPlan::UNIT_MODE_NONE, false, false, false),
            permissions: InstallPlan::buildDefaultPermissions(),
            deviceApiKeysEnabled: false,
            personalDevicesEnabled: false,
        );

        $collaborative = new InstallPlan(
            unitMode: InstallPlan::UNIT_MODE_COLLABORATIVE,
            registrationApproval: false,
            devicesEnabled: false,
            i18nManagementEnabled: false,
            invitationsEnabled: true,
            usernameEnabled: true,
            membershipPolicy: 'invitation',
            roles: InstallPlan::buildDefaultRoles(InstallPlan::UNIT_MODE_COLLABORATIVE, false, false, false),
            permissions: InstallPlan::buildDefaultPermissions(),
            deviceApiKeysEnabled: false,
            personalDevicesEnabled: false,
        );

        $institutional = new InstallPlan(
            unitMode: InstallPlan::UNIT_MODE_INSTITUTIONAL,
            registrationApproval: true,
            devicesEnabled: false,
            i18nManagementEnabled: false,
            invitationsEnabled: true,
            usernameEnabled: false,
            roles: InstallPlan::buildDefaultRoles(InstallPlan::UNIT_MODE_INSTITUTIONAL, true, false, false),
            permissions: InstallPlan::buildDefaultPermissions(),
            deviceApiKeysEnabled: false,
            personalDevicesEnabled: false,
        );

        $iotAssistive = new InstallPlan(
            unitMode: InstallPlan::UNIT_MODE_NONE,
            registrationApproval: false,
            devicesEnabled: true,
            i18nManagementEnabled: false,
            invitationsEnabled: false,
            usernameEnabled: false,
            roles: InstallPlan::buildDefaultRoles(InstallPlan::UNIT_MODE_NONE, false, true, false),
            permissions: InstallPlan::buildDefaultPermissions(),
            deviceApiKeysEnabled: true,
            personalDevicesEnabled: true,
        );

        return [
            [
                'id' => 'simple',
                'label' => 'Simple App',
                'description' => 'No visible groups (system `main` with teams=true), direct access, minimal roles.',
                'icon' => '⚡',
                'plan' => $simple->toArray(),
            ],
            [
                'id' => 'collaborative',
                'label' => 'Collaborative Teams',
                'description' => 'User-created RBAC units, invitation workflow, and @username privacy handles.',
                'icon' => '🤝',
                'plan' => $collaborative->toArray(),
            ],
            [
                'id' => 'institutional',
                'label' => 'Institutional + Approval',
                'description' => 'Predefined organizational units with lobby approval and Registered waiting screen.',
                'icon' => '🏛',
                'plan' => $institutional->toArray(),
            ],
            [
                'id' => 'iot_assistive',
                'label' => 'IoT & Assistive Devices',
                'description' => 'Single-unit app with headless IoT API keys and user-bound VR/assistive devices.',
                'icon' => '📡',
                'plan' => $iotAssistive->toArray(),
            ],
        ];
    }

    public function currentPlanFromConfig(): InstallPlan
    {
        $unitsPolicy = UsimConfig::unitsPolicy();
        $devicesPolicy = UsimConfig::devicesPolicy();

        $unitMode = ! $unitsPolicy->enabled
            ? InstallPlan::UNIT_MODE_NONE
            : ($unitsPolicy->isSelfManagedEnabled()
                ? InstallPlan::UNIT_MODE_COLLABORATIVE
                : InstallPlan::UNIT_MODE_INSTITUTIONAL);

        $rawRoles = config('usim.roles', []);
        /** @var array<string, array<string, mixed>> $roles */
        $roles = [];
        if (is_array($rawRoles)) {
            foreach ($rawRoles as $k => $v) {
                if (is_string($k) && is_array($v)) {
                    /** @var array<string, mixed> $typed */
                    $typed = $v;
                    $roles[$k] = $typed;
                }
            }
        }

        $registrationApproval = $unitsPolicy->usesLobby()
            || config('usim.default_registering_role') === 'registered'
            || isset($roles['registered']);

        $rawPermissions = config('usim.permissions', []);
        /** @var array<string, array<string, mixed>> $permissions */
        $permissions = [];
        if (is_array($rawPermissions)) {
            foreach ($rawPermissions as $k => $v) {
                if (is_string($k) && is_array($v)) {
                    /** @var array<string, mixed> $typed */
                    $typed = $v;
                    $permissions[$k] = $typed;
                }
            }
        }

        if ($roles === []) {
            $roles = InstallPlan::buildDefaultRoles(
                unitMode: $unitMode,
                registrationApproval: $registrationApproval,
                devicesEnabled: $devicesPolicy->enabled,
                i18nManagementEnabled: UsimConfig::i18nManagementEnabled(),
            );
        }

        if ($permissions === []) {
            $permissions = InstallPlan::buildDefaultPermissions();
        }

        $extraFeatures = [];
        foreach ((new InstallFeatureRegistry)->customFeatures() as $id => $descriptor) {
            $cfgKey = $descriptor->configKeys[0] ?? null;
            $extraFeatures[$id] = $cfgKey !== null ? (bool) config($cfgKey, $descriptor->defaultEnabled) : $descriptor->defaultEnabled;
        }

        return new InstallPlan(
            unitMode: $unitMode,
            registrationApproval: $registrationApproval,
            devicesEnabled: $devicesPolicy->enabled,
            i18nManagementEnabled: UsimConfig::i18nManagementEnabled(),
            invitationsEnabled: UsimConfig::invitationsEnabled(),
            usernameEnabled: UsimConfig::identity()->username->enabled,
            membershipPolicy: $unitsPolicy->selfManaged->membershipPolicy->value,
            roles: $roles,
            permissions: $permissions,
            extraFeatures: $extraFeatures,
            deviceApiKeysEnabled: $devicesPolicy->apiKeysEnabled,
            personalDevicesEnabled: $devicesPolicy->personalDevicesEnabled,
        );
    }
}
