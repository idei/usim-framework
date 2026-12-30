<?php

declare(strict_types=1);

use App\Models\User;
use Idei\Usim\Console\Commands\Support\Install\InstallPlan;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Models\UsimUnit;
use Spatie\Permission\Models\Permission;
use Idei\Usim\Screens\Debug\LogViewerDialog;
use Idei\Usim\Screens\StatusBar;
use Idei\Usim\Services\Debug\ApplicationLogService;
use Idei\Usim\Services\Units\UnitGovernancePolicy;
use Idei\Usim\Support\Config\DevicesPolicyConfig;
use Idei\Usim\Support\UIIdGenerator;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

function createTempLogsDirForFeatureTest(): string
{
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'usim_log_feature_'.bin2hex(random_bytes(6));
    mkdir($dir, 0775, true);

    file_put_contents($dir.'/laravel.log', implode("\n", [
        '[2026-12-29 12:00:00] local.INFO: App booted',
        '[2026-12-29 12:00:01] local.WARNING: Deprecated config key',
        '[2026-12-29 12:00:02] local.ERROR: Failed job <script>alert(1)</script>',
        '[2026-12-29 12:00:03] local.DEBUG: SQL select 1',
    ])."\n");

    file_put_contents($dir.'/queue-worker.log', implode("\n", [
        '2026-12-29 12:01:00 App\\Jobs\\ExportJob RUNNING',
        '2026-12-29 12:01:02 App\\Jobs\\ExportJob FAILED timeout',
    ])."\n");

    return $dir;
}

function cleanupTempLogsDirForFeatureTest(string $dir): void
{
    if (! is_dir($dir)) {
        return;
    }

    $entries = scandir($dir);
    if (is_array($entries)) {
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            @unlink($dir.DIRECTORY_SEPARATOR.$entry);
        }
    }

    @rmdir($dir);
}

it('hides btn_debug_logs for guests and denies LogViewerDialog access', function () {
    /** @var TestCase $this */
    Auth::logout();

    $statusResp = $this->getJson(screenApiUrl(StatusBar::class, ['reset' => true]));
    $statusResp->assertOk();

    $logsBtn = findComponentByName($statusResp->json(), 'btn_debug_logs');
    expect($logsBtn)->not->toBeNull()
        ->and($logsBtn['visible'] ?? null)->toBeFalse();

    $dialogResp = $this->getJson(screenApiUrl(LogViewerDialog::class, ['reset' => true]));
    $dialogResp->assertOk();
    expect($dialogResp->json('redirect'))->toContain('/auth/login');
});

it('hides btn_debug_logs and blocks LogViewerDialog for authenticated users without debug permission', function () {
    /** @var TestCase $this */
    $unit = UsimUnit::firstOrCreate(['slug' => 'main']);
    $user = User::factory()->create(['email' => 'nodebug.'.uniqid().'@example.com']);
    $user->usimUnits()->sync([$unit->id]);
    $this->actingAs($user);

    $statusResp = $this->getJson(screenApiUrl(StatusBar::class, ['reset' => true]));
    $statusResp->assertOk();

    $logsBtn = findComponentByName($statusResp->json(), 'btn_debug_logs');
    expect($logsBtn)->not->toBeNull()
        ->and($logsBtn['visible'] ?? null)->toBeFalse();

    $openResp = $this->postJson('/api/ui-event', [
        'component_id' => UIIdGenerator::generateFromName(StatusBar::class, 'btn_debug_logs'),
        'event' => 'click',
        'action' => 'open_debug_logs',
        'parameters' => [],
    ]);
    $openResp->assertOk();
    expect(findComponentByName($openResp->json(), 'lbl_log_content'))->toBeNull();

    $directResp = $this->getJson(screenApiUrl(LogViewerDialog::class, ['reset' => true]));
    $directResp->assertOk();
    expect($directResp->json('abort.code'))->toBe(403);

    $eventResp = $this->postJson('/api/ui-event', [
        'component_id' => UIIdGenerator::generateFromName(LogViewerDialog::class, 'btn_refresh'),
        'event' => 'click',
        'action' => 'refresh_logs',
        'parameters' => [],
    ]);
    $eventResp->assertOk();
    expect($eventResp->json('abort.code'))->toBe(403);
});

