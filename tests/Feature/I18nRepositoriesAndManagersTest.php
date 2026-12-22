<?php

declare(strict_types=1);

use Idei\Usim\Contracts\Repositories\LanguageRepositoryInterface;
use Idei\Usim\Contracts\Repositories\TranslationRepositoryInterface;
use Idei\Usim\DTOs\Admin\LanguageDetailDTO;
use Idei\Usim\DTOs\Persistence\LanguageRecord;
use Idei\Usim\DTOs\Persistence\TranslationQueryCriteria;
use Idei\Usim\DTOs\Persistence\TranslationValueRecord;
use Idei\Usim\Models\UsimLanguage;
use Idei\Usim\Models\UsimTextKey;
use Idei\Usim\Persistence\Eloquent\EloquentLanguageRepository;
use Idei\Usim\Persistence\Eloquent\EloquentTranslationRepository;
use Idei\Usim\Persistence\File\PhpFileLanguageRepository;
use Idei\Usim\Persistence\File\PhpFileTranslationRepository;
use Idei\Usim\Persistence\Memory\InMemoryLanguageRepository;
use Idei\Usim\Persistence\Memory\InMemoryTranslationRepository;
use Idei\Usim\Screens\Admin\LanguagesManager;
use Idei\Usim\Screens\Admin\TranslateManager;
use Idei\Usim\Services\Admin\LanguageMasterDetailService;
use Idei\Usim\Support\LangSyncService;
use Idei\Usim\Support\ScreenRootRegistry;
use Idei\Usim\Support\TranslationService;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Instantiate a fresh (LanguageRepositoryInterface, TranslationRepositoryInterface) pair for a given driver.
 *
 * @return array{0: LanguageRepositoryInterface, 1: TranslationRepositoryInterface, 2: ?string}
 */
function buildI18nDriverPair(string $driver): array
{
    if ($driver === 'memory') {
        $langRepo = new InMemoryLanguageRepository;
        $transRepo = new InMemoryTranslationRepository($langRepo);

        return [$langRepo, $transRepo, null];
    }

    if ($driver === 'file') {
        $tempDir = sys_get_temp_dir().'/usim_i18n_file_driver_'.uniqid();
        File::makeDirectory($tempDir, 0755, true);
        $langRepo = new PhpFileLanguageRepository($tempDir, seedFromConfigWhenMissing: false);
        $transRepo = new PhpFileTranslationRepository($langRepo, $tempDir);

        return [$langRepo, $transRepo, $tempDir];
    }

    UsimLanguage::query()->delete();
    UsimTextKey::query()->delete();

    return [
        new EloquentLanguageRepository,
        new EloquentTranslationRepository,
        null,
    ];
}

beforeEach(function () {
    $this->useFullPackageUsimConfig();
});

