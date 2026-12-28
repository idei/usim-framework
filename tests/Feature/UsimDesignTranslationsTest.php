<?php

declare(strict_types=1);

use Idei\Usim\Design\DesignHistoryManager;
use Idei\Usim\Design\DesignLangPatcher;
use Idei\Usim\Design\DesignSaveOrchestrator;
use Idei\Usim\Design\DesignTranslationCatalog;
use Idei\Usim\Design\LayoutAstNormalizer;
use Illuminate\Filesystem\Filesystem;

test('DesignSaveOrchestrator writes translation drafts atomically and restores lang files byte-for-byte on undo', function (): void {
    $fs = new Filesystem;
    $tmpDir = storage_path('framework/testing/design-i18n-save-'.uniqid());
    $tmpLang = $tmpDir.'/lang';
    $fs->ensureDirectoryExists($tmpLang.'/en/screens/demo');

    $yamlPath = $tmpDir.'/sample.layout.yaml';
    $phpPath = $tmpDir.'/Sample.php';
    $historyPath = $tmpDir.'/history.json';
    $enLangPath = $tmpLang.'/en/screens/demo/sample.php';

    $originalYaml = "name: sample_wrapper\ngrid:\n  cols: [1fr]\n  children:\n    - btn_save: { label: .save.label, action: save }\n";
    $originalPhp = "<?php\n\ndeclare(strict_types=1);\n\nnamespace App\\UI\\Screens\\Demo;\n\nuse Idei\\Usim\\Components\\Button;\nuse Idei\\Usim\\Screen;\n\nclass Sample extends Screen\n{\n    protected Button \$btn_save;\n}\n";
    $originalEn = "<?php\n\nreturn [\n    'save' => [\n        'label' => 'Save',\n    ],\n];\n";

    $fs->put($yamlPath, $originalYaml);
    $fs->put($phpPath, $originalPhp);
    $fs->put($enLangPath, $originalEn);

    try {
        $normalizer = new LayoutAstNormalizer;
        $history = new DesignHistoryManager($fs, $historyPath);
        $catalog = new DesignTranslationCatalog($fs, $tmpLang, ['en', 'es']);
        $patcher = new DesignLangPatcher($catalog, $fs);
        $orchestrator = new DesignSaveOrchestrator(
            filesystem: $fs,
            normalizer: $normalizer,
            history: $history,
            langPatcher: $patcher,
        );

        $ast = $normalizer->parseYamlToAst($originalYaml);
        $saved = $orchestrator->save(
            screenMeta: [
                'id' => 'Demo/Sample',
                'screen_class' => 'App\\UI\\Screens\\Demo\\Sample',
                'screen_path' => $phpPath,
                'layout_path' => $yamlPath,
                'request_path' => null,
                'editable' => true,
            ],
            ast: $ast,
            translations: [
                'screens.demo.sample.save.label' => ['en' => 'Save Changes', 'es' => 'Guardar Cambios'],
            ],
        );

        $esLangPath = $tmpLang.'/es/screens/demo/sample.php';
        expect($saved['updated_files'])->toContain($enLangPath, $esLangPath)
            ->and($fs->get($enLangPath))->toContain('Save Changes')
            ->and($fs->get($esLangPath))->toContain('Guardar Cambios');

        $undone = $orchestrator->undoLast();
        expect($undone['reverted'])->toBeTrue()
            ->and($fs->get($enLangPath))->toBe($originalEn)
            ->and($fs->exists($esLangPath))->toBeFalse();
    } finally {
        $fs->deleteDirectory($tmpDir);
    }
});

test('document, preview draft substitution, and suggest-key endpoints work without touching real lang files', function (): void {
    config(['usim.design.overlay' => true]);

    $enLoginPath = base_path('packages/idei/usim/lang/en/screens/auth/login.php');
    $esLoginPath = base_path('packages/idei/usim/lang/es/screens/auth/login.php');
    $enBefore = file_get_contents($enLoginPath);
    $esBefore = file_get_contents($esLoginPath);

    $docResp = $this->getJson('/_usim/design/api/document?screen=vendor/Auth/Login')
        ->assertOk();

    $localeCodes = array_column($docResp->json('i18n.locales'), 'code');
    expect($localeCodes)->toContain('en', 'es')
        ->and($docResp->json('i18n.entries')['screens.auth.login.email.label']['values']['es'] ?? null)->toBe('Correo');

    $ast = $docResp->json('ast');
    $previewResp = $this->postJson('/_usim/design/api/preview', [
        'screen' => 'vendor/Auth/Login',
        'ast' => $ast,
        'slot' => 'main',
        'locale' => 'en',
        'translations' => [
            'screens.auth.login.email.label' => ['en' => 'Draft email'],
        ],
    ])->assertOk();

    $previewUi = $previewResp->json('preview_ui');
    $emailNode = collect($previewUi)->first(fn ($node) => is_array($node) && ($node['name'] ?? null) === 'login_email');
    expect($emailNode)->not->toBeNull()
        ->and($emailNode['label'] ?? null)->toBe('Draft email')
        ->and($previewResp->json('translation_changes'))->not->toBeEmpty();

    $suggestResp = $this->postJson('/_usim/design/api/translations/suggest-key', [
        'screen' => 'vendor/Auth/Login',
        'component' => 'btn_submit_login',
        'prop' => 'label',
        'text' => 'Enter',
    ])->assertOk();

    expect($suggestResp->json('relative'))->toStartWith('.submit_login.label')
        ->and($suggestResp->json('full_key'))->toStartWith('screens.auth.login.');

    // Real lang files must remain untouched
    expect(file_get_contents($enLoginPath))->toBe($enBefore)
        ->and(file_get_contents($esLoginPath))->toBe($esBefore);
});

