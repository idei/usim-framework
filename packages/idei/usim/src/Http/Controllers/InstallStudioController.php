<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Controllers;

use Idei\Usim\Console\Commands\Support\Install\InstallFeatureRegistry;
use Idei\Usim\Console\Commands\Support\Install\InstallPlan;
use Idei\Usim\Console\Commands\Support\Install\InstallPlanStateReader;
use Idei\Usim\Console\Commands\Support\Install\InstallWebCommandRunner;
use Idei\Usim\Console\Commands\Support\Install\InstallWebStream;
use Idei\Usim\Console\Commands\Support\InstallEnvironmentManager;
use Idei\Usim\Console\Commands\Support\InstallUserPolicyConfigurator;
use Idei\Usim\Services\Units\UnitsSyncService;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Idei\Usim\Support\UsersSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Local-only Web Installer & Day-2 Access/Features Modeler (`/_usim/install`).
 *
 * Protected by `EnsureLocalDesignSession` (local/testing env + loopback + session token).
 * Streams its own CSS/JS assets directly from the package so it renders even on Day-0
 * before `vendor:publish --tag=usim-assets` has run.
 */
final class InstallStudioController extends Controller
{
    /** @var array<string, array{path: string, mime: string}> */
    private const ALLOWED_ASSETS = [
        'ui-theme-tokens.css' => ['path' => 'css/ui-theme-tokens.css', 'mime' => 'text/css; charset=utf-8'],
        'install-studio.css' => ['path' => 'css/install-studio.css', 'mime' => 'text/css; charset=utf-8'],
        'install-studio.js' => ['path' => 'js/install-studio.js', 'mime' => 'application/javascript; charset=utf-8'],
    ];

    public function show(
        Request $request,
        InstallPlanStateReader $stateReader,
        InstallWebStream $stream,
    ): View {
        $preflight = $stateReader->preflight();
        $modeQuery = $request->query('mode');
        $mode = ($modeQuery === 'day2' || ($modeQuery !== 'install' && $preflight['installed']))
            ? 'day2'
            : 'install';

        if (! app()->environment('testing')) {
            $modeLabel = $mode === 'day2' ? 'Day-2 Config' : 'Day-0 Setup';
            $stream->appendLine("→ Web Installer opened in browser ({$modeLabel}).");
        }

        return view('usim::install-studio', [
            'csrfToken' => csrf_token(),
            'mode' => $mode,
            'assetBase' => '/_usim/install/assets',
            'boot' => [
                'mode' => $mode,
                'csrfToken' => csrf_token(),
                'apiBase' => '/_usim/install/api',
                'assetBase' => '/_usim/install/assets',
                'mapUrl' => '/design',
            ],
        ]);
    }

    public function asset(string $file): Response
    {
        $meta = self::ALLOWED_ASSETS[$file] ?? null;
        if ($meta === null) {
            abort(404);
        }

        $absolutePath = dirname(__DIR__, 3).'/resources/assets/'.$meta['path'];
        if (! is_file($absolutePath)) {
            abort(404);
        }

        return response((string) file_get_contents($absolutePath), 200, [
            'Content-Type' => $meta['mime'],
            'Cache-Control' => 'no-cache',
        ]);
    }

    public function state(
        Request $request,
        InstallPlanStateReader $stateReader,
        InstallFeatureRegistry $registry,
        InstallWebStream $stream,
    ): JsonResponse {
        $preflight = $stateReader->preflight();
        $modeQuery = $request->query('mode');
        $mode = ($modeQuery === 'day2' || ($modeQuery !== 'install' && $preflight['installed']))
            ? 'day2'
            : 'install';

        $plan = $stateReader->currentPlanFromConfig();

        return response()->json([
            'mode' => $mode,
            'preflight' => $preflight,
            'runtime' => $stateReader->runtimeStatus($stream),
            'root_user' => $stateReader->rootUserDefaults(),
            'presets' => $stateReader->presets(),
            'features' => $registry->toArray(),
            'plan' => $plan->toArray(),
            'cli_command' => $plan->toCliCommand(),
            'diagram' => $plan->toUseCaseDiagram(),
            'env_preview' => $plan->toEnvVariables($registry),
        ]);
    }

