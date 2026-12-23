<?php

declare(strict_types=1);

use Idei\Usim\Console\Commands\Support\Crud\CrudHistoryManager;
use Idei\Usim\Console\Commands\Support\Extend\ExtendHistoryManager;
use Idei\Usim\Console\Commands\Support\Fields\FieldsHistoryManager;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

it('evolves fields on a scaffolded CRUD with usim:field list, add (--after / --before), dry-run, remove, and LIFO undo', function () {
    /** @var TestCase $this */
    $tempHistoryDir = sys_get_temp_dir().'/usim_field_cmd_hist_'.uniqid();
    File::ensureDirectoryExists($tempHistoryDir);

    $crudHistory = new CrudHistoryManager(new Filesystem, $tempHistoryDir.'/crud.json');
    $fieldHistory = new FieldsHistoryManager(new Filesystem, $tempHistoryDir.'/field.json');
    app()->instance(CrudHistoryManager::class, $crudHistory);
    app()->instance(FieldsHistoryManager::class, $fieldHistory);

    $screenPath = app_path('UI/Screens/Catalog/FieldEvoManager.php');
    $yamlPath = app_path('UI/Screens/Catalog/field-evo-manager.layout.yaml');
    $dtoPath = app_path('DTOs/Catalog/FieldEvoDTO.php');
    $requestPath = app_path('UI/Requests/Catalog/SaveFieldEvoManagerRequest.php');
    $langEnPath = lang_path('en/screens/catalog/field_evo_manager.php');
    $langEsPath = lang_path('es/screens/catalog/field_evo_manager.php');

    try {
        // 1. Scaffold a fresh CRUD stack
        $this->artisan('usim:crud', [
            'name' => 'Catalog/FieldEvoManager',
            '--with-stack' => 'json',
            '--fields' => 'sku:string,name:string,active:bool',
            '--no-interaction' => true,
        ])->assertSuccessful();

        expect(File::exists($screenPath))->toBeTrue()
            ->and(File::exists($yamlPath))->toBeTrue()
            ->and(File::exists($dtoPath))->toBeTrue()
            ->and(File::exists($requestPath))->toBeTrue();

        $originalScreen = File::get($screenPath);
        $originalYaml = File::get($yamlPath);
        $originalDto = File::get($dtoPath);
        $originalRequest = File::get($requestPath);

        // 2. Reject conflicting --after and --before
        $this->artisan('usim:field', [
            'operation' => 'add',
            'target' => 'Catalog/FieldEvoManager',
            'fields' => 'barcode:string?',
            '--after' => 'sku',
            '--before' => 'name',
        ])->assertFailed();

        // 3. List current fields
        $this->artisan('usim:field', [
            'operation' => 'list',
            'target' => 'Catalog/FieldEvoManager',
        ])
            ->expectsOutputToContain('sku')
            ->expectsOutputToContain('input_sku')
            ->assertSuccessful();

        // 4. Dry-run add must not modify any file on disk
        $this->artisan('usim:field', [
            'operation' => 'add',
            'target' => 'Catalog/FieldEvoManager',
            'fields' => 'barcode:string?',
            '--after' => 'sku',
            '--dry-run' => true,
        ])->assertSuccessful();

        expect(File::get($yamlPath))->toBe($originalYaml)
            ->and(File::get($screenPath))->toBe($originalScreen);

        // 5. Add `barcode:string?` immediately AFTER `sku`
        $this->artisan('usim:field', [
            'operation' => 'add',
            'target' => 'Catalog/FieldEvoManager',
            'fields' => 'barcode:string?',
            '--after' => 'sku',
        ])->assertSuccessful();

        $yamlAfterAdd = File::get($yamlPath);
        $skuPos = strpos($yamlAfterAdd, 'input_sku:');
        $barcodePos = strpos($yamlAfterAdd, 'input_barcode:');
        $namePos = strpos($yamlAfterAdd, 'input_name:');
        expect($skuPos)->not->toBeFalse()
            ->and($barcodePos)->not->toBeFalse()
            ->and($namePos)->not->toBeFalse()
            ->and($skuPos)->toBeLessThan($barcodePos)
            ->and($barcodePos)->toBeLessThan($namePos);

        // Screen PHP, DTO, UIRequest, and EN/ES lang dictionaries updated cleanly
        expect(File::get($screenPath))
            ->toContain('protected Input $input_barcode;')
            ->toContain('$this->input_barcode->value(');
        expect(File::get($dtoPath))
            ->toContain('public ?string $barcode = null')
            ->toContain("'barcode' => \$this->barcode");
        expect(File::get($requestPath))
            ->toContain("'barcode' => 'input_barcode'")
            ->toContain("'barcode' => 'nullable|string|max:255'");

        /** @var array<string, mixed> $enLang */
        $enLang = require $langEnPath;
        /** @var array<string, mixed> $esLang */
        $esLang = require $langEsPath;
        expect($enLang['fields']['barcode']['label'] ?? null)->toBe('Barcode')
            ->and($esLang['fields']['barcode']['label'] ?? null)->toBe('Barcode');

        // 6. Add `weight:float?` immediately BEFORE `active`
        $this->artisan('usim:field', [
            'operation' => 'add',
            'target' => 'Catalog/FieldEvoManager',
            'fields' => 'weight:float?',
            '--before' => 'active',
        ])->assertSuccessful();

        $yamlAfterBefore = File::get($yamlPath);
        $weightPos = strpos($yamlAfterBefore, 'input_weight:');
        $activePos = strpos($yamlAfterBefore, 'chk_active:');
        expect($weightPos)->not->toBeFalse()
            ->and($activePos)->not->toBeFalse()
            ->and($weightPos)->toBeLessThan($activePos);

        // 7. Remove `barcode` across all files
        $this->artisan('usim:field', [
            'operation' => 'remove',
            'target' => 'Catalog/FieldEvoManager',
            'fields' => 'barcode',
        ])->assertSuccessful();

        expect(File::get($yamlPath))->not->toContain('input_barcode:')
            ->and(File::get($screenPath))->not->toContain('$input_barcode')
            ->and(File::get($dtoPath))->not->toContain('$barcode')
            ->and(File::get($requestPath))->not->toContain("'barcode'");

        /** @var array<string, mixed> $enLangAfterRemove */
        $enLangAfterRemove = require $langEnPath;
        expect(array_key_exists('barcode', $enLangAfterRemove['fields'] ?? []))->toBeFalse();

        // 8. Undo all 3 usim:field invocations (LIFO) -> restores exact originals
        $this->artisan('usim:field', ['--undo' => true])->assertSuccessful();
        $this->artisan('usim:field', ['--undo' => true])->assertSuccessful();
        $this->artisan('usim:field', ['--undo' => true])->assertSuccessful();

        expect(File::get($screenPath))->toBe($originalScreen)
            ->and(File::get($yamlPath))->toBe($originalYaml)
            ->and(File::get($dtoPath))->toBe($originalDto)
            ->and(File::get($requestPath))->toBe($originalRequest);
    } finally {
        $this->artisan('usim:crud', ['--undo' => true]);
        File::deleteDirectory($tempHistoryDir);
    }
});

