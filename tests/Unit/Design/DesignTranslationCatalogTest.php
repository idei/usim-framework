<?php

declare(strict_types=1);

use Idei\Usim\Design\DesignTranslationCatalog;
use Idei\Usim\Design\LayoutAstNormalizer;
use Illuminate\Filesystem\Filesystem;

test('DesignTranslationCatalog resolves keys, targets, values, missing locales, suggestions, draft previews, and warnings', function (): void {
    $fs = new Filesystem;
    $tmpLang = storage_path('framework/testing/i18n-catalog-'.uniqid());
    $fs->ensureDirectoryExists($tmpLang.'/en/screens/demo');
    $fs->ensureDirectoryExists($tmpLang.'/es/screens/demo');
    $fs->ensureDirectoryExists($tmpLang.'/en/screens/demo/sample');

    $fs->put($tmpLang.'/en/screens/demo/sample.php', <<<'PHP'
<?php

return [
    'email' => [
        'label' => 'Email :user',
    ],
    'save' => [
        'label' => 'Existing Save',
    ],
    'scalar_parent' => 'Not an array',
];
PHP);

    $fs->put($tmpLang.'/es/screens/demo/sample.php', <<<'PHP'
<?php

return [
    'email' => [
        'label' => 'Correo',
    ],
];
PHP);

    $fs->put($tmpLang.'/en/screens/demo/sample/deep.php', <<<'PHP'
<?php

return [
    'heading' => 'Deep Heading',
];
PHP);

    try {
        $catalog = new DesignTranslationCatalog($fs, $tmpLang, ['en', 'es']);
        $screenClass = 'App\\UI\\Screens\\Demo\\Sample';

        expect($catalog->fullKeyFor('.email.label', $screenClass))->toBe('screens.demo.sample.email.label')
            ->and($catalog->fullKeyFor('t:common.save', $screenClass))->toBe('common.save')
            ->and($catalog->fullKeyFor('t:.email.label', $screenClass))->toBe('screens.demo.sample.email.label')
            ->and($catalog->fullKeyFor('Plain Literal', $screenClass))->toBeNull();

        $looked = $catalog->lookup('screens.demo.sample.email.label', $screenClass);
        expect($looked['values'])->toBe(['en' => 'Email :user', 'es' => 'Correo']);
        expect($looked['missing'])->toBe([]);

        $missingLooked = $catalog->lookup('screens.demo.sample.save.label', $screenClass);
        expect($missingLooked['values'])->toBe(['en' => 'Existing Save', 'es' => null])
            ->and($missingLooked['missing'])->toBe(['es']);

        // resolveTarget: existing screen file, non-existing common file, deepest existing file
        $screenTarget = $catalog->resolveTarget('screens.demo.sample.email.label', 'en', $screenClass);
        expect($screenTarget['path'])->toBe($tmpLang.'/en/screens/demo/sample.php')
            ->and($screenTarget['inner'])->toBe('email.label');

        $commonTarget = $catalog->resolveTarget('common.save', 'en', $screenClass);
        expect($commonTarget['path'])->toBe($tmpLang.'/en/common.php')
            ->and($commonTarget['inner'])->toBe('save');

        $deepTarget = $catalog->resolveTarget('screens.demo.sample.deep.heading', 'en', $screenClass);
        expect($deepTarget['path'])->toBe($tmpLang.'/en/screens/demo/sample/deep.php')
            ->and($deepTarget['inner'])->toBe('heading');

        // suggestKey: suffix _2 when base exists with different text, and when intermediate is scalar
        $suggestedSave = $catalog->suggestKey($screenClass, 'btn_save', 'label', 'Different Text');
        expect($suggestedSave['relative'])->toBe('.save.label_2')
            ->and($suggestedSave['full_key'])->toBe('screens.demo.sample.save.label_2');

        $suggestedSame = $catalog->suggestKey($screenClass, 'btn_save', 'label', 'Existing Save');
        expect($suggestedSame['relative'])->toBe('.save.label');

        $suggestedConflict = $catalog->suggestKey($screenClass, 'lbl_scalar_parent', 'text', 'Hello');
        expect($suggestedConflict['relative'])->toBe('.scalar_parent_text');

        // applyDraftTexts replaces prop values only in the returned copy
        $normalizer = new LayoutAstNormalizer;
        $ast = $normalizer->parseYamlToAst(<<<'YAML'
name: demo_wrapper
grid:
  cols: [1fr]
  children:
    - input_email: { label: .email.label }
YAML);

        $previewAst = $catalog->applyDraftTexts(
            $ast,
            $screenClass,
            ['screens.demo.sample.email.label' => ['es' => 'Borrador']],
            'es',
        );
        expect($previewAst['root']['children'][0]['props']['label'])->toBe('Borrador')
            ->and($ast['root']['children'][0]['props']['label'])->toBe('.email.label');

        // translationWarnings detects differing placeholders across locales
        $warnings = $catalog->translationWarnings([
            'screens.demo.sample.email.label' => ['es' => 'Sin variable'],
        ], $screenClass);
        expect($warnings)->toHaveCount(1)
            ->and($warnings[0])->toContain('placeholders differ')
            ->and($warnings[0])->toContain(':user');
    } finally {
        $fs->deleteDirectory($tmpLang);
    }
});