    public function shutdown(InstallWebStream $stream): JsonResponse
    {
        $isTemporary = $stream->isTemporaryServerSession();
        $this->logStreamLine($stream, '→ Finish & Stop requested from Web Installer.');
        $stream->requestShutdown();

        return response()->json([
            'stopping' => true,
            'temporary_server' => $isTemporary,
        ]);
    }

    public function preview(Request $request, InstallFeatureRegistry $registry): JsonResponse
    {
        $rawPlan = $request->input('plan');
        if (! is_array($rawPlan)) {
            return response()->json(['error' => 'A valid `plan` object is required.'], 422);
        }

        $plan = InstallPlan::fromArray($rawPlan);

        return response()->json([
            'plan' => $plan->toArray(),
            'cli_command' => $plan->toCliCommand(),
            'diagram' => $plan->toUseCaseDiagram(),
            'env_preview' => $plan->toEnvVariables($registry),
        ]);
    }

    public function apply(
        Request $request,
        InstallFeatureRegistry $registry,
        InstallPlanStateReader $stateReader,
        InstallUserPolicyConfigurator $configurator,
        InstallWebCommandRunner $runner,
        InstallWebStream $stream,
        InstallEnvironmentManager $environmentManager,
    ): JsonResponse {
        $rawPlan = $request->input('plan');
        if (! is_array($rawPlan)) {
            return response()->json(['applied' => false, 'message' => 'A valid `plan` object is required.'], 422);
        }

        [$rootUser, $rootError] = $this->parseAndValidateRootUser($request->input('root_user'));
        if ($rootError !== null) {
            return response()->json(['applied' => false, 'message' => $rootError], 422);
        }

        $rawMailMode = $request->input('mail_mode');
        $mailMode = null;
        if (is_string($rawMailMode) && trim($rawMailMode) !== '') {
            $normalizedMailMode = strtolower(trim($rawMailMode));
            if (! in_array($normalizedMailMode, ['mailpit', 'log'], true)) {
                return response()->json(['applied' => false, 'message' => 'Invalid mail_mode. Supported values: mailpit, log.'], 422);
            }
            $mailMode = $normalizedMailMode;
        }

        $plan = InstallPlan::fromArray($rawPlan);
        $rawAction = $request->input('action');
        $action = is_string($rawAction) && in_array($rawAction, ['sync', 'install'], true)
            ? $rawAction
            : ($stateReader->preflight()['installed'] ? 'sync' : 'install');

        $force = (bool) $request->boolean('force');

        $lockHandle = $this->acquireExecutionLock();
        if ($lockHandle === false) {
            $busyMessage = 'An installation or sync operation is already in progress. Please wait for it to finish.';
            $this->logStreamLine($stream, "! {$busyMessage}");

            return response()->json([
                'applied' => false,
                'action' => $action,
                'message' => $busyMessage,
            ], 409);
        }

        try {
            if ($action === 'install') {
                return $this->executeInstallAction(
                    plan: $plan,
                    rootUser: $rootUser,
                    mailMode: $mailMode,
                    force: $force,
                    registry: $registry,
                    stateReader: $stateReader,
                    configurator: $configurator,
                    runner: $runner,
                    stream: $stream,
                    environmentManager: $environmentManager,
                );
            }

            return $this->executeSyncAction(
                plan: $plan,
                rootUser: $rootUser,
                mailMode: $mailMode,
                registry: $registry,
                stateReader: $stateReader,
                configurator: $configurator,
                stream: $stream,
                environmentManager: $environmentManager,
            );
        } finally {
            $this->releaseExecutionLock($lockHandle);
        }
    }

