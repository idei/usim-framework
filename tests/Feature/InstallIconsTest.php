<?php

use Idei\Usim\Console\Commands\InstallCommand;
use Idei\Usim\Console\Commands\Support\InstallScaffoldingManager;
use Idei\Usim\Console\Commands\Support\InstallWorkflowBuilder;
use Idei\Usim\Support\UsimIconRegistry;
use Idei\Usim\UI;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;

it('registers --skip-icons option on usim:install and includes bootstrap.publish-icons step in workflow', function () {
    $command = app(InstallCommand::class);
    $definition = $command->getDefinition();

    expect($definition->hasOption('skip-icons'))->toBeTrue()
        ->and($definition->hasOption('force'))->toBeTrue();

    $noop = static function (): void {};
    $steps = app(InstallWorkflowBuilder::class)->build(
        checkEnvironment: $noop,
        checkDatabaseReadiness: $noop,
        publishConfig: $noop,
        publishAssets: $noop,
        publishIcons: $noop,
        installCoreScreens: $noop,
        installAuthScaffolding: $noop,
        installViews: $noop,
        installResources: $noop,
        installLanguageStubs: $noop,
        installWebRoutes: $noop,
        appendEnvVars: $noop,
        configureRoot: $noop,
        registerHelpers: $noop,
        upsertAccessAndLanguages: $noop,
        discoverScreens: $noop,
    );

    $keys = array_column($steps, 'key');

    expect($keys)->toContain('bootstrap.publish-icons')
        ->and(array_search('bootstrap.publish-icons', $keys, true))
        ->toBe(array_search('bootstrap.publish-assets', $keys, true) + 1);
});

it('publishes all 83 standard SVG icons on clean install and exposes them via UsimIconRegistry', function () {
    $publishedDir = public_path('vendor/idei/usim/icons');
    $sourceDir = base_path('packages/idei/usim/resources/icons');
    $expectedCount = count(File::files($sourceDir));
    $existedBefore = File::isDirectory($publishedDir);
    $backupDir = sys_get_temp_dir().'/usim_icons_clean_backup_'.uniqid('', true);
    $previousPaths = config('usim.icons.paths');
    $previousAliases = config('usim.icons.aliases');

    try {
        if ($existedBefore) {
            File::copyDirectory($publishedDir, $backupDir);
            File::deleteDirectory($publishedDir);
        }

        Config::set('usim.icons.paths', ['images/icons', 'vendor/idei/usim/icons']);
        Config::set('usim.icons.aliases', []);

        $infos = [];
        $lines = [];
        $manager = new InstallScaffoldingManager(new Filesystem);

        $manager->publishIcons(
            force: false,
            skipIcons: false,
            info: static function (string $msg) use (&$infos): void {
                $infos[] = $msg;
            },
            line: static function (string $msg) use (&$lines): void {
                $lines[] = $msg;
            },
            callSilently: static function (string $command, array $arguments): void {
                Artisan::call($command, $arguments);
            },
        );

        expect($expectedCount)->toBe(84)
            ->and(File::isDirectory($publishedDir))->toBeTrue()
            ->and(count(File::files($publishedDir)))->toBe($expectedCount)
            ->and(collect($lines)->some(fn (string $l): bool => str_contains($l, "Published {$expectedCount} USIM SVG icons")))->toBeTrue()
            ->and(collect($lines)->some(fn (string $l): bool => str_contains($l, 'Icon registry configured at config/usim.php')))->toBeTrue();

        $manifest = app(UsimIconRegistry::class)->getManifest();

        expect($manifest['bolt'] ?? null)->toBe('/vendor/idei/usim/icons/bolt.svg')
            ->and($manifest['home'] ?? null)->toBe('/vendor/idei/usim/icons/home.svg')
            ->and($manifest['settings'] ?? null)->toBe('/vendor/idei/usim/icons/settings.svg')
            ->and($manifest['moon'] ?? null)->toBe('/vendor/idei/usim/icons/moon.svg')
            ->and($manifest['sun'] ?? null)->toBe('/vendor/idei/usim/icons/sun.svg')
            ->and($manifest['globe'] ?? null)->toBe('/vendor/idei/usim/icons/globe.svg');

        foreach (File::files($sourceDir) as $svgFile) {
            $iconName = strtolower($svgFile->getFilenameWithoutExtension());
            expect($manifest)->toHaveKey($iconName);
        }
    } finally {
        Config::set('usim.icons.paths', $previousPaths);
        Config::set('usim.icons.aliases', $previousAliases);
        File::deleteDirectory($publishedDir);
        if ($existedBefore && File::isDirectory($backupDir)) {
            File::copyDirectory($backupDir, $publishedDir);
            File::deleteDirectory($backupDir);
        }
    }
});