test('document endpoint exposes i18n.auto_mode and i18n.auto_keys for i18n: auto screens', function (): void {
    config(['usim.design.overlay' => true]);

    $docResp = $this->getJson('/_usim/design/api/document?screen=vendor/Auth/Login')
        ->assertOk();

    expect($docResp->json('i18n.auto_mode'))->toBeBool()
        ->and($docResp->json('i18n.auto_keys'))->toBeArray();
});

test('DesignSaveOrchestrator clears translator loaded cache and PhpArrayFileExporter fresh read returns new values immediately', function (): void {
    $fs = new Filesystem;
    $tmpDir = storage_path('framework/testing/design-i18n-cache-'.uniqid());
    $tmpLang = $tmpDir.'/lang';
    $fs->ensureDirectoryExists($tmpLang.'/en/screens/demo');

    $yamlPath = $tmpDir.'/sample.layout.yaml';
    $phpPath = $tmpDir.'/Sample.php';
    $historyPath = $tmpDir.'/history.json';
    $enLangPath = $tmpLang.'/en/screens/demo/sample.php';

    $originalYaml = "name: sample_wrapper\ngrid:\n  cols: [1fr]\n  children:\n    - btn_save: { label: .save.label, action: save }\n";
    $originalPhp = "<?php\n\ndeclare(strict_types=1);\n\nnamespace App\\UI\\Screens\\Demo;\n\nuse Idei\\Usim\\Components\\Button;\nuse Idei\\Usim\\Screen;\n\nclass Sample extends Screen\n{\n    protected Button \$btn_save;\n}\n";
    $originalEn = "<?php\n\nreturn [\n    'save' => [\n        'label' => 'Initial',\n    ],\n];\n";

    $fs->put($yamlPath, $originalYaml);
    $fs->put($phpPath, $originalPhp);
    $fs->put($enLangPath, $originalEn);

    try {
        // Seed Laravel translator's in-memory loaded cache
        $translator = app('translator');
        if (method_exists($translator, 'setLoaded')) {
            $translator->setLoaded(['*' => ['screens/demo/sample' => ['en' => ['save' => ['label' => 'Stale']]]]]);
        }

        $normalizer = new LayoutAstNormalizer;
        $history = new DesignHistoryManager($fs, $historyPath);
        $catalog = new DesignTranslationCatalog($fs, $tmpLang, ['en', 'es']);
        $patcher = new DesignLangPatcher($catalog, $fs);
        $orchestrator = new DesignSaveOrchestrator(
            filesystem: $fs,
            normalizer: $normalizer,
            history: $history,
            langPatcher: $patcher,
        );

        $ast = $normalizer->parseYamlToAst($originalYaml);
        $orchestrator->save(
            screenMeta: [
                'id' => 'Demo/Sample',
                'screen_class' => 'App\\UI\\Screens\\Demo\\Sample',
                'screen_path' => $phpPath,
                'layout_path' => $yamlPath,
                'request_path' => null,
                'editable' => true,
            ],
            ast: $ast,
            translations: [
                'screens.demo.sample.save.label' => ['en' => 'Updated'],
            ],
        );

        $loaded = \Idei\Usim\Persistence\Support\PhpArrayFileExporter::load($enLangPath, fresh: true);
        expect($loaded['save']['label'] ?? null)->toBe('Updated');
        if (method_exists($translator, 'getLoaded')) {
            expect($translator->getLoaded())->toBe([]);
        }

        if (method_exists($translator, 'setLoaded')) {
            $translator->setLoaded(['*' => ['screens/demo/sample' => ['en' => ['save' => ['label' => 'StaleAgain']]]]]);
        }
        $orchestrator->undoLast();

        $reverted = \Idei\Usim\Persistence\Support\PhpArrayFileExporter::load($enLangPath, fresh: true);
        expect($reverted['save']['label'] ?? null)->toBe('Initial');
        if (method_exists($translator, 'getLoaded')) {
            expect($translator->getLoaded())->toBe([]);
        }
    } finally {
        $fs->deleteDirectory($tmpDir);
    }
});
