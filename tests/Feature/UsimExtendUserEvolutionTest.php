<?php

declare(strict_types=1);

use Idei\Usim\Console\Commands\Support\Extend\ExtendHistoryManager;
use Idei\Usim\Screens\Auth\Register as VendorRegister;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Idei\Usim\Testing\ScreenTestHarness;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

function assertPhpSyntaxValid(string $path): void
{
    $output = [];
    $exitCode = 0;
    exec('php -l '.escapeshellarg($path).' 2>&1', $output, $exitCode);
    expect($exitCode)->toBe(0, "Syntax error in {$path}: ".implode("\n", $output));
}

it('scaffolds full UserProfile lifecycle across PersonalData, Register, UsersManager, UIRequest, and OTP tests in one atomic command', function (): void {
    /** @var TestCase $this */
    $tempHistoryDir = sys_get_temp_dir().'/usim_extend_evo_'.uniqid();
    File::ensureDirectoryExists($tempHistoryDir);
    $history = new ExtendHistoryManager(new Filesystem, $tempHistoryDir.'/extend.json');
    app()->instance(ExtendHistoryManager::class, $history);

    $userModelPath = app_path('Models/User.php');
    $originalUserModel = File::get($userModelPath);

    $paths = [
        'profile_model' => app_path('Models/UserProfile.php'),
        'dto' => app_path('DTOs/Account/UserProfileDTO.php'),
        'repo_iface' => app_path('Contracts/Account/UserProfileRepositoryInterface.php'),
        'repo' => app_path('Repositories/Account/EloquentUserProfileRepository.php'),
        'service' => app_path('Services/Account/UserProfileService.php'),
        'personal_request' => app_path('UI/Requests/Account/UpdatePersonalDataRequest.php'),
        'personal_screen' => app_path('UI/Screens/Account/PersonalData.php'),
        'personal_yaml' => app_path('UI/Screens/Account/personal-data.layout.yaml'),
        'users_ext' => app_path('Services/Account/UserProfileUsersManagerExtension.php'),
        'register_screen' => app_path('UI/Screens/Auth/Register.php'),
        'register_yaml' => app_path('UI/Screens/Auth/register.layout.yaml'),
        'register_request' => app_path('UI/Requests/Auth/RegisterRequest.php'),
        'register_lang_en' => lang_path('en/screens/auth/register.php'),
        'register_lang_es' => lang_path('es/screens/auth/register.php'),
        'personal_test' => base_path('tests/Feature/PersonalDataScreenTest.php'),
        'register_test' => base_path('tests/Feature/Auth/ExtendedRegisterScreenTest.php'),
    ];

    try {
        // 1. Dry-run touches zero files
        $this->artisan('usim:extend', [
            'target' => 'user',
            '--fields' => 'cuil:string(13):unique,birth_date:date?',
            '--on-register' => 'cuil',
            '--in-users-manager' => 'cuil:readonly',
            '--with-request' => true,
            '--test' => true,
            '--dry-run' => true,
        ])->assertSuccessful();

        foreach ($paths as $path) {
            expect(File::exists($path))->toBeFalse();
        }
        expect(File::get($userModelPath))->toBe($originalUserModel);

        // 2. Real unified run
        $this->artisan('usim:extend', [
            'target' => 'user',
            '--fields' => 'cuil:string(13):unique,birth_date:date?',
            '--on-register' => 'cuil',
            '--in-users-manager' => 'cuil:readonly',
            '--with-request' => true,
            '--test' => true,
        ])->assertSuccessful();

        foreach ($paths as $label => $path) {
            expect(File::exists($path))->toBeTrue("Expected [{$label}] at {$path}");
            if (str_ends_with($path, '.php')) {
                assertPhpSyntaxValid($path);
            }
        }

        // Migration enforces length(13)->unique() without default('')
        $migrations = glob(database_path('migrations/*_create_user_profiles_table.php')) ?: [];
        expect($migrations)->toHaveCount(1);
        assertPhpSyntaxValid($migrations[0]);
        $migrationSrc = File::get($migrations[0]);
        expect($migrationSrc)->toContain("\$table->string('cuil', 13)->unique();")
            ->and($migrationSrc)->not->toContain("->default('')->unique()");

        // UpdatePersonalDataRequest ignores current user_id on unique check
        expect(File::get($paths['personal_request']))
            ->toContain("Rule::unique('user_profiles', 'cuil')->ignore(Auth::id(), 'user_id')");
        expect(File::get($paths['personal_screen']))
            ->toContain('public function onSavePersonalData(UpdatePersonalDataRequest $request): void');

        // Register override uses BaseRegisterRequest (LSP-safe) and afterRegistrationSucceeded()
        expect(File::get($paths['register_screen']))
            ->toContain('protected Input $cuil;')
            ->toContain('BaseRegisterRequest $request')
            ->toContain('afterRegistrationSucceeded(')
            ->toContain('UserProfileService::class');
        expect(File::get($paths['register_yaml']))
            ->toContain('- cuil:')
            ->toContain('maxlength: 13');
        expect(File::get($paths['register_request']))
            ->toContain("'unique:user_profiles,cuil'")
            ->toContain("'cuil.unique' => t('screens.auth.register.cuil.taken')");

        // UsersManager extension implements UserDetailExtensionInterface with detail + search
        expect(File::get($paths['users_ext']))
            ->toContain('implements UserDetailExtensionInterface')
            ->toContain("'cuil' => [")
            ->toContain("->where('cuil', 'like', \$needle)");

        // Partial Register lang contains only new key
        /** @var array<string, mixed> $enReg */
        $enReg = require $paths['register_lang_en'];
        expect(array_keys($enReg))->toBe(['cuil'])
            ->and($enReg['cuil'])->toHaveKeys(['label', 'placeholder', 'taken']);

        // Extended Register test uses verifyEmail() helper
        expect(File::get($paths['register_test']))
            ->toContain("\$ui->verifyEmail('email', \$email)")
            ->toContain('rejects duplicate cuil values on Register');

        // 3. Single atomic --undo restores everything cleanly
        $this->artisan('usim:extend', ['--undo' => true])->assertSuccessful();

        foreach ($paths as $path) {
            expect(File::exists($path))->toBeFalse();
        }
        expect(glob(database_path('migrations/*_create_user_profiles_table.php')) ?: [])->toBe([])
            ->and(File::get($userModelPath))->toBe($originalUserModel);
    } finally {
        if (File::get($userModelPath) !== $originalUserModel) {
            File::put($userModelPath, $originalUserModel);
        }
        foreach (glob(database_path('migrations/*_create_user_profiles_table.php')) ?: [] as $mig) {
            @unlink($mig);
        }
        File::deleteDirectory($tempHistoryDir);
        @rmdir(app_path('UI/Screens/Account'));
        @rmdir(app_path('UI/Requests/Account'));
        @rmdir(app_path('DTOs/Account'));
        @rmdir(app_path('Contracts/Account'));
        @rmdir(app_path('Repositories/Account'));
        @rmdir(app_path('Services/Account'));
        @rmdir(app_path('UI/Screens/Auth'));
        @rmdir(app_path('UI/Requests/Auth'));
        @rmdir(lang_path('en/screens/account'));
        @rmdir(lang_path('es/screens/account'));
        @rmdir(lang_path('en/screens/auth'));
        @rmdir(lang_path('es/screens/auth'));
        @rmdir(base_path('tests/Feature/Auth'));
    }
});

