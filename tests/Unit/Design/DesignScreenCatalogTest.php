<?php

declare(strict_types=1);

use Idei\Usim\Design\DesignScreenCatalog;
use Illuminate\Filesystem\Filesystem;

test('DesignScreenCatalog::extractRelativePath handles Windows mixed separators, casing, and prefix boundaries', function (): void {
    // Windows mixed separators (app)
    expect(DesignScreenCatalog::extractRelativePath(
        'C:\\Users\\dev\\app\\UI/Screens',
        'C:\\Users\\dev\\app\\UI\\Screens\\Editorial\\ArticleManager.php',
        caseInsensitive: true,
    ))->toBe('Editorial/ArticleManager.php');

    // Windows mixed separators (vendor)
    expect(DesignScreenCatalog::extractRelativePath(
        'C:\\Users\\dev\\vendor\\idei\\usim\\src/Screens',
        'C:\\Users\\dev\\vendor\\idei\\usim\\src\\Screens\\Auth\\Login.php',
        caseInsensitive: true,
    ))->toBe('Auth/Login.php');

    // Case-insensitive drive letter / directory matching
    expect(DesignScreenCatalog::extractRelativePath(
        'c:\\Users\\Dev\\App\\UI/Screens',
        'C:\\Users\\dev\\app\\UI\\Screens\\Editorial\\ArticleManager.php',
        caseInsensitive: true,
    ))->toBe('Editorial/ArticleManager.php');

    expect(DesignScreenCatalog::extractRelativePath(
        'c:\\Users\\Dev\\App\\UI/Screens',
        'C:\\Users\\dev\\app\\UI\\Screens\\Editorial\\ArticleManager.php',
        caseInsensitive: false,
    ))->toBeNull();

    // Prefix boundary safety & unrelated paths
    expect(DesignScreenCatalog::extractRelativePath(
        '/app/UI/Screens',
        '/app/UI/ScreensExtra/ArticleManager.php',
        caseInsensitive: false,
    ))->toBeNull();

    expect(DesignScreenCatalog::extractRelativePath(
        '/other/base',
        '/app/UI/Screens/ArticleManager.php',
        caseInsensitive: false,
    ))->toBeNull();
});

test('DesignScreenCatalog::listScreens discovers app screens when app_path is a symlink', function (): void {
    $fs = new Filesystem;
    $suffix = uniqid();
    $realAppDir = storage_path('framework/testing/design-catalog-real-'.$suffix);
    $symlinkAppDir = storage_path('framework/testing/design-catalog-link-'.$suffix);
    $screensDir = $realAppDir.'/UI/Screens/SymlinkFixture';
    $phpPath = $screensDir.'/SampleCatalogScreen.php';
    $yamlPath = $screensDir.'/sample-catalog-screen.layout.yaml';

    $fs->ensureDirectoryExists($screensDir);
    $fs->put($yamlPath, <<<'YAML'
name: sample_catalog_wrapper
grid:
  cols: [1fr]
  gap: m
  children: []
YAML);

    $fs->put($phpPath, <<<'PHP'
<?php

declare(strict_types=1);

namespace App\UI\Screens\SymlinkFixture;

use Idei\Usim\Screen;

class SampleCatalogScreen extends Screen
{
    public static ?string $layout = 'none';
}
PHP);

    if (! @symlink($realAppDir, $symlinkAppDir)) {
        $fs->deleteDirectory($realAppDir);
        $this->markTestSkipped('Symlinks are not supported on this filesystem.');
    }

    if (! class_exists('App\\UI\\Screens\\SymlinkFixture\\SampleCatalogScreen', false)) {
        require_once $phpPath;
    }

    $originalAppPath = app_path();
    try {
        app()->useAppPath($symlinkAppDir);
        $catalog = new DesignScreenCatalog($fs);

        $appScreens = $catalog->listScreens(includeVendor: false);
        $match = null;
        foreach ($appScreens as $screen) {
            if ($screen['id'] === 'SymlinkFixture/SampleCatalogScreen') {
                $match = $screen;
                break;
            }
        }

        expect($match)->not->toBeNull()
            ->and($match['screen_class'] ?? null)->toBe('App\\UI\\Screens\\SymlinkFixture\\SampleCatalogScreen')
            ->and($match['editable'] ?? null)->toBeTrue()
            ->and($match['source'] ?? null)->toBe('app');

        $allScreens = $catalog->listScreens(includeVendor: true);
        $allIds = array_column($allScreens, 'id');
        expect($allIds)->toContain('SymlinkFixture/SampleCatalogScreen', 'vendor/Auth/Login');
    } finally {
        app()->useAppPath($originalAppPath);
        if (is_link($symlinkAppDir)) {
            @unlink($symlinkAppDir);
        }
        $fs->deleteDirectory($realAppDir);
    }
});