it('preserves custom icons in public/images/icons and only publishes missing standard icons on reinstall without --force', function () {
    $publishedDir = public_path('vendor/idei/usim/icons');
    $customDir = public_path('images/icons');
    $customSettingsPath = $customDir.'/settings.svg';
    $customBrandPath = $customDir.'/__test_custom_brand.svg';

    $existedPublished = File::isDirectory($publishedDir);
    $backupPublished = sys_get_temp_dir().'/usim_icons_reinstall_backup_'.uniqid('', true);
    $existedCustomDir = File::isDirectory($customDir);
    $existedCustomSettings = File::exists($customSettingsPath);
    $backupCustomSettings = $existedCustomSettings ? File::get($customSettingsPath) : null;

    $previousPaths = config('usim.icons.paths');
    $previousAliases = config('usim.icons.aliases');

    try {
        if ($existedPublished) {
            File::copyDirectory($publishedDir, $backupPublished);
            File::deleteDirectory($publishedDir);
        }

        File::ensureDirectoryExists($customDir);
        File::put($customSettingsPath, '<svg data-custom="settings"></svg>');
        File::put($customBrandPath, '<svg data-custom="brand"></svg>');

        // Pre-populate a subset of standard icons with a marker to verify non-force preserves them
        File::ensureDirectoryExists($publishedDir);
        File::put($publishedDir.'/bolt.svg', '<svg data-marker="existing-bolt"></svg>');

        $lines = [];
        $manager = new InstallScaffoldingManager(new Filesystem);

        $manager->publishIcons(
            force: false,
            skipIcons: false,
            info: static function (string $msg): void {},
            line: static function (string $msg) use (&$lines): void {
                $lines[] = $msg;
            },
            callSilently: static function (string $command, array $arguments): void {
                Artisan::call($command, $arguments);
            },
        );

        // Missing standard icons were published while existing bolt.svg and custom icons were preserved
        expect(File::exists($publishedDir.'/sun.svg'))->toBeTrue()
            ->and(File::exists($publishedDir.'/moon.svg'))->toBeTrue()
            ->and(File::get($publishedDir.'/bolt.svg'))->toBe('<svg data-marker="existing-bolt"></svg>')
            ->and(File::get($customSettingsPath))->toBe('<svg data-custom="settings"></svg>')
            ->and(File::get($customBrandPath))->toBe('<svg data-custom="brand"></svg>')
            ->and(collect($lines)->some(fn (string $l): bool => str_contains($l, 'missing USIM SVG icons') && str_contains($l, '1 existing preserved')))->toBeTrue();

        // Custom settings.svg overrides standard settings.svg in UsimIconRegistry
        Config::set('usim.icons.paths', ['images/icons', 'vendor/idei/usim/icons']);
        Config::set('usim.icons.aliases', []);

        $manifest = app(UsimIconRegistry::class)->getManifest();
        expect($manifest['settings'])->toBe('/images/icons/settings.svg')
            ->and($manifest['__test_custom_brand'])->toBe('/images/icons/__test_custom_brand.svg')
            ->and($manifest['sun'])->toBe('/vendor/idei/usim/icons/sun.svg');

        // Reinstall with --force refreshes standard icons without touching custom icons
        $forceLines = [];
        $manager->publishIcons(
            force: true,
            skipIcons: false,
            info: static function (string $msg): void {},
            line: static function (string $msg) use (&$forceLines): void {
                $forceLines[] = $msg;
            },
            callSilently: static function (string $command, array $arguments): void {
                Artisan::call($command, $arguments);
            },
        );

        expect(File::get($publishedDir.'/bolt.svg'))->not->toBe('<svg data-marker="existing-bolt"></svg>')
            ->and(File::get($customSettingsPath))->toBe('<svg data-custom="settings"></svg>')
            ->and(File::get($customBrandPath))->toBe('<svg data-custom="brand"></svg>')
            ->and(collect($forceLines)->some(fn (string $l): bool => str_contains($l, 'refreshed with --force')))->toBeTrue();
    } finally {
        Config::set('usim.icons.paths', $previousPaths);
        Config::set('usim.icons.aliases', $previousAliases);

        File::delete($customBrandPath);
        if ($existedCustomSettings && is_string($backupCustomSettings)) {
            File::put($customSettingsPath, $backupCustomSettings);
        } else {
            File::delete($customSettingsPath);
        }
        if (! $existedCustomDir && File::isDirectory($customDir) && count(File::allFiles($customDir)) === 0) {
            File::deleteDirectory($customDir);
        }

        File::deleteDirectory($publishedDir);
        if ($existedPublished && File::isDirectory($backupPublished)) {
            File::copyDirectory($backupPublished, $publishedDir);
            File::deleteDirectory($backupPublished);
        }
    }
});