it('shows btn_debug_logs for root users and opens LogViewerDialog modal', function () {
    /** @var TestCase $this */
    $dir = createTempLogsDirForFeatureTest();
    $this->app->instance(ApplicationLogService::class, new ApplicationLogService($dir));

    try {
        $unit = UsimUnit::firstOrCreate(['slug' => 'main']);
        $rootRole = UsimRole::firstOrCreate(['name' => 'root', 'guard_name' => 'web']);
        $root = User::factory()->create(['email' => 'root.logs.'.uniqid().'@example.com']);
        $root->usimUnits()->sync([$unit->id]);
        setPermissionsTeamId($unit->id);
        $root->assignRole($rootRole);
        setPermissionsTeamId(null);

        $this->actingAs($root);

        $statusResp = $this->getJson(screenApiUrl(StatusBar::class, ['reset' => true]));
        $statusResp->assertOk();
        $logsBtn = findComponentByName($statusResp->json(), 'btn_debug_logs');
        expect($logsBtn)->not->toBeNull()
            ->and($logsBtn['visible'] ?? true)->toBeTrue();

        $openResp = $this->postJson('/api/ui-event', [
            'component_id' => UIIdGenerator::generateFromName(StatusBar::class, 'btn_debug_logs'),
            'event' => 'click',
            'action' => 'open_debug_logs',
            'parameters' => [],
        ]);
        $openResp->assertOk();

        $payload = $openResp->json();
        $fileSelect = findComponentByName($payload, 'sel_log_file');
        $contentLabel = findComponentByName($payload, 'lbl_log_content');
        $timer = findComponentByName($payload, 'tmr_auto_refresh');

        expect($fileSelect)->not->toBeNull()
            ->and($fileSelect['value'] ?? null)->toBe('laravel.log')
            ->and($contentLabel)->not->toBeNull()
            ->and($contentLabel['html'] ?? '')->toContain('App booted')
            ->and($contentLabel['html'] ?? '')->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
            ->and($contentLabel['html'] ?? '')->not->toContain('<script>alert(1)</script>')
            ->and($timer)->not->toBeNull()
            ->and($timer['enabled'] ?? null)->toBeFalse();
    } finally {
        cleanupTempLogsDirForFeatureTest($dir);
    }
});

