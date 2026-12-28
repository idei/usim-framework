<?php

declare(strict_types=1);

use Idei\Usim\Components\Uploader;
use Idei\Usim\Console\Commands\Support\Extend\ExtendHistoryManager;
use Idei\Usim\Console\Commands\Support\InstallAppScaffoldingManager;
use Idei\Usim\Design\DesignPhpSynchronizer;
use Idei\Usim\Design\DesignSessionManager;
use Idei\Usim\Design\LayoutAstNormalizer;
use Idei\Usim\Http\Requests\UIRequest;
use Idei\Usim\Screens\Auth\Login as VendorLogin;
use Idei\Usim\Screens\Auth\Profile as VendorProfile;
use Idei\Usim\Screens\Auth\Register as VendorRegister;
use Idei\Usim\Screens\Registered as VendorRegistered;
use Idei\Usim\Support\ScreenRootRegistry;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

it('supports UIRequest instances in Uploader::getTempIds, getTempId, and confirm', function (): void {
    Storage::fake('local');
    config(['usim.upload_disk' => 'local']);

    $uploader = (new Uploader('uploader_profile'))
        ->images()
        ->maxFiles(1)
        ->multiple(false);

    $emptyReq = new class extends UIRequest {};
    $emptyReq->merge(['uploader_profile_temp_ids' => '[]']);

    expect($uploader->getTempIds($emptyReq))->toBe([])
        ->and($uploader->getTempId($emptyReq))->toBeNull()
        ->and($uploader->confirm($emptyReq, 'images'))->toBeNull();

    $reqWithIds = new class extends UIRequest {};
    $reqWithIds->merge(['uploader_profile_temp_ids' => json_encode(['uuid-abc-123'])]);

    expect($uploader->getTempIds($reqWithIds))->toBe(['uuid-abc-123'])
        ->and($uploader->getTempId($reqWithIds))->toBe('uuid-abc-123');
});

it('serves Auth screens vendor-first without publishing Auth stubs in app/', function (): void {
    expect(File::exists(app_path('UI/Screens/Auth/Login.php')))->toBeFalse()
        ->and(File::exists(app_path('UI/Screens/Auth/Register.php')))->toBeFalse()
        ->and(File::exists(app_path('UI/Screens/Auth/Profile.php')))->toBeFalse()
        ->and(File::exists(app_path('UI/Screens/Registered.php')))->toBeFalse()
        ->and(File::exists(app_path('Services/Auth/LoginService.php')))->toBeFalse()
        ->and(File::exists(app_path('Services/Auth/RegisterService.php')))->toBeFalse()
        ->and(File::exists(app_path('Http/Requests/Auth/LoginRequest.php')))->toBeFalse();

    expect(ScreenRootRegistry::resolveScreenClass('auth/login'))->toBe(VendorLogin::class)
        ->and(ScreenRootRegistry::resolveScreenClass('auth/register'))->toBe(VendorRegister::class)
        ->and(ScreenRootRegistry::resolveScreenClass('auth/profile'))->toBe(VendorProfile::class)
        ->and(ScreenRootRegistry::resolveScreenClass('registered'))->toBe(VendorRegistered::class);
});

it('extends vendor Registered screen and registered.layout.yaml via usim:extend auth:registered and cleanly undoes', function (): void {
    $tempHistoryDir = sys_get_temp_dir().'/usim_extend_registered_hist_'.uniqid();
    File::ensureDirectoryExists($tempHistoryDir);
    $history = new ExtendHistoryManager(new Filesystem, $tempHistoryDir.'/extend.json');
    app()->instance(ExtendHistoryManager::class, $history);

    $screenPath = app_path('UI/Screens/Registered.php');
    $yamlPath = app_path('UI/Screens/registered.layout.yaml');

    try {
        $this->artisan('usim:extend auth:registered')->assertSuccessful();

        expect(File::exists($screenPath))->toBeTrue()
            ->and(File::exists($yamlPath))->toBeTrue()
            ->and(File::get($screenPath))->toContain('extends BaseRegistered')
            ->and(File::get($yamlPath))->toContain('registered_wrapper');

        $this->artisan('usim:extend --undo')->assertSuccessful();

        expect(File::exists($screenPath))->toBeFalse()
            ->and(File::exists($yamlPath))->toBeFalse();
    } finally {
        File::deleteDirectory($tempHistoryDir);
    }
});

it('does not scaffold Auth screen, request, or service stubs during InstallAppScaffoldingManager::installAuthScaffolding', function (): void {
    $publishedTargets = [];
    $messages = [];
    $manager = new InstallAppScaffoldingManager(new Filesystem);

    $manager->installAuthScaffolding(
        context: [
            'stubsBasePath' => base_path('packages/idei/usim/stubs'),
            'screensPath' => app_path('UI/Screens'),
            'screensNamespace' => 'App\\UI\\Screens',
            'componentsPath' => app_path('UI/Components'),
            'componentsNamespace' => 'App\\UI\\Components',
            'navigationPath' => app_path('UI/Navigation'),
            'navigationNamespace' => 'App\\UI\\Navigation',
            'userModelImport' => 'App\\Models\\User',
            'userModelClass' => 'User',
            'force' => false,
        ],
        publishStub: static function (string $stub, string $target) use (&$publishedTargets): void {
            $publishedTargets[] = str_replace('\\', '/', $target);
        },
        line: static function (string $msg) use (&$messages): void {
            $messages[] = $msg;
        },
        info: static function (): void {},
        newLine: static function (): void {},
        installMigrations: static function (): void {},
        installUsersConfigNotice: static function (): void {},
    );

    $forbidden = array_filter($publishedTargets, static fn (string $path): bool => str_contains($path, '/UI/Screens/Auth/')
        || str_contains($path, '/Services/Auth/')
        || str_contains($path, '/Http/Requests/Auth/LoginRequest.php'));

    expect($forbidden)->toBe([])
        ->and(collect($messages)->contains(fn (string $m): bool => str_contains($m, 'vendor-first')))->toBeTrue();
});