    /**
     * @param  array{first_name?: string, last_name?: string, username?: string, email?: string, password?: string}  $rootUser
     */
    private function executeInstallAction(
        InstallPlan $plan,
        array $rootUser,
        ?string $mailMode,
        bool $force,
        InstallFeatureRegistry $registry,
        InstallPlanStateReader $stateReader,
        InstallUserPolicyConfigurator $configurator,
        InstallWebCommandRunner $runner,
        InstallWebStream $stream,
        InstallEnvironmentManager $environmentManager,
    ): JsonResponse {
        $displayCommand = 'php artisan usim:install '.implode(' ', $plan->toCliArguments(force: $force));

        $this->logStreamLine($stream, '');
        $this->logStreamLine($stream, str_repeat('─', 64));
        $this->logStreamLine($stream, "▶ Executing: {$displayCommand}");
        $this->logRootUserSummary($stream, $rootUser);
        $this->logStreamLine($stream, str_repeat('─', 64));

        $combinedOutput = '';

        try {
            $result = $runner->runInstall(
                plan: $plan,
                rootUser: $rootUser,
                force: $force,
                onOutput: function (string $chunk) use ($stream): void {
                    if (! app()->environment('testing')) {
                        $stream->append($chunk);
                    }
                },
            );

            $exitCode = $result['exit_code'];
            $combinedOutput = $result['output'];

            if ($exitCode === 0) {
                $this->logStreamLine($stream, '');
                $this->logStreamLine($stream, '▶ Applying visual plan customizations (.env & config/usim.php)...');
                $configurator->applyPlan($plan, base_path('.env'), config_path('usim.php'));
                $this->logStreamLine($stream, '  ✓ Visual plan persisted to .env and config/usim.php');

                if ($mailMode !== null) {
                    $envPath = $environmentManager->resolveEnvPath(true, static function (): void {}) ?? base_path('.env');
                    $environmentManager->applyLocalMailDriver($envPath, $mailMode, function (string $msg) use ($stream, &$combinedOutput): void {
                        $this->logStreamLine($stream, $msg);
                        $combinedOutput = rtrim($combinedOutput)."\n".$msg;
                    });
                }

                $syncRoles = $runner->runSync('roles', function (string $chunk) use ($stream): void {
                    if (! app()->environment('testing')) {
                        $stream->append($chunk);
                    }
                });
                $syncUnits = $runner->runSync('units', function (string $chunk) use ($stream): void {
                    if (! app()->environment('testing')) {
                        $stream->append($chunk);
                    }
                });

                $extraSyncOutput = trim($syncRoles['output']."\n".$syncUnits['output']);
                if ($extraSyncOutput !== '') {
                    $combinedOutput = rtrim($combinedOutput)."\n\n".$extraSyncOutput;
                }

                $this->logStreamLine($stream, '✓ USIM installation completed successfully (exit code 0).');
                $this->logStreamLine($stream, '');
            } else {
                $this->logStreamLine($stream, '');
                $this->logStreamLine($stream, "✗ USIM installation exited with errors (exit code {$exitCode}).");
                $this->logStreamLine($stream, '');
            }
        } catch (\Throwable $e) {
            $errorMsg = 'Unexpected error running usim:install: '.$e->getMessage();
            $this->logStreamLine($stream, "✗ {$errorMsg}");

            return response()->json([
                'applied' => false,
                'action' => 'install',
                'exit_code' => 1,
                'command' => $displayCommand,
                'output' => $combinedOutput !== '' ? $combinedOutput."\n".$errorMsg : $errorMsg,
                'preflight' => $stateReader->preflight(),
                'runtime' => $stateReader->runtimeStatus($stream),
                'root_user' => $stateReader->rootUserDefaults(),
                'plan' => $plan->toArray(),
                'cli_command' => $plan->toCliCommand(),
                'diagram' => $plan->toUseCaseDiagram(),
                'env_preview' => $plan->toEnvVariables($registry),
                'message' => $errorMsg,
            ], 500);
        }

        return response()->json([
            'applied' => $exitCode === 0,
            'action' => 'install',
            'exit_code' => $exitCode,
            'command' => $displayCommand,
            'output' => $combinedOutput,
            'preflight' => $stateReader->preflight(),
            'runtime' => $stateReader->runtimeStatus($stream),
            'root_user' => $stateReader->rootUserDefaults(),
            'plan' => $plan->toArray(),
            'cli_command' => $plan->toCliCommand(),
            'diagram' => $plan->toUseCaseDiagram(),
            'env_preview' => $plan->toEnvVariables($registry),
            'message' => $exitCode === 0
                ? 'USIM installation completed successfully.'
                : "USIM installation exited with errors (exit code {$exitCode}).",
        ], $exitCode === 0 ? 200 : 500);
    }

