<?php

use Idei\Usim\Console\Commands\Support\Crud\CrudHistoryManager;
use Idei\Usim\Console\Commands\Support\Jobs\JobsHistoryManager;
use Idei\Usim\Console\Commands\Support\Screen\ScreenHistoryManager;
use Idei\Usim\Screen;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

uses(RefreshDatabase::class);

$cleanJobScaffoldDirs = function (): void {
    $dirs = [
        app_path('UI/Screens/Testing/ScaffoldTemp'),
        app_path('UI/Requests/Testing/ScaffoldTemp'),
        app_path('Services/Testing/ScaffoldTemp'),
        app_path('DTOs/Testing/ScaffoldTemp'),
        app_path('Contracts/Repositories/Testing/ScaffoldTemp'),
        app_path('Repositories/Testing/ScaffoldTemp'),
        app_path('Jobs/Testing/ScaffoldTemp'),
        lang_path('es/screens/testing/scaffold_temp'),
        lang_path('en/screens/testing/scaffold_temp'),
        lang_path('es/requests/testing/scaffold_temp'),
        lang_path('en/requests/testing/scaffold_temp'),
        base_path('tests/Feature/Testing/ScaffoldTemp'),
    ];

    foreach ($dirs as $dir) {
        if (File::isDirectory($dir)) {
            File::deleteDirectory($dir);
        }
    }

    app(JobsHistoryManager::class)->clear();
    app(ScreenHistoryManager::class)->clear();
    app(CrudHistoryManager::class)->clear();
};

beforeEach(function () use ($cleanJobScaffoldDirs): void {
    $cleanJobScaffoldDirs();
});

afterEach(function () use ($cleanJobScaffoldDirs): void {
    $cleanJobScaffoldDirs();
});

it('scaffolds usim:screen with --jobs, --i18n, and --test and renders tracked job controls', function (): void {
    /** @var TestCase $this */
    $this->artisan('usim:screen', [
        'name' => 'Testing/ScaffoldTemp/AiSupportChat',
        '--jobs' => true,
        '--i18n' => true,
        '--test' => true,
        '--no-interaction' => true,
    ])->assertSuccessful();

    $screenPath = app_path('UI/Screens/Testing/ScaffoldTemp/AiSupportChat.php');
    $yamlPath = app_path('UI/Screens/Testing/ScaffoldTemp/ai-support-chat.layout.yaml');
    $enLangPath = lang_path('en/screens/testing/scaffold_temp/ai_support_chat.php');

    expect(File::exists($screenPath))->toBeTrue()
        ->and(File::exists($yamlPath))->toBeTrue()
        ->and(File::exists($enLangPath))->toBeTrue();

    $php = File::get($screenPath);
    expect($php)
        ->toContain('use Idei\\Usim\\Concerns\\InteractsWithTrackedJobs;')
        ->toContain('use InteractsWithTrackedJobs;')
        ->toContain('protected NewLabel $lbl_job_status;')
        ->toContain('protected Checkbox $chk_notify_job_email;')
        ->toContain('protected Button $btn_run_job;')
        ->toContain('public function onRunTrackedJob(');

    $yaml = Yaml::parseFile($yamlPath);
    expect($yaml['refresh']['topics'] ?? [])->toContain('jobs.ai_support_chat');

    require_once $screenPath;
    $screenClass = 'App\\UI\\Screens\\Testing\\ScaffoldTemp\\AiSupportChat';
    $response = $this->getJson(screenApiUrl($screenClass, ['reset' => true]));
    $response->assertOk();
    $payload = $response->json();

    expect(findComponentByName($payload, 'lbl_job_status'))->toBeArray()
        ->and(findComponentByName($payload, 'chk_notify_job_email'))->toBeArray()
        ->and(findComponentByName($payload, 'btn_run_job'))->toBeArray();
});

it('scaffolds usim:crud with --jobs across table, grid, and panel modes', function (string $listMode): void {
    /** @var TestCase $this */
    $screenName = 'Testing/ScaffoldTemp/Blog'.ucfirst($listMode).'Manager';
    $this->artisan('usim:crud', [
        'name' => $screenName,
        '--with-stack' => 'memory',
        '--fields' => 'title:string,body:richtext',
        '--list' => $listMode,
        '--jobs' => true,
        '--no-interaction' => true,
    ])->assertSuccessful();

    $baseName = 'Blog'.ucfirst($listMode).'Manager';
    $screenPath = app_path("UI/Screens/Testing/ScaffoldTemp/{$baseName}.php");
    $yamlPath = app_path('UI/Screens/Testing/ScaffoldTemp/'.\Illuminate\Support\Str::kebab($baseName).'.layout.yaml');

    expect(File::get($screenPath))->toContain('use InteractsWithTrackedJobs;')
        ->and(File::get($yamlPath))->toContain('job_subject:')
        ->and(File::get($yamlPath))->toContain('cnt_job_controls:')
        ->and(File::get($yamlPath))->toContain('chk_notify_job_email:');

    $entityBase = 'Blog'.ucfirst($listMode);
    $dtoPath = app_path("DTOs/Testing/ScaffoldTemp/{$entityBase}DTO.php");
    $repoInterfacePath = app_path("Contracts/Repositories/Testing/ScaffoldTemp/{$entityBase}RepositoryInterface.php");
    $repoPath = app_path("Repositories/Testing/ScaffoldTemp/InMemory{$entityBase}Repository.php");
    $servicePath = app_path("Services/Testing/ScaffoldTemp/{$entityBase}Service.php");
    $requestPath = app_path("UI/Requests/Testing/ScaffoldTemp/Save{$entityBase}Request.php");

    foreach ([$dtoPath, $repoInterfacePath, $repoPath, $servicePath, $requestPath, $screenPath] as $file) {
        if (File::exists($file)) {
            require_once $file;
        }
    }

    app(RoleAndPermissionSyncService::class)->sync();
    $this->loginAs('root');

    $screenClass = "App\\UI\\Screens\\Testing\\ScaffoldTemp\\{$baseName}";
    $response = $this->getJson(screenApiUrl($screenClass, ['reset' => true]));
    $response->assertOk();
    $payload = $response->json();

    expect(findComponentByName($payload, 'chk_notify_job_email'))->toBeArray()
        ->and(findComponentByName($payload, 'btn_run_job'))->toBeArray();
})->with(['table', 'grid', 'panel']);

