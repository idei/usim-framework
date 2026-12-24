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
