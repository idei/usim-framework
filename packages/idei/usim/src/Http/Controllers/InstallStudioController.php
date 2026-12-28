<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Controllers;

use Idei\Usim\Console\Commands\Support\Install\InstallFeatureRegistry;
use Idei\Usim\Console\Commands\Support\Install\InstallPlan;
use Idei\Usim\Console\Commands\Support\Install\InstallPlanStateReader;
use Idei\Usim\Console\Commands\Support\InstallUserPolicyConfigurator;
use Idei\Usim\Services\Units\UnitsSyncService;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Artisan;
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

    public function show(Request $request, InstallPlanStateReader $stateReader): View
    {
        $preflight = $stateReader->preflight();
        $modeQuery = $request->query('mode');
        $mode = ($modeQuery === 'day2' || ($modeQuery !== 'install' && $preflight['installed']))
            ? 'day2'
            : 'install';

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
            'presets' => $stateReader->presets(),
            'features' => $registry->toArray(),
            'plan' => $plan->toArray(),
            'cli_command' => $plan->toCliCommand(),
            'diagram' => $plan->toUseCaseDiagram(),
            'env_preview' => $plan->toEnvVariables($registry),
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
    ): JsonResponse {
        $rawPlan = $request->input('plan');
        if (! is_array($rawPlan)) {
            return response()->json(['error' => 'A valid `plan` object is required.'], 422);
        }

        $plan = InstallPlan::fromArray($rawPlan);
        $rawAction = $request->input('action');
        $action = is_string($rawAction) && in_array($rawAction, ['sync', 'install'], true)
            ? $rawAction
            : ($stateReader->preflight()['installed'] ? 'sync' : 'install');

        if ($action === 'install') {
            $exitCode = Artisan::call('usim:install', $plan->toArtisanArguments(
                force: (bool) $request->boolean('force')
            ));
            $output = Artisan::output();

            if ($exitCode === 0) {
                $configurator->applyPlan($plan, base_path('.env'), config_path('usim.php'));
                $this->syncAccessAndUnits();
            }

            return response()->json([
                'applied' => $exitCode === 0,
                'action' => 'install',
                'exit_code' => $exitCode,
                'output' => $output,
                'plan' => $plan->toArray(),
                'cli_command' => $plan->toCliCommand(),
                'diagram' => $plan->toUseCaseDiagram(),
                'env_preview' => $plan->toEnvVariables($registry),
                'message' => $exitCode === 0
                    ? 'USIM installation completed successfully.'
                    : 'USIM installation exited with errors.',
            ], $exitCode === 0 ? 200 : 500);
        }

        $configurator->applyPlan($plan, base_path('.env'), config_path('usim.php'));
        $syncStatus = $this->syncAccessAndUnits();

        return response()->json([
            'applied' => true,
            'action' => 'sync',
            'plan' => $plan->toArray(),
            'cli_command' => $plan->toCliCommand(),
            'diagram' => $plan->toUseCaseDiagram(),
            'env_preview' => $plan->toEnvVariables($registry),
            'sync' => $syncStatus,
            'message' => 'Configuration saved and roles/units synchronized.',
        ]);
    }

    /**
     * @return array{roles_synced: bool, units_synced: bool}
     */
    private function syncAccessAndUnits(): array
    {
        $rolesSynced = false;
        $unitsSynced = false;

        try {
            app(RoleAndPermissionSyncService::class)->sync();
            $rolesSynced = true;
        } catch (\Throwable) {
            // Non-fatal during Day-0 pre-migration or partial environments
        }

        try {
            app(UnitsSyncService::class)->sync();
            $unitsSynced = true;
        } catch (\Throwable) {
            // Non-fatal during Day-0 pre-migration or partial environments
        }

        return [
            'roles_synced' => $rolesSynced,
            'units_synced' => $unitsSynced,
        ];
    }
}