it('scaffolds a 1:1 UserProfile extension with usim:extend user, evolves it with usim:field (--after + --migration), and cleanly undoes both', function () {
    /** @var TestCase $this */
    $tempHistoryDir = sys_get_temp_dir().'/usim_extend_cmd_hist_'.uniqid();
    File::ensureDirectoryExists($tempHistoryDir);

    $extendHistory = new ExtendHistoryManager(new Filesystem, $tempHistoryDir.'/extend.json');
    $fieldHistory = new FieldsHistoryManager(new Filesystem, $tempHistoryDir.'/field.json');
    app()->instance(ExtendHistoryManager::class, $extendHistory);
    app()->instance(FieldsHistoryManager::class, $fieldHistory);

    $userModelPath = app_path('Models/User.php');
    $originalUserModel = File::get($userModelPath);

    $profileModelPath = app_path('Models/UserProfile.php');
    $dtoPath = app_path('DTOs/Account/UserProfileDTO.php');
    $screenPath = app_path('UI/Screens/Account/PersonalData.php');
    $yamlPath = app_path('UI/Screens/Account/personal-data.layout.yaml');
    $guardPath = app_path('Support/UserProfileOnboardingGuard.php');
    $enLangPath = lang_path('en/screens/account/personal_data.php');
    $esLangPath = lang_path('es/screens/account/personal_data.php');

    try {
        // 1. Dry-run writes zero files
        $this->artisan('usim:extend', [
            'target' => 'user',
            '--fields' => 'document_number:string,birth_date:date?,phone:tel?',
            '--onboarding' => true,
            '--dry-run' => true,
        ])->assertSuccessful();

        expect(File::exists($profileModelPath))->toBeFalse()
            ->and(File::exists($screenPath))->toBeFalse()
            ->and(File::get($userModelPath))->toBe($originalUserModel);

        // 2. Real run generates full 1:1 extension
        $this->artisan('usim:extend', [
            'target' => 'user',
            '--fields' => 'document_number:string,birth_date:date?,phone:tel?',
            '--onboarding' => true,
        ])->assertSuccessful();

        expect(File::exists($profileModelPath))->toBeTrue()
            ->and(File::exists($dtoPath))->toBeTrue()
            ->and(File::exists($screenPath))->toBeTrue()
            ->and(File::exists($yamlPath))->toBeTrue()
            ->and(File::exists($guardPath))->toBeTrue()
            ->and(File::exists($enLangPath))->toBeTrue()
            ->and(File::exists($esLangPath))->toBeTrue();

        expect(File::get($userModelPath))
            ->toContain('use InteractsWithUsim;')
            ->toContain('public function profile(): HasOne');

        // 3. Evolve the generated Account/PersonalData stack on Day 2 with usim:field + --after + --migration
        $this->artisan('usim:field', [
            'operation' => 'add',
            'target' => 'Account/PersonalData',
            'fields' => 'nationality:string?',
            '--after' => 'birth_date',
            '--migration' => true,
        ])->assertSuccessful();

        $yaml = File::get($yamlPath);
        expect(strpos($yaml, 'input_birth_date:'))->toBeLessThan(strpos($yaml, 'input_nationality:'))
            ->and(strpos($yaml, 'input_nationality:'))->toBeLessThan(strpos($yaml, 'input_phone:'));
        expect(File::get($dtoPath))->toContain('public ?string $nationality = null');
        expect(File::get($profileModelPath))->toContain("'nationality'");

        $addMigrations = glob(database_path('migrations/*_add_nationality_to_user_profiles_table.php')) ?: [];
        expect($addMigrations)->toHaveCount(1);
        expect(File::get($addMigrations[0]))->toContain("->after('birth_date')");

        // 4. Undo usim:field, then undo usim:extend -> everything cleanly restored!
        $this->artisan('usim:field', ['--undo' => true])->assertSuccessful();
        expect(glob(database_path('migrations/*_add_nationality_to_user_profiles_table.php')) ?: [])->toBe([]);

        $this->artisan('usim:extend', ['--undo' => true])->assertSuccessful();
        expect(File::exists($profileModelPath))->toBeFalse()
            ->and(File::exists($screenPath))->toBeFalse()
            ->and(File::get($userModelPath))->toBe($originalUserModel);
    } finally {
        if (File::get($userModelPath) !== $originalUserModel) {
            File::put($userModelPath, $originalUserModel);
        }
        File::deleteDirectory($tempHistoryDir);
    }
});