it('extends vendor Auth/Register via usim:extend auth:register, keeps DesignPhpSynchronizer inheritance-aware, and cleanly undoes', function (): void {
    $tempHistoryDir = sys_get_temp_dir().'/usim_extend_auth_hist_'.uniqid();
    File::ensureDirectoryExists($tempHistoryDir);
    $history = new ExtendHistoryManager(new Filesystem, $tempHistoryDir.'/extend.json');
    app()->instance(ExtendHistoryManager::class, $history);

    $screenPath = app_path('UI/Screens/Auth/Register.php');
    $yamlPath = app_path('UI/Screens/Auth/register.layout.yaml');
    $requestPath = app_path('UI/Requests/Auth/RegisterRequest.php');
    $servicePath = app_path('Services/Auth/RegisterService.php');

    try {
        // Dry-run writes nothing
        $this->artisan('usim:extend auth:register --dry-run --with-service')
            ->assertSuccessful();
        expect(File::exists($screenPath))->toBeFalse()
            ->and(File::exists($yamlPath))->toBeFalse()
            ->and(File::exists($requestPath))->toBeFalse()
            ->and(File::exists($servicePath))->toBeFalse();

        // Real extend
        $this->artisan('usim:extend auth:register --with-service')
            ->assertSuccessful();

        expect(File::exists($screenPath))->toBeTrue()
            ->and(File::exists($yamlPath))->toBeTrue()
            ->and(File::exists($requestPath))->toBeTrue()
            ->and(File::exists($servicePath))->toBeTrue();

        expect(File::get($screenPath))->toContain('extends BaseRegister')
            ->and(File::get($requestPath))->toContain('parent::rules()')
            ->and(File::get($servicePath))->toContain('extends BaseRegisterService');

        // DesignPhpSynchronizer must recognize inherited parent properties and handlers
        $normalizer = new LayoutAstNormalizer;
        $ast = $normalizer->parseYamlToAst(File::get($yamlPath));
        $ast['root']['children'][] = [
            '_uid' => 'node_custom_note',
            'name' => 'lbl_custom_note',
            'type' => 'new_label',
            'is_container' => false,
            'is_root' => false,
            'props' => ['text' => 'Custom', 'style' => 'info'],
            'grid' => null,
            'children' => [],
        ];

        $syncPlan = (new DesignPhpSynchronizer)->analyze($ast, $screenPath, $requestPath);
        $missingPropNames = array_column($syncPlan['missing_properties'], 'name');
        $missingHandlers = array_column($syncPlan['missing_handlers'], 'method');

        expect($missingPropNames)->toContain('lbl_custom_note')
            ->and($missingPropNames)->not->toContain('email', 'name', 'password', 'username')
            ->and($missingHandlers)->not->toContain('onSubmitRegister', 'onCloseRegisterDialog');

        // Undo removes all generated files
        $this->artisan('usim:extend --undo')->assertSuccessful();
        expect(File::exists($screenPath))->toBeFalse()
            ->and(File::exists($yamlPath))->toBeFalse()
            ->and(File::exists($requestPath))->toBeFalse()
            ->and(File::exists($servicePath))->toBeFalse();
    } finally {
        File::deleteDirectory($tempHistoryDir);
        @rmdir(app_path('UI/Screens/Auth'));
        @rmdir(app_path('UI/Requests/Auth'));
        @rmdir(app_path('Services/Auth'));
    }
});

it('extends a vendor screen directly via POST /_usim/design/api/extend-screen and returns editable app screen metadata', function (): void {
    $tempHistoryDir = sys_get_temp_dir().'/usim_extend_studio_hist_'.uniqid();
    File::ensureDirectoryExists($tempHistoryDir);
    $history = new ExtendHistoryManager(new Filesystem, $tempHistoryDir.'/extend.json');
    app()->instance(ExtendHistoryManager::class, $history);

    $token = app(DesignSessionManager::class)->createToken();
    $screenPath = app_path('UI/Screens/Auth/Profile.php');
    $yamlPath = app_path('UI/Screens/Auth/profile.layout.yaml');
    $requestPath = app_path('UI/Requests/Auth/UpdateProfileRequest.php');

    try {
        $resp = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
            ->postJson('/_usim/design/api/extend-screen', [
                'screen' => 'vendor/Auth/Profile',
            ])
            ->assertStatus(201);

        expect($resp->json('extended'))->toBeTrue()
            ->and($resp->json('screen.id'))->toBe('Auth/Profile')
            ->and($resp->json('screen.editable'))->toBeTrue()
            ->and($resp->json('screen.source'))->toBe('app');

        expect(File::exists($screenPath))->toBeTrue()
            ->and(File::exists($yamlPath))->toBeTrue()
            ->and(File::exists($requestPath))->toBeTrue();

        $this->artisan('usim:extend --undo')->assertSuccessful();
    } finally {
        app(DesignSessionManager::class)->revoke();
        File::deleteDirectory($tempHistoryDir);
        @rmdir(app_path('UI/Screens/Auth'));
        @rmdir(app_path('UI/Requests/Auth'));
    }
});