it('satisfies the LanguageRepositoryInterface contract identically across memory, file, and eloquent drivers', function (string $driver): void {
    [$langRepo, , $tempDir] = buildI18nDriverPair($driver);

    try {
        expect(fn () => $langRepo->upsert(new LanguageRecord(code: '   ', name: 'Invalid')))
            ->toThrow(InvalidArgumentException::class);

        $en = $langRepo->upsert(new LanguageRecord(
            code: 'en',
            name: 'English',
            nativeName: 'English',
            isActive: true,
            isFallback: true,
        ));
        $es = $langRepo->upsert(new LanguageRecord(
            code: 'es',
            name: 'Spanish',
            nativeName: 'Español',
            isActive: true,
            isFallback: false,
        ));
        $fr = $langRepo->upsert(new LanguageRecord(
            code: 'fr',
            name: '',
            nativeName: '   ',
            isActive: false,
            isFallback: false,
        ));

        expect($en->isFallback)->toBeTrue()
            ->and($es->displayLabel())->toBe('Español')
            ->and($fr->name)->toBe('FR')
            ->and($fr->displayLabel())->toBe('FR')
            ->and($langRepo->findByCode(''))
            ->toBeNull()
            ->and($langRepo->findFallback()?->code)->toBe('en')
            ->and($langRepo->all(activeOnly: false))->toHaveCount(3)
            ->and($langRepo->all(activeOnly: true))->toHaveCount(2);

        // Promoting 'es' to fallback must automatically demote 'en'
        $langRepo->upsert(new LanguageRecord(
            code: 'es',
            name: 'Spanish',
            nativeName: 'Español',
            isActive: true,
            isFallback: true,
        ));

        expect($langRepo->findFallback()?->code)->toBe('es')
            ->and($langRepo->findByCode('en')?->isFallback)->toBeFalse();

        // Fallback language cannot be deleted; non-fallback can
        expect($langRepo->delete('es'))->toBeFalse()
            ->and($langRepo->delete('nonexistent'))->toBeFalse()
            ->and($langRepo->delete('fr'))->toBeTrue()
            ->and($langRepo->findByCode('fr'))->toBeNull();
    } finally {
        if ($tempDir !== null && File::exists($tempDir)) {
            File::deleteDirectory($tempDir);
        }
    }
})->with(['memory', 'file', 'eloquent']);

it('satisfies the TranslationRepositoryInterface contract identically across memory, file, and eloquent drivers', function (string $driver): void {
    [$langRepo, $transRepo, $tempDir] = buildI18nDriverPair($driver);

    try {
        $langRepo->upsert(new LanguageRecord(code: 'en', name: 'English', nativeName: 'English', isActive: true, isFallback: true));
        $langRepo->upsert(new LanguageRecord(code: 'es', name: 'Spanish', nativeName: 'Español', isActive: true, isFallback: false));
        $langRepo->upsert(new LanguageRecord(code: 'de', name: 'German', nativeName: 'Deutsch', isActive: false, isFallback: false));

        expect(fn () => $transRepo->upsertKey('   '))
            ->toThrow(InvalidArgumentException::class);

        $transRepo->upsertValue(new TranslationValueRecord(
            key: 'screens.home.title',
            languageCode: 'en',
            text: 'Welcome :name',
            needsReview: false,
        ));
        $transRepo->upsertValue(new TranslationValueRecord(
            key: 'screens.home.title',
            languageCode: 'es',
            text: 'Bienvenido :name',
            needsReview: true,
            mediaUrl: 'https://example.test/banner.png',
            mediaMeta: ['width' => 120],
        ));
        $transRepo->upsertValue(new TranslationValueRecord(
            key: 'screens.home.title',
            languageCode: 'de',
            text: 'Willkommen',
        ));
        $transRepo->upsertValue(new TranslationValueRecord(
            key: 'screens.home.subtitle',
            languageCode: 'en',
            text: 'Overview',
        ));
        $transRepo->upsertKey('auth.login.heading', isActive: false);

        // Inactive language returns null when activeOnly = true, but resolves when activeOnly = false
        expect($transRepo->findValue('screens.home.title', 'de', activeOnly: true))->toBeNull()
            ->and($transRepo->findValue('screens.home.title', 'de', activeOnly: false)?->text)->toBe('Willkommen')
            ->and($transRepo->findValue('auth.login.heading', 'en', activeOnly: true))->toBeNull();

        $esVal = $transRepo->findValue('screens.home.title', 'es');
        expect($esVal?->text)->toBe('Bienvenido :name')
            ->and($esVal?->needsReview)->toBeTrue()
            ->and($esVal?->mediaUrl)->toBe('https://example.test/banner.png')
            ->and($esVal?->mediaMeta)->toBe(['width' => 120]);

        expect($transRepo->listGroups(activeOnly: true))->toBe(['screens.home'])
            ->and($transRepo->listGroups(activeOnly: false))->toBe(['auth.login', 'screens.home']);

        // Prefix lookup
        $prefixed = $transRepo->findByPrefix('screens.home', ['en', 'es'], activeOnly: true);
        expect($prefixed)->toHaveCount(2);

        // Criteria filtering: missingInLocale, needsReview, search, pagination
        $missingEs = $transRepo->paginate(new TranslationQueryCriteria(missingInLocale: 'es'));
        expect($missingEs->total)->toBe(1)
            ->and($missingEs->items[0]->key)->toBe('screens.home.subtitle');

        $needsReview = $transRepo->paginate(new TranslationQueryCriteria(needsReview: true));
        expect($needsReview->total)->toBe(1)
            ->and($needsReview->items[0]->key)->toBe('screens.home.title');

        $reviewedOnly = $transRepo->paginate(new TranslationQueryCriteria(needsReview: false));
        expect($reviewedOnly->total)->toBe(1)
            ->and($reviewedOnly->items[0]->key)->toBe('screens.home.subtitle');

        $paged = $transRepo->paginate(new TranslationQueryCriteria(
            search: 'screens.home',
            group: 'screens.home',
            sortDirection: 'desc',
            page: 1,
            perPage: 1,
        ));
        expect($paged->total)->toBe(2)
            ->and($paged->totalPages())->toBe(2)
            ->and($paged->hasNextPage())->toBeTrue()
            ->and($paged->hasPreviousPage())->toBeFalse()
            ->and($paged->items[0]->key)->toBe('screens.home.title');

        // Delete value & delete key
        expect($transRepo->deleteValue('screens.home.title', 'es'))->toBeTrue()
            ->and($transRepo->findValue('screens.home.title', 'es'))->toBeNull()
            ->and($transRepo->deleteValue('screens.home.title', 'es'))->toBeFalse()
            ->and($transRepo->deleteKey('screens.home.subtitle'))->toBeTrue()
            ->and($transRepo->findKey('screens.home.subtitle'))->toBeNull()
            ->and($transRepo->deleteKey('screens.home.subtitle'))->toBeFalse();
    } finally {
        if ($tempDir !== null && File::exists($tempDir)) {
            File::deleteDirectory($tempDir);
        }
    }
})->with(['memory', 'file', 'eloquent']);