it('supports Day-2 usim:extend auth:register and admin:users-manager with --profile-fields and clean undo', function (): void {
    /** @var TestCase $this */
    $tempHistoryDir = sys_get_temp_dir().'/usim_extend_day2_'.uniqid();
    File::ensureDirectoryExists($tempHistoryDir);
    $history = new ExtendHistoryManager(new Filesystem, $tempHistoryDir.'/extend.json');
    app()->instance(ExtendHistoryManager::class, $history);

    $regScreen = app_path('UI/Screens/Auth/Register.php');
    $regYaml = app_path('UI/Screens/Auth/register.layout.yaml');
    $regRequest = app_path('UI/Requests/Auth/RegisterRequest.php');
    $regTest = base_path('tests/Feature/Auth/ExtendedRegisterScreenTest.php');

    $umScreen = app_path('UI/Screens/Admin/UsersManager.php');
    $umYaml = app_path('UI/Screens/Admin/users-manager.layout.yaml');
    $umExt = app_path('Services/Account/UserProfileUsersManagerExtension.php');

    try {
        // Day-2 auth:register with inline type spec
        $this->artisan('usim:extend', [
            'target' => 'auth:register',
            '--profile-fields' => 'cuil:string(13):unique',
            '--test' => true,
        ])->assertSuccessful();

        expect(File::exists($regScreen))->toBeTrue()
            ->and(File::exists($regYaml))->toBeTrue()
            ->and(File::exists($regRequest))->toBeTrue()
            ->and(File::exists($regTest))->toBeTrue();
        assertPhpSyntaxValid($regScreen);
        assertPhpSyntaxValid($regRequest);
        assertPhpSyntaxValid($regTest);

        // Day-2 admin:users-manager with readonly profile field
        $this->artisan('usim:extend', [
            'target' => 'admin:users-manager',
            '--profile-fields' => 'cuil:string(13):unique:readonly',
        ])->assertSuccessful();

        expect(File::exists($umScreen))->toBeTrue()
            ->and(File::exists($umYaml))->toBeTrue()
            ->and(File::exists($umExt))->toBeTrue();
        assertPhpSyntaxValid($umScreen);
        assertPhpSyntaxValid($umExt);

        expect(File::get($umYaml))->toContain('input_cuil:')
            ->and(File::get($umScreen))->toContain('afterHydrateDetail(')
            ->and(File::get($umExt))->toContain('return [];'); // search-only when YAML owns rendering

        $this->artisan('usim:extend', ['--undo' => true])->assertSuccessful();
        $this->artisan('usim:extend', ['--undo' => true])->assertSuccessful();

        expect(File::exists($umScreen))->toBeFalse()
            ->and(File::exists($regScreen))->toBeFalse()
            ->and(File::exists($umExt))->toBeFalse();
    } finally {
        File::deleteDirectory($tempHistoryDir);
        @rmdir(app_path('UI/Screens/Auth'));
        @rmdir(app_path('UI/Requests/Auth'));
        @rmdir(app_path('UI/Screens/Admin'));
        @rmdir(app_path('Services/Account'));
        @rmdir(lang_path('en/screens/auth'));
        @rmdir(lang_path('es/screens/auth'));
        @rmdir(lang_path('en/screens/admin'));
        @rmdir(lang_path('es/screens/admin'));
        @rmdir(base_path('tests/Feature/Auth'));
    }
});

it('completes inline email OTP verification via verifyEmail helper in both UiScenario and ScreenTestHarness', function (): void {
    /** @var TestCase $this */
    app(RoleAndPermissionSyncService::class)->sync();
    Mail::fake();

    $ui = uiScenario($this, VendorRegister::class, ['reset' => true]);
    $ui->verifyEmail('email', 'otp.scenario@example.com');
    $ui->component('email')->expect('verification_state')->toBe('verified');
    $ui->assertNoIssues();

    Mail::fake();
    $harness = ScreenTestHarness::for(VendorRegister::class)->render();
    $harness->verifyEmail('email', 'otp.harness@example.com');
    $emailComp = $harness->getComponent('email');
    expect(method_exists($emailComp, 'get') ? $emailComp->get('verification_state') : null)->toBe('verified');
});
