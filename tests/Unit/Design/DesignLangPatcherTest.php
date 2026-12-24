<?php

declare(strict_types=1);

use Idei\Usim\Design\DesignLangPatcher;
use Idei\Usim\Design\DesignTranslationCatalog;
use Illuminate\Filesystem\Filesystem;

test('DesignLangPatcher writes nested keys preserving siblings and rejects scalar conflicts or invalid locales', function (): void {
    $fs = new Filesystem;
    $tmpLang = storage_path('framework/testing/i18n-patcher-'.uniqid());
    $fs->ensureDirectoryExists($tmpLang.'/en/screens/demo');

    $enFile = $tmpLang.'/en/screens/demo/sample.php';
    $fs->put($enFile, <<<'PHP'
<?php

return [
    'existing' => 'Keep me',
    'title' => 'Old title',
];
PHP);

    try {
        $catalog = new DesignTranslationCatalog($fs, $tmpLang, ['en', 'es']);
        $patcher = new DesignLangPatcher($catalog, $fs);
        $screenClass = 'App\\UI\\Screens\\Demo\\Sample';

        $writes = $patcher->buildWrites([
            'screens.demo.sample.title' => ['en' => 'New title'],
            'screens.demo.sample.submit.label' => ['en' => 'Send', 'es' => 'Enviar'],
        ], $screenClass);

        $esFile = $tmpLang.'/es/screens/demo/sample.php';
        expect($writes)->toHaveKeys([$enFile, $esFile]);

        $fs->put($enFile, $writes[$enFile]);
        $fs->ensureDirectoryExists(dirname($esFile));
        $fs->put($esFile, $writes[$esFile]);

        $enData = require $enFile;
        $esData = require $esFile;
        expect($enData)->toBe([
            'existing' => 'Keep me',
            'title' => 'New title',
            'submit' => ['label' => 'Send'],
        ]);
        expect($esData)->toBe([
            'submit' => ['label' => 'Enviar'],
        ]);

        // Scalar intermediate conflict -> InvalidArgumentException
        expect(fn () => $patcher->buildWrites([
            'screens.demo.sample.existing.nested' => ['en' => 'Boom'],
        ], $screenClass))->toThrow(InvalidArgumentException::class);

        // Unsupported locale -> InvalidArgumentException
        expect(fn () => $patcher->buildWrites([
            'screens.demo.sample.title' => ['fr' => 'Bonjour'],
        ], $screenClass))->toThrow(InvalidArgumentException::class);
    } finally {
        $fs->deleteDirectory($tmpLang);
    }
});