it('skips publishing icons when --skip-icons is set without calling vendor:publish', function () {
    $publishCalled = false;
    $lines = [];
    $manager = new InstallScaffoldingManager(new Filesystem);

    $manager->publishIcons(
        force: false,
        skipIcons: true,
        info: static function (string $msg): void {},
        line: static function (string $msg) use (&$lines): void {
            $lines[] = $msg;
        },
        callSilently: static function () use (&$publishCalled): void {
            $publishCalled = true;
        },
    );

    expect($publishCalled)->toBeFalse()
        ->and(collect($lines)->some(fn (string $l): bool => str_contains($l, '--skip-icons')))->toBeTrue();
});

it('skips gracefully when usim-icons publish tag is not registered', function () {
    $publishCalled = false;
    $lines = [];
    $manager = new InstallScaffoldingManager(new Filesystem);

    $manager->publishIcons(
        force: false,
        skipIcons: false,
        info: static function (string $msg): void {},
        line: static function (string $msg) use (&$lines): void {
            $lines[] = $msg;
        },
        callSilently: static function () use (&$publishCalled): void {
            $publishCalled = true;
        },
        publishPathsOverride: [],
    );

    expect($publishCalled)->toBeFalse()
        ->and(collect($lines)->some(fn (string $l): bool => str_contains($l, 'not registered')))->toBeTrue();

    // Confirm real provider DOES register usim-icons
    expect(ServiceProvider::pathsToPublish(null, 'usim-icons'))->not->toBeEmpty();
});

it('adds icons registry section to legacy config/usim.php and preserves existing custom config', function () {
    $files = new Filesystem;
    $tempDir = sys_get_temp_dir().'/usim_icons_cfg_'.uniqid('', true);
    $files->makeDirectory($tempDir, 0755, true);
    $configPath = $tempDir.'/usim.php';

    try {
        // Legacy config without 'icons' key
        $files->put($configPath, <<<'PHP'
<?php

return [
    'app_name' => 'Demo App',
];
PHP);

        $lines = [];
        $manager = new InstallScaffoldingManager($files);
        $manager->ensureIconsConfig(
            line: static function (string $msg) use (&$lines): void {
                $lines[] = $msg;
            },
            usimConfigPath: $configPath,
        );

        $parsed = require $configPath;

        expect($parsed)->toHaveKey('icons')
            ->and($parsed['icons']['paths'])->toBe(['images/icons', 'vendor/idei/usim/icons'])
            ->and($parsed['icons']['aliases'])->toBe([])
            ->and(collect($lines)->some(fn (string $l): bool => str_contains($l, 'Icon registry configured at config/usim.php')))->toBeTrue();

        // Now customize config with a custom alias and verify idempotency preserves it
        $files->put($configPath, <<<'PHP'
<?php

return [
    'icons' => [
        'paths' => ['images/icons', 'vendor/idei/usim/icons'],
        'aliases' => [
            'brand' => '/images/brand/logo.svg',
        ],
    ],
];
PHP);

        $secondLines = [];
        $manager->ensureIconsConfig(
            line: static function (string $msg) use (&$secondLines): void {
                $secondLines[] = $msg;
            },
            usimConfigPath: $configPath,
        );

        $contentsAfter = $files->get($configPath);
        expect($contentsAfter)->toContain("'brand' => '/images/brand/logo.svg'")
            ->and(collect($secondLines)->some(fn (string $l): bool => str_contains($l, 'Icon registry configured at config/usim.php')))->toBeTrue();
    } finally {
        $files->deleteDirectory($tempDir);
    }
});