    /**
     * @param  array{first_name?: string, last_name?: string, username?: string, email?: string, password?: string}  $rootUser
     */
    private function executeSyncAction(
        InstallPlan $plan,
        array $rootUser,
        ?string $mailMode,
        InstallFeatureRegistry $registry,
        InstallPlanStateReader $stateReader,
        InstallUserPolicyConfigurator $configurator,
        InstallWebStream $stream,
        InstallEnvironmentManager $environmentManager,
    ): JsonResponse {
        $outputLines = [];
        $recordLine = function (string $line) use ($stream, &$outputLines): void {
            $outputLines[] = $line;
            $this->logStreamLine($stream, $line);
        };

        $this->logStreamLine($stream, '');
        $recordLine('▶ Applying Day-2 configuration & synchronizing roles/units...');

        $configurator->applyPlan($plan, base_path('.env'), config_path('usim.php'));
        $recordLine('  ✓ Saved plan to .env and config/usim.php');

        if ($mailMode !== null) {
            $envPath = $environmentManager->resolveEnvPath(true, static function (): void {}) ?? base_path('.env');
            $environmentManager->applyLocalMailDriver($envPath, $mailMode, $recordLine);
        }

        $rootUpdated = false;
        if ($rootUser !== [] && $this->hasRootUserChanges($rootUser, $stateReader->rootUserDefaults())) {
            $envPath = $environmentManager->resolveEnvPath(true, static function (): void {}) ?? base_path('.env');
            $persisted = $environmentManager->promptAndPersistRootUserEnv(
                envPath: $envPath,
                interactive: false,
                ask: static fn (string $q, string $default): string => $default,
                secret: static fn (string $q): string => '',
                error: static function (string $msg) use ($recordLine): void {
                    $recordLine("  ✗ {$msg}");
                },
                line: static function (string $msg) use ($recordLine): void {
                    $recordLine(InstallWebStream::stripAnsi(strip_tags($msg)));
                },
                overrides: $rootUser,
            );
            if ($persisted !== []) {
                config([
                    'usim.users.root.first_name' => $persisted['first_name'] ?? 'Root',
                    'usim.users.root.last_name' => $persisted['last_name'] ?? 'User',
                    'usim.users.root.username' => $persisted['username'] ?? 'root',
                    'usim.users.root.email' => $persisted['email'] ?? 'root@example.com',
                    'usim.users.root.password' => $persisted['password'] ?? '',
                ]);
                $rootUpdated = true;
            }
        }

        $syncStatus = $this->syncAccessAndUnits($recordLine, $rootUpdated);
        $recordLine('✓ Configuration saved and synchronized.');
        $this->logStreamLine($stream, '');

        return response()->json([
            'applied' => true,
            'action' => 'sync',
            'exit_code' => 0,
            'output' => implode("\n", $outputLines),
            'preflight' => $stateReader->preflight(),
            'runtime' => $stateReader->runtimeStatus($stream),
            'root_user' => $stateReader->rootUserDefaults(),
            'plan' => $plan->toArray(),
            'cli_command' => $plan->toCliCommand(),
            'diagram' => $plan->toUseCaseDiagram(),
            'env_preview' => $plan->toEnvVariables($registry),
            'sync' => $syncStatus,
            'message' => 'Configuration saved and roles/units synchronized.',
        ]);
    }

    /**
     * @return array{0: array{first_name?: string, last_name?: string, username?: string, email?: string, password?: string}, 1: ?string}
     */
    private function parseAndValidateRootUser(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [[], null];
        }

        /** @var array{first_name?: string, last_name?: string, username?: string, email?: string, password?: string} $parsed */
        $parsed = [];