it('instruments an existing CRUD screen with usim:jobs, generates an AI job, is idempotent, previews --dry-run, and restores byte-for-byte on --undo', function (): void {
    /** @var TestCase $this */
    // 1. Create a normal CRUD screen without --jobs
    $this->artisan('usim:crud', [
        'name' => 'Testing/ScaffoldTemp/ArticleManager',
        '--with-stack' => 'memory',
        '--fields' => 'title:string',
        '--list' => 'table',
        '--no-interaction' => true,
    ])->assertSuccessful();

    $screenPath = app_path('UI/Screens/Testing/ScaffoldTemp/ArticleManager.php');
    $yamlPath = app_path('UI/Screens/Testing/ScaffoldTemp/article-manager.layout.yaml');
    $jobPath = app_path('Jobs/Testing/ScaffoldTemp/GenerateBlogCoverJob.php');
    $testPath = base_path('tests/Feature/Testing/ScaffoldTemp/ArticleManagerJobsTest.php');

    $originalPhp = File::get($screenPath);
    $originalYaml = File::get($yamlPath);
    $expectedSubject = Screen::resolveServiceTopic('App\\Services\\Testing\\ScaffoldTemp\\ArticleService');

    // 2. --dry-run leaves disk untouched
    $this->artisan('usim:jobs', [
        'screen' => 'Testing/ScaffoldTemp/ArticleManager',
        '--job' => 'Testing/ScaffoldTemp/GenerateBlogCoverJob',
        '--ai' => true,
        '--test' => true,
        '--dry-run' => true,
        '--no-interaction' => true,
    ])->assertSuccessful();

    expect(File::get($screenPath))->toBe($originalPhp)
        ->and(File::get($yamlPath))->toBe($originalYaml)
        ->and(File::exists($jobPath))->toBeFalse()
        ->and(File::exists($testPath))->toBeFalse();

    // 3. Apply usim:jobs
    $this->artisan('usim:jobs', [
        'screen' => 'Testing/ScaffoldTemp/ArticleManager',
        '--job' => 'Testing/ScaffoldTemp/GenerateBlogCoverJob',
        '--ai' => true,
        '--test' => true,
        '--no-interaction' => true,
    ])->assertSuccessful();

    $patchedPhp = File::get($screenPath);
    $patchedYaml = File::get($yamlPath);

    expect(File::exists($jobPath))->toBeTrue()
        ->and(File::get($jobPath))->toContain('use TracksUsimJob;')
        ->and(File::get($jobPath))->toContain("config('ai.default')")
        ->and(File::exists($testPath))->toBeTrue()
        ->and($patchedPhp)->toContain('use InteractsWithTrackedJobs;')
        ->and($patchedPhp)->toContain('public function onRunTrackedJob(')
        ->and($patchedPhp)->toContain('new GenerateBlogCoverJob(subjectId: $subjectId)')
        ->and($patchedYaml)->toContain("job_subject: {$expectedSubject}")
        ->and($patchedYaml)->toContain("jobs.{$expectedSubject}")
        ->and($patchedYaml)->toContain('cnt_job_controls:');

    // 4. Second run with same screen is idempotent (no duplicate traits/properties/blocks)
    $this->artisan('usim:jobs', [
        'screen' => 'Testing/ScaffoldTemp/ArticleManager',
        '--no-interaction' => true,
    ])->assertSuccessful();

    expect(File::get($screenPath))->toBe($patchedPhp)
        ->and(File::get($yamlPath))->toBe($patchedYaml);

    // 5. Undo restores original PHP and YAML byte-for-byte and removes generated job/test
    $this->artisan('usim:jobs', [
        '--undo' => true,
        '--no-interaction' => true,
    ])->assertSuccessful();

    expect(File::exists($jobPath))->toBeFalse()
        ->and(File::exists($testPath))->toBeFalse()
        ->and(File::get($screenPath))->toBe($originalPhp)
        ->and(File::get($yamlPath))->toBe($originalYaml);
});