it('allows non-root users with debug permission to switch files, filter, change lines, configure auto-refresh, and clear logs in-place', function () {
    /** @var TestCase $this */
    $dir = createTempLogsDirForFeatureTest();
    $this->app->instance(ApplicationLogService::class, new ApplicationLogService($dir));

    try {
        $unit = UsimUnit::firstOrCreate(['slug' => 'main']);
        $debugPerm = Permission::firstOrCreate(['name' => 'debug', 'guard_name' => 'web']);
        $user = User::factory()->create(['email' => 'debugger.'.uniqid().'@example.com']);
        $user->usimUnits()->sync([$unit->id]);
        setPermissionsTeamId($unit->id);
        $user->givePermissionTo($debugPerm);
        setPermissionsTeamId(null);

        $this->actingAs($user);

        // StatusBar shows debug logs button
        $statusResp = $this->getJson(screenApiUrl(StatusBar::class, ['reset' => true]));
        $statusResp->assertOk();
        expect(findComponentByName($statusResp->json(), 'btn_debug_logs')['visible'] ?? true)->toBeTrue();

        // Open modal
        $openResp = $this->postJson('/api/ui-event', [
            'component_id' => UIIdGenerator::generateFromName(StatusBar::class, 'btn_debug_logs'),
            'event' => 'click',
            'action' => 'open_debug_logs',
            'parameters' => [],
        ]);
        $openResp->assertOk();
        expect(findComponentByName($openResp->json(), 'sel_log_file')['value'] ?? null)->toBe('laravel.log');

        $contentId = (string) UIIdGenerator::generateFromName(LogViewerDialog::class, 'lbl_log_content');
        $timerId = (string) UIIdGenerator::generateFromName(LogViewerDialog::class, 'tmr_auto_refresh');
        $confirmBarId = (string) UIIdGenerator::generateFromName(LogViewerDialog::class, 'cnt_clear_confirm');

        // Filter by error level
        $levelResp = $this->postJson('/api/ui-event', [
            'component_id' => UIIdGenerator::generateFromName(LogViewerDialog::class, 'sel_log_level'),
            'event' => 'change',
            'action' => 'change_level',
            'parameters' => ['value' => 'error'],
        ]);
        $levelResp->assertOk();
        $levelHtml = (string) ($levelResp->json("{$contentId}.html") ?? '');
        expect($levelHtml)->toContain('usim-log-level-error')
            ->and($levelHtml)->not->toContain('App booted')
            ->and($levelHtml)->not->toContain('SQL select 1');

        // Change line limit
        $linesResp = $this->postJson('/api/ui-event', [
            'component_id' => UIIdGenerator::generateFromName(LogViewerDialog::class, 'sel_log_lines'),
            'event' => 'change',
            'action' => 'change_lines',
            'parameters' => ['value' => '50'],
        ]);
        $linesResp->assertOk();

        // Switch file to queue-worker.log
        $fileResp = $this->postJson('/api/ui-event', [
            'component_id' => UIIdGenerator::generateFromName(LogViewerDialog::class, 'sel_log_file'),
            'event' => 'change',
            'action' => 'change_file',
            'parameters' => ['value' => 'queue-worker.log'],
        ]);
        $fileResp->assertOk();
        $queueHtml = (string) ($fileResp->json("{$contentId}.html") ?? '');
        expect($queueHtml)->toContain('ExportJob FAILED');

        // Enable auto-refresh and change interval to 10s
        $autoResp = $this->postJson('/api/ui-event', [
            'component_id' => UIIdGenerator::generateFromName(LogViewerDialog::class, 'chk_auto_refresh'),
            'event' => 'change',
            'action' => 'toggle_auto_refresh',
            'parameters' => ['checked' => true],
        ]);
        $autoResp->assertOk();
        expect($autoResp->json("{$timerId}.enabled"))->toBeTrue();

        $intervalResp = $this->postJson('/api/ui-event', [
            'component_id' => UIIdGenerator::generateFromName(LogViewerDialog::class, 'sel_refresh_interval'),
            'event' => 'change',
            'action' => 'change_interval',
            'parameters' => ['value' => '10'],
        ]);
        $intervalResp->assertOk();
        expect($intervalResp->json("{$timerId}.interval"))->toBe(10000);

        // Append a new error line and trigger auto_refresh_tick
        file_put_contents($dir.'/queue-worker.log', "2026-12-29 12:05:00 App\\Jobs\\RetryJob FAILED disk full\n", FILE_APPEND);
        $tickResp = $this->postJson('/api/ui-event', [
            'component_id' => UIIdGenerator::generateFromName(LogViewerDialog::class, 'tmr_auto_refresh'),
            'event' => 'timeout',
            'action' => 'auto_refresh_tick',
            'parameters' => [],
        ]);
        $tickResp->assertOk();
        expect((string) ($tickResp->json("{$contentId}.html") ?? ''))->toContain('RetryJob FAILED disk full');

        $confirmLabelId = (string) UIIdGenerator::generateFromName(LogViewerDialog::class, 'lbl_clear_confirm');

        // Request clear -> confirm banner visible (USIM diff encodes default visible=true as null)
        $reqClearResp = $this->postJson('/api/ui-event', [
            'component_id' => UIIdGenerator::generateFromName(LogViewerDialog::class, 'btn_clear_log'),
            'event' => 'click',
            'action' => 'request_clear_log',
            'parameters' => [],
        ]);
        $reqClearResp->assertOk();
        expect($reqClearResp->json($confirmBarId))->toHaveKey('visible')
            ->and($reqClearResp->json("{$confirmBarId}.visible"))->not->toBeFalse()
            ->and((string) ($reqClearResp->json("{$confirmLabelId}.text") ?? ''))->toContain('queue-worker.log');

        // Confirm clear -> file truncated to 0 bytes and still exists
        $confirmClearResp = $this->postJson('/api/ui-event', [
            'component_id' => UIIdGenerator::generateFromName(LogViewerDialog::class, 'btn_confirm_clear'),
            'event' => 'click',
            'action' => 'confirm_clear_log',
            'parameters' => [],
        ]);
        $confirmClearResp->assertOk();
        expect(file_exists($dir.'/queue-worker.log'))->toBeTrue()
            ->and(filesize($dir.'/queue-worker.log'))->toBe(0)
            ->and($confirmClearResp->json("{$confirmBarId}.visible"))->toBeFalse();
    } finally {
        cleanupTempLogsDirForFeatureTest($dir);
    }
});

it('registers debug permission on root in InstallPlan and forbids delegation in governance and device policies', function () {
    $roles = InstallPlan::buildDefaultRoles(
        unitMode: InstallPlan::UNIT_MODE_INSTITUTIONAL,
        registrationApproval: false,
        devicesEnabled: false,
        i18nManagementEnabled: false,
    );
    $permissions = InstallPlan::buildDefaultPermissions();

    expect($permissions)->toHaveKey('debug')
        ->and($roles['root']['permissions'])->toContain('debug')
        ->and($roles['admin']['permissions'])->not->toContain('debug');

    $governancePolicy = new UnitGovernancePolicy;
    expect($governancePolicy->isPermissionAssignable('debug'))->toBeFalse();

    $devicesPolicy = DevicesPolicyConfig::fromConfig(true);
    expect($devicesPolicy->isScopeForbiddenForPersonalDevice('debug'))->toBeTrue();
});