it('runs LangSyncService, TranslationService, TranslateManager, and LanguagesManager on the file driver with zero Eloquent rows', function (): void {
    /** @var TestCase $this */
    $tempDir = sys_get_temp_dir().'/usim_full_file_mode_'.uniqid();
    File::makeDirectory($tempDir, 0755, true);

    try {
        UsimLanguage::query()->delete();
        UsimTextKey::query()->delete();

        config([
            'usim.repositories.languages' => 'file',
            'usim.repositories.translations' => 'file',
            'usim.repositories.options.lang_path' => $tempDir,
            'usim.i18n.fallback_locale' => 'en',
            'usim.i18n.languages' => [
                ['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'active' => true],
                ['code' => 'es', 'name' => 'Spanish', 'native_name' => 'Español', 'active' => true],
            ],
        ]);

        app()->forgetScopedInstances();
        app()->forgetInstance(UsimConfig::class);

        $syncResult = (new LangSyncService(app(UsimConfig::class), baseLangPath: $tempDir))->sync();
        expect($syncResult->languagesCreated)->toBe(0) // Seeded from config on first read, then updated into manifest
            ->and(File::exists($tempDir.'/usim_languages.json'))->toBeTrue()
            ->and(UsimLanguage::query()->count())->toBe(0);

        /** @var TranslationService $translationService */
        $translationService = app(TranslationService::class);
        $translationService->upsertFallbackValue('catalog.books.heading', 'Books Catalog');
        $translationService->upsertValue('catalog.books.heading', 'es', 'Catálogo de Libros', needsReview: true);

        expect(File::exists($tempDir.'/en/catalog.php'))->toBeTrue()
            ->and(File::exists($tempDir.'/es/catalog.php'))->toBeTrue()
            ->and($translationService->getValue('catalog.books.heading', ['user' => 'Ana'], 'es'))->toBe('Catálogo de Libros')
            ->and(UsimTextKey::query()->count())->toBe(0);

        $translationService->upsertValue('catalog.books.greeting', 'es', 'Hola :user');
        expect($translationService->getValue('catalog.books.greeting', ['user' => 'Ana'], 'es'))->toBe('Hola Ana');

        // Authenticate root and drive LanguagesManager UI (create, promote fallback, delete)
        $this->loginAs('root');
        $langUi = uiScenario($this, LanguagesManager::class, ['reset' => true]);

        $langUi->action('btn_new', 'start_create', [])->assertOk();

        // Validation error path in LanguagesManager UI
        $langUi->action('btn_save', 'save_detail', [
            'input_code' => 'bad!',
            'input_name' => '',
        ])->assertOk();
        expect($langUi->component('input_code')->data()['error'] ?? null)->not->toBeNull();

        $langUi->action('btn_save', 'save_detail', [
            'input_code' => 'pt-BR',
            'input_name' => 'Portuguese (Brazil)',
            'input_native_name' => 'Português',
            'chk_is_active' => 'true',
            'chk_is_fallback' => '0',
        ])->assertOk();

        /** @var LanguageRepositoryInterface $langRepo */
        $langRepo = app(LanguageRepositoryInterface::class);
        expect($langRepo->findByCode('pt_BR'))->not->toBeNull();

        // Update newly created language and delete it
        $langUi->action('btn_save', 'save_detail', [
            'input_name' => 'Brazilian Portuguese',
            'input_native_name' => 'Português (BR)',
            'chk_is_active' => false,
            'chk_is_fallback' => false,
        ])->assertOk();
        expect($langRepo->findByCode('pt_BR')?->name)->toBe('Brazilian Portuguese');

        $langUi->action('btn_delete', 'request_delete', [])->assertOk();
        $langUi->action('btn_confirm', 'confirm_delete', [])->assertOk();
        expect($langRepo->findByCode('pt_BR'))->toBeNull();
        $langUi->assertNoIssues();

        // Drive TranslateManager UI (open new key modal, submit create, delete key) on file driver
        $transUi = uiScenario($this, TranslateManager::class, ['reset' => true]);
        $transUi->action('btn_new_translation', 'create_translation', [])->assertOk();
        $transUi->action('btn_submit_translation', 'submit_update_translation', [
            'translation_key' => 'catalog.books.cta',
            'fallback_language_code' => 'en',
            'selected_language_code' => 'es',
            'fallback_text' => 'Buy now',
            'fallback_mark_reviewed' => true,
            'selected_text' => 'Comprar ahora',
            'selected_mark_reviewed' => true,
        ])->assertOk();

        expect($translationService->getValue('catalog.books.cta', [], 'es'))->toBe('Comprar ahora')
            ->and(UsimTextKey::query()->count())->toBe(0);
    } finally {
        if (File::exists($tempDir)) {
            File::deleteDirectory($tempDir);
        }
    }
});

it('validates LanguageMasterDetailService direct contract methods and edge cases in memory', function (): void {
    $repo = new InMemoryLanguageRepository([
        new LanguageRecord(code: 'en', name: 'English', nativeName: 'English', isActive: true, isFallback: true),
    ]);
    $service = new LanguageMasterDetailService($repo);

    expect(fn () => $service->createDetail(new stdClass))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $service->updateDetail('en', new stdClass))->toThrow(InvalidArgumentException::class)
        ->and($service->findDetail(''))->toBeNull()
        ->and($service->updateDetail('missing', new LanguageDetailDTO(code: 'missing', name: 'Missing')))->toBeNull();

    // Duplicate & invalid code validation errors
    expect(fn () => $service->createDetail(new LanguageDetailDTO(code: '123!', name: '')))
        ->toThrow(RuntimeException::class);
    expect(fn () => $service->createDetail(new LanguageDetailDTO(code: 'en', name: 'Duplicate')))
        ->toThrow(RuntimeException::class);

    $created = $service->createDetail(new LanguageDetailDTO(
        code: 'it',
        name: 'Italian',
        nativeName: 'Italiano',
        isActive: false,
        isFallback: false,
    ));
    expect($created->id)->toBe('it')
        ->and($service->list('italiano'))->toHaveCount(1)
        ->and($service->list('zzz'))->toHaveCount(0);

    $updated = $service->updateDetail('it', new LanguageDetailDTO(
        code: 'it',
        name: 'Italian Updated',
        nativeName: null,
        isActive: true,
        isFallback: true,
    ));
    expect($updated?->isFallback)->toBeTrue()
        ->and($repo->findByCode('en')?->isFallback)->toBeFalse()
        ->and($service->deleteDetail('it'))->toBeFalse() // now fallback -> protected
        ->and($service->deleteDetail('en'))->toBeTrue(); // demoted -> deletable
});