        foreach (['first_name', 'last_name', 'username', 'email', 'password'] as $field) {
            $value = $raw[$field] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $parsed[$field] = trim($value);
            }
        }

        if (isset($parsed['username'])) {
            $normalizedUsername = strtolower(ltrim($parsed['username'], '@'));
            if (preg_match('/^[a-z0-9][a-z0-9_]{1,29}$/', $normalizedUsername) !== 1) {
                return [[], 'Root username must be 2–30 characters (letters, numbers, underscores).'];
            }
            $parsed['username'] = $normalizedUsername;
        }

        if (isset($parsed['email']) && ! filter_var($parsed['email'], FILTER_VALIDATE_EMAIL)) {
            return [[], 'Please provide a valid root email address.'];
        }

        if (isset($parsed['password'])) {
            if (strtoupper($parsed['password']) === 'CHANGE_ME') {
                return [[], 'Root password cannot be CHANGE_ME.'];
            }
            if (mb_strlen($parsed['password']) < 8) {
                return [[], 'Root password must be at least 8 characters.'];
            }
        }

        return [$parsed, null];
    }

    /**
     * @param  array{first_name?: string, last_name?: string, username?: string, email?: string, password?: string}  $submitted
     * @param  array{first_name: string, last_name: string, username: string, email: string, has_password: bool}  $current
     */
    private function hasRootUserChanges(array $submitted, array $current): bool
    {
        if (isset($submitted['password']) && $submitted['password'] !== '') {
            return true;
        }

        foreach (['first_name', 'last_name', 'username', 'email'] as $field) {
            if (isset($submitted[$field]) && $submitted[$field] !== $current[$field]) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{first_name?: string, last_name?: string, username?: string, email?: string, password?: string}  $rootUser
     */
    private function logRootUserSummary(InstallWebStream $stream, array $rootUser): void
    {
        if ($rootUser === []) {
            $this->logStreamLine($stream, '  Root user: using defaults from .env / config');

            return;
        }

        $name = trim(($rootUser['first_name'] ?? 'default').' '.($rootUser['last_name'] ?? ''));
        $username = isset($rootUser['username']) ? '@'.$rootUser['username'] : 'default';
        $email = $rootUser['email'] ?? 'default';
        $pwdMode = isset($rootUser['password']) ? 'custom password' : 'keep existing / auto-generate';

        $this->logStreamLine($stream, "  Root user: {$name} ({$username}, {$email}) · password: {$pwdMode}");
    }

    private function logStreamLine(InstallWebStream $stream, string $line): void
    {
        if (! app()->environment('testing')) {
            $stream->appendLine($line);
        }
    }

    /**
     * Acquire a non-blocking exclusive file lock to prevent concurrent install/sync runs.
     *
     * @return resource|false
     */
    private function acquireExecutionLock(): mixed
    {
        $lockPath = storage_path('framework/usim-install-web.lock');
        $dir = dirname($lockPath);
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $handle = @fopen($lockPath, 'c+');
        if ($handle === false) {
            return false;
        }

        if (! @flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return false;
        }

        return $handle;
    }

    /**
     * @param  resource  $handle
     */
    private function releaseExecutionLock(mixed $handle): void
    {
        if (is_resource($handle)) {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }

    /**
     * @param  callable(string): void  $recordLine
     * @return array{roles_synced: bool, units_synced: bool, users_synced: bool, errors: list<string>}
     */
    private function syncAccessAndUnits(callable $recordLine, bool $syncUsers = false): array
    {
        $rolesSynced = false;
        $unitsSynced = false;
        $usersSynced = false;
        $errors = [];

        try {
            app(RoleAndPermissionSyncService::class)->sync();
            $rolesSynced = true;
            $recordLine('  ✓ Roles and permissions synchronized');
        } catch (\Throwable $e) {
            $msg = 'Roles sync skipped: '.$e->getMessage();
            $errors[] = $msg;
            $recordLine("  ! {$msg}");
        }

        try {
            app(UnitsSyncService::class)->sync();
            $unitsSynced = true;
            $recordLine('  ✓ Organizational units synchronized');
        } catch (\Throwable $e) {
            $msg = 'Units sync skipped: '.$e->getMessage();
            $errors[] = $msg;
            $recordLine("  ! {$msg}");
        }

        if ($syncUsers) {
            try {
                app(UsersSyncService::class)->sync();
                $usersSynced = true;
                $recordLine('  ✓ Root user synchronized');
            } catch (\Throwable $e) {
                $msg = 'Root user sync skipped: '.$e->getMessage();
                $errors[] = $msg;
                $recordLine("  ! {$msg}");
            }
        }

        return [
            'roles_synced' => $rolesSynced,
            'units_synced' => $unitsSynced,
            'users_synced' => $usersSynced,
            'errors' => $errors,
        ];
    }
}