it('preserves direct paths, external URLs, data URIs, and literal emojis in components while prioritizing aliases and extensions in UsimIconRegistry', function () {
    $directLabel = UI::newLabel('lbl_direct')->icon('/custom/direct.svg');
    $urlButton = UI::button('btn_url')->icon('https://cdn.example.com/icon.png');
    $dataLabel = UI::newLabel('lbl_data')->icon('data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=');
    $emojiLabel = UI::newLabel('lbl_emoji')->icon('⚡');

    expect($directLabel->toJson()[$directLabel->getId()]['icon'])->toBe('/custom/direct.svg')
        ->and($urlButton->toJson()[$urlButton->getId()]['icon'])->toBe('https://cdn.example.com/icon.png')
        ->and($dataLabel->toJson()[$dataLabel->getId()]['icon'])->toBe('data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=')
        ->and($emojiLabel->toJson()[$emojiLabel->getId()]['icon'])->toBe('⚡');

    $tempIconsDir = public_path('__test_ext_priority');
    $previousPaths = config('usim.icons.paths');
    $previousAliases = config('usim.icons.aliases');

    try {
        File::ensureDirectoryExists($tempIconsDir);
        File::put($tempIconsDir.'/sample.ico', 'ico');
        File::put($tempIconsDir.'/sample.gif', 'gif');
        File::put($tempIconsDir.'/sample.jpg', 'jpg');
        File::put($tempIconsDir.'/sample.webp', 'webp');
        File::put($tempIconsDir.'/sample.png', 'png');
        File::put($tempIconsDir.'/sample.svg', '<svg></svg>');

        // Windows-style backslashes in configured path must normalize to forward-slash public URLs
        Config::set('usim.icons.paths', ['\\__test_ext_priority\\']);
        Config::set('usim.icons.aliases', ['override-sample' => '/aliased/override.svg']);

        $manifest = app(UsimIconRegistry::class)->getManifest();

        expect($manifest['sample'])->toBe('/__test_ext_priority/sample.svg')
            ->and($manifest['sample.png'])->toBe('/__test_ext_priority/sample.png')
            ->and($manifest['override-sample'])->toBe('/aliased/override.svg');
    } finally {
        Config::set('usim.icons.paths', $previousPaths);
        Config::set('usim.icons.aliases', $previousAliases);
        File::deleteDirectory($tempIconsDir);
    }
});

it('handles empty and fully preexisting target icon directories cleanly on reinstall', function () {
    $publishedDir = public_path('vendor/idei/usim/icons');
    $existedBefore = File::isDirectory($publishedDir);
    $backupDir = sys_get_temp_dir().'/usim_icons_dirs_backup_'.uniqid('', true);

    try {
        if ($existedBefore) {
            File::copyDirectory($publishedDir, $backupDir);
            File::deleteDirectory($publishedDir);
        }

        // Case 1: Empty preexisting directory
        File::ensureDirectoryExists($publishedDir);

        $emptyDirLines = [];
        $manager = new InstallScaffoldingManager(new Filesystem);
        $manager->publishIcons(
            force: false,
            skipIcons: false,
            info: static function (string $msg): void {},
            line: static function (string $msg) use (&$emptyDirLines): void {
                $emptyDirLines[] = $msg;
            },
            callSilently: static function (string $command, array $arguments): void {
                Artisan::call($command, $arguments);
            },
        );

        expect(count(File::files($publishedDir)))->toBe(84)
            ->and(collect($emptyDirLines)->some(fn (string $l): bool => str_contains($l, 'Published 84 USIM SVG icons')))->toBeTrue();

        // Case 2: Fully preexisting directory without --force
        $alreadyPresentLines = [];
        $manager->publishIcons(
            force: false,
            skipIcons: false,
            info: static function (string $msg): void {},
            line: static function (string $msg) use (&$alreadyPresentLines): void {
                $alreadyPresentLines[] = $msg;
            },
            callSilently: static function (string $command, array $arguments): void {
                Artisan::call($command, $arguments);
            },
        );

        expect(collect($alreadyPresentLines)->some(fn (string $l): bool => str_contains($l, 'All 84 USIM SVG icons already published')))->toBeTrue();
    } finally {
        File::deleteDirectory($publishedDir);
        if ($existedBefore && File::isDirectory($backupDir)) {
            File::copyDirectory($backupDir, $publishedDir);
            File::deleteDirectory($backupDir);
        }
    }
});