it('serves LanguagesManager and TranslateManager natively from idei/usim and honors App screen overrides', function (): void {
    expect(file_exists(app_path('UI/Screens/Admin/LanguagesManager.php')))->toBeFalse()
        ->and(file_exists(app_path('UI/Screens/Admin/TranslateManager.php')))->toBeFalse()
        ->and(file_exists(lang_path('en/screens/admin/languages_manager.php')))->toBeFalse()
        ->and(ScreenRootRegistry::resolveScreenClass('admin/languages-manager'))->toBe(LanguagesManager::class)
        ->and(ScreenRootRegistry::resolveScreenClass('admin/translate-manager'))->toBe(TranslateManager::class)
        ->and(LanguagesManager::getRoutePath())->toBe('/admin/languages-manager')
        ->and(TranslateManager::getRoutePath())->toBe('/admin/translate-manager')
        ->and(t('screens.admin.languages_manager.menu_label', [], 'en'))->toBe('Languages')
        ->and(t('screens.admin.languages_manager.menu_label', [], 'es'))->toBe('Idiomas');

    // Deduplication prioritizes App\UI\Screens\Admin\LanguagesManager if an app defines an override
    $deduplicated = ScreenRootRegistry::deduplicateByRelativePath([
        'App\\UI\\Screens\\Admin\\LanguagesManager',
        LanguagesManager::class,
    ]);
    expect($deduplicated)->toBe(['App\\UI\\Screens\\Admin\\LanguagesManager']);
});

it('orders languages with fallback first, then active alphabetically, then inactive alphabetically', function (): void {
    $repo = new InMemoryLanguageRepository([
        new LanguageRecord(code: 'pt', name: 'Portuguese', isActive: false, isFallback: false),
        new LanguageRecord(code: 'de', name: 'German', isActive: true, isFallback: false),
        new LanguageRecord(code: 'ar', name: 'Arabic', isActive: false, isFallback: false),
        new LanguageRecord(code: 'es', name: 'Spanish', isActive: true, isFallback: true),
        new LanguageRecord(code: 'fr', name: 'French', isActive: true, isFallback: false),
        new LanguageRecord(code: 'it', name: 'Italian', isActive: false, isFallback: false),
        new LanguageRecord(code: 'en', name: 'English', isActive: true, isFallback: false),
    ]);

    $service = new LanguageMasterDetailService($repo);

    $orderedCodes = $service->list()->map(fn ($item) => $item->id)->values()->all();

    expect($orderedCodes)->toBe([
        'es', // Fallback first
        'en', // Active (English)
        'fr', // Active (French)
        'de', // Active (German)
        'ar', // Inactive (Arabic)
        'it', // Inactive (Italian)
        'pt', // Inactive (Portuguese)
    ]);
});