test('DesignTranslationCatalog resolves i18n: auto keys, entries, and draft previews for omitted component props', function (): void {
    $fs = new Filesystem;
    $tmpLang = storage_path('framework/testing/i18n-auto-'.uniqid());
    $fs->ensureDirectoryExists($tmpLang.'/en/screens/editorial');
    $fs->ensureDirectoryExists($tmpLang.'/es/screens/editorial');

    $fs->put($tmpLang.'/en/screens/editorial/article_manager.php', <<<'PHP'
<?php

return [
    'labels' => [
        'empty_title' => 'No articles yet',
    ],
    'actions' => [
        'save' => 'Save Article',
    ],
    'fields' => [
        'title' => [
            'label' => 'Title',
            'placeholder' => 'Write a title...',
        ],
        'status' => [
            'label' => 'Status',
        ],
        'featured' => [
            'label' => 'Featured',
        ],
        'content' => [
            'label' => 'Content',
        ],
    ],
];
PHP);

    $fs->put($tmpLang.'/es/screens/editorial/article_manager.php', <<<'PHP'
<?php

return [
    'labels' => [
        'empty_title' => 'Sin artículos',
    ],
    'actions' => [
        'save' => 'Guardar Artículo',
    ],
    'fields' => [
        'title' => [
            'label' => 'Título',
            'placeholder' => 'Escribe un título...',
        ],
        'status' => [
            'label' => 'Estado',
        ],
        'featured' => [
            'label' => 'Destacado',
        ],
        'content' => [
            'label' => 'Contenido',
        ],
    ],
];
PHP);

    try {
        $catalog = new DesignTranslationCatalog($fs, $tmpLang, ['en', 'es']);
        $screenClass = 'App\\UI\\Screens\\Editorial\\ArticleManager';
        $normalizer = new LayoutAstNormalizer;

        $ast = $normalizer->parseYamlToAst(<<<'YAML'
name: article_wrapper
i18n: auto
grid:
  cols: [1fr]
  children:
    - lbl_empty_title: {}
    - btn_save: { action: save }
    - input_title: { type: text }
    - sel_status: {}
    - chk_featured: {}
    - rte_content: {}
    - upl_cover: { label: .fields.cover.label }
YAML);

        expect($catalog->isAutoI18n($ast))->toBeTrue();

        $autoKeys = $catalog->autoKeysForAst($ast, $screenClass);
        expect($autoKeys['lbl_empty_title']['text'] ?? null)->toBe('screens.editorial.article_manager.labels.empty_title')
            ->and($autoKeys['btn_save']['label'] ?? null)->toBe('screens.editorial.article_manager.actions.save')
            ->and($autoKeys['input_title']['label'] ?? null)->toBe('screens.editorial.article_manager.fields.title.label')
            ->and($autoKeys['input_title']['placeholder'] ?? null)->toBe('screens.editorial.article_manager.fields.title.placeholder')
            ->and($autoKeys['sel_status']['label'] ?? null)->toBe('screens.editorial.article_manager.fields.status.label')
            ->and($autoKeys['chk_featured']['label'] ?? null)->toBe('screens.editorial.article_manager.fields.featured.label')
            ->and($autoKeys['rte_content']['label'] ?? null)->toBe('screens.editorial.article_manager.fields.content.label')
            ->and(isset($autoKeys['upl_cover']['label']))->toBeFalse();

        $entries = $catalog->entriesForAst($ast, $screenClass);
        expect($entries)->toHaveKeys([
            'screens.editorial.article_manager.labels.empty_title',
            'screens.editorial.article_manager.actions.save',
            'screens.editorial.article_manager.fields.title.label',
            'screens.editorial.article_manager.fields.title.placeholder',
            'screens.editorial.article_manager.fields.status.label',
            'screens.editorial.article_manager.fields.featured.label',
            'screens.editorial.article_manager.fields.content.label',
            'screens.editorial.article_manager.fields.cover.label',
        ]);
        expect($entries['screens.editorial.article_manager.labels.empty_title']['values'])
            ->toBe(['en' => 'No articles yet', 'es' => 'Sin artículos']);

        // Draft previews override omitted auto-hydrated props without mutating the source AST
        $previewAst = $catalog->applyDraftTexts(
            $ast,
            $screenClass,
            [
                'screens.editorial.article_manager.labels.empty_title' => ['es' => 'Nada por aquí'],
                'screens.editorial.article_manager.actions.save' => ['es' => 'Grabar'],
            ],
            'es',
        );

        expect($previewAst['root']['children'][0]['props']['text'] ?? null)->toBe('Nada por aquí')
            ->and($previewAst['root']['children'][1]['props']['label'] ?? null)->toBe('Grabar')
            ->and($ast['root']['children'][0]['props']['text'] ?? null)->toBeNull()
            ->and($ast['root']['children'][1]['props']['label'] ?? null)->toBeNull();
    } finally {
        $fs->deleteDirectory($tmpLang);
    }
});
