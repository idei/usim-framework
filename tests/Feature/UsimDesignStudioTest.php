<?php

declare(strict_types=1);

use Idei\Usim\Design\DesignHistoryManager;
use Idei\Usim\Design\DesignSaveOrchestrator;
use Idei\Usim\Design\DesignSessionManager;
use Idei\Usim\Design\LayoutAstNormalizer;
use Illuminate\Filesystem\Filesystem;

test('USIM Layout Studio blocks requests without a valid ephemeral local token', function (): void {
    app(DesignSessionManager::class)->revoke();

    $this->get('/_usim/design')->assertStatus(403);
    $this->getJson('/_usim/design/api/screens')->assertStatus(403);
    $this->getJson('/_usim/design/api/screens?token=invalid-token')->assertStatus(403);
});

test('usim:design --list and --no-open issue a valid local token and Studio endpoints work end-to-end', function (): void {
    $this->artisan('usim:design --list')
        ->assertSuccessful()
        ->expectsOutputToContain('Demo/FormDemo');

    $this->artisan('usim:design Demo/FormDemo --no-open')
        ->assertSuccessful()
        ->expectsOutputToContain('/_usim/design?token=');

    $token = app(DesignSessionManager::class)->createToken();

    $this->get("/_usim/design?token={$token}&screen=Demo/FormDemo")
        ->assertOk()
        ->assertSee('USIM Layout Studio')
        ->assertCookie(DesignSessionManager::COOKIE_NAME);

    $screensResp = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
        ->getJson('/_usim/design/api/screens?include_vendor=1')
        ->assertOk();

    $ids = array_column($screensResp->json('screens'), 'id');
    expect($ids)->toContain('Demo/FormDemo', 'vendor/Auth/Login', 'vendor/Auth/Register');

    $docResp = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
        ->getJson('/_usim/design/api/document?screen=vendor/Auth/Login')
        ->assertOk();

    $ast = $docResp->json('ast');
    expect($ast['name'])->toBe('login_wrapper')
        ->and($docResp->json('screen.editable'))->toBeFalse()
        ->and($docResp->json('screen.source'))->toBe('vendor')
        ->and($docResp->json('palette'))->not->toBeEmpty()
        ->and($docResp->json('preview_ui'))->not->toBeEmpty();

    // Mutate AST in memory and request live preview + YAML diff
    $ast['root']['children'][] = [
        '_uid' => 'node_test_banner',
        'name' => 'lbl_studio_banner',
        'type' => 'new_label',
        'is_container' => false,
        'is_root' => false,
        'props' => ['text' => 'Studio Preview', 'style' => 'info'],
        'grid' => null,
        'children' => [],
    ];

    $previewResp = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
        ->postJson('/_usim/design/api/preview', [
            'screen' => 'vendor/Auth/Login',
            'ast' => $ast,
            'slot' => 'main',
            'show_hidden' => true,
        ])
        ->assertOk();

    expect($previewResp->json('yaml'))->toContain('lbl_studio_banner')
        ->and($previewResp->json('diff.has_changes'))->toBeTrue()
        ->and($previewResp->json('validation_errors'))->toBe([])
        ->and(array_column($previewResp->json('sync_plan.missing_properties'), 'name'))->toContain('lbl_studio_banner');

    app(DesignSessionManager::class)->revoke();
});

test('DesignSaveOrchestrator saves YAML + PHP + UIRequest atomically and restores cleanly on undo', function (): void {
    $fs = new Filesystem;
    $tmpDir = storage_path('framework/testing/design-save-'.uniqid());
    $fs->ensureDirectoryExists($tmpDir);

    $yamlPath = $tmpDir.'/demo-card.layout.yaml';
    $phpPath = $tmpDir.'/DemoCard.php';
    $requestPath = $tmpDir.'/DemoCardRequest.php';
    $historyPath = $tmpDir.'/history.json';

    $originalYaml = <<<'YAML'
name: demo_card_wrapper
appearance: card
grid:
  cols: [1fr]
  gap: m
  children:
    - input_name: { label: Name, required: true }
YAML;

    $originalPhp = <<<'PHP'
<?php

declare(strict_types=1);

namespace App\UI\Screens\Demo;

use Idei\Usim\Components\Input;
use Idei\Usim\Screen;

class DemoCard extends Screen
{
    protected Input $input_name;
}
PHP;

    $originalRequest = <<<'PHP'
<?php

declare(strict_types=1);

namespace App\UI\Requests\Demo;

use Idei\Usim\Http\Requests\UIRequest;

class DemoCardRequest extends UIRequest
{
    protected array $map = [
        'name' => 'input_name',
    ];

    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Name',
        ];
    }
}
PHP;

    $fs->put($yamlPath, $originalYaml."\n");
    $fs->put($phpPath, $originalPhp);
    $fs->put($requestPath, $originalRequest);

    try {
        $normalizer = new LayoutAstNormalizer;
        $history = new DesignHistoryManager($fs, $historyPath);
        $orchestrator = new DesignSaveOrchestrator(
            filesystem: $fs,
            normalizer: $normalizer,
            history: $history,
        );

        $ast = $normalizer->parseYamlToAst($originalYaml);
        $ast['root']['children'][] = [
            '_uid' => 'node_new_btn',
            'name' => 'btn_publish',
            'type' => 'button',
            'is_container' => false,
            'is_root' => false,
            'props' => ['label' => 'Publish', 'style' => 'primary', 'action' => 'publish_now'],
            'grid' => null,
            'children' => [],
        ];
        $ast['root']['children'][] = [
            '_uid' => 'node_new_input',
            'name' => 'input_phone',
            'type' => 'input',
            'is_container' => false,
            'is_root' => false,
            'props' => ['label' => 'Phone', 'type' => 'tel', 'required' => true],
            'grid' => null,
            'children' => [],
        ];

        $saved = $orchestrator->save([
            'id' => 'Demo/DemoCard',
            'screen_class' => 'App\\UI\\Screens\\Demo\\DemoCard',
            'screen_path' => $phpPath,
            'layout_path' => $yamlPath,
            'request_path' => $requestPath,
            'editable' => true,
        ], $ast);

        expect($saved['history_id'])->not->toBe('')
            ->and($saved['updated_files'])->toHaveCount(3)
            ->and($fs->get($yamlPath))->toContain('btn_publish', 'input_phone')
            ->and($fs->get($phpPath))->toContain('protected Button $btn_publish;', 'public function onPublishNow(array $params = []): void')
            ->and($fs->get($requestPath))->toContain("'phone' => 'input_phone',", "'phone' => ['required', 'string'],");

        $undone = $orchestrator->undoLast();
        expect($undone['reverted'])->toBeTrue()
            ->and($fs->get($yamlPath))->toBe($originalYaml."\n")
            ->and($fs->get($phpPath))->toBe($originalPhp)
            ->and($fs->get($requestPath))->toBe($originalRequest);
    } finally {
        $fs->deleteDirectory($tmpDir);
    }
});

test('DesignSaveOrchestrator removes unused orphaned Screen PHP property on save and restores on undo', function (): void {
    $fs = new Filesystem;
    $tmpDir = storage_path('framework/testing/design-save-orphan-'.uniqid());
    $fs->ensureDirectoryExists($tmpDir);

    $yamlPath = $tmpDir.'/card.layout.yaml';
    $phpPath = $tmpDir.'/OrphanCard.php';
    $historyPath = $tmpDir.'/history.json';

    $originalYaml = <<<'YAML'
name: card_wrapper
appearance: card
grid:
  cols: [1fr]
  gap: m
  children:
    - lbl_title: { text: Title }
    - input_name: { label: Name }
YAML;

    $originalPhp = <<<'PHP'
<?php

declare(strict_types=1);

namespace App\UI\Screens\Demo;

use Idei\Usim\Components\Input;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Screen;

class OrphanCard extends Screen
{
    protected NewLabel $lbl_title;

    protected Input $input_name;
}
PHP;

    $fs->put($yamlPath, $originalYaml."\n");
    $fs->put($phpPath, $originalPhp);

    try {
        $normalizer = new LayoutAstNormalizer;
        $history = new DesignHistoryManager($fs, $historyPath);
        $orchestrator = new DesignSaveOrchestrator(
            filesystem: $fs,
            normalizer: $normalizer,
            history: $history,
        );

        $ast = $normalizer->parseYamlToAst($originalYaml);
        array_shift($ast['root']['children']);

        $saved = $orchestrator->save([
            'id' => 'Demo/OrphanCard',
            'screen_class' => 'App\\UI\\Screens\\Demo\\OrphanCard',
            'screen_path' => $phpPath,
            'layout_path' => $yamlPath,
            'request_path' => null,
            'editable' => true,
        ], $ast);

        expect($saved['updated_files'])->toHaveCount(2)
            ->and($fs->get($yamlPath))->not->toContain('lbl_title')
            ->and($fs->get($phpPath))->not->toContain('protected NewLabel $lbl_title;')
            ->and($fs->get($phpPath))->not->toContain('use Idei\Usim\Components\NewLabel;')
            ->and($fs->get($phpPath))->toContain('protected Input $input_name;');

        $undone = $orchestrator->undoLast();
        expect($undone['reverted'])->toBeTrue()
            ->and($fs->get($yamlPath))->toBe($originalYaml."\n")
            ->and($fs->get($phpPath))->toBe($originalPhp);
    } finally {
        $fs->deleteDirectory($tmpDir);
    }
});

test('Auth/Login renders cleanly and image palette/preview expose image_src and rounded', function (): void {
    $palette = app(\Idei\Usim\Design\DesignComponentPalette::class)->all();
    $imageWidget = collect($palette)->firstWhere('type', 'image');

    expect($imageWidget)->not->toBeNull()
        ->and($imageWidget['default_props'])->toHaveKey('rounded', '8px')
        ->and($imageWidget['default_props'])->not->toHaveKey('border_radius');

    $inspectorKeys = array_column($imageWidget['inspector'], 'key');
    expect($inspectorKeys)->toContain('src', 'storage', 'rounded')
        ->and($inspectorKeys)->not->toContain('border_radius')
        ->and($inspectorKeys[0])->toBe('src')
        ->and($imageWidget['inspector'][0]['control'] ?? null)->toBe('image_src');

    $this->getJson('/api/ui/auth/login')->assertOk();

    $normalizer = new LayoutAstNormalizer;
    $compiler = app(\Idei\Usim\Design\DesignPreviewCompiler::class);
    $ast = $normalizer->parseYamlToAst(<<<'YAML'
name: img_preview_wrapper
grid:
  cols: [1fr]
  children:
    - img_logo:
        src: "/images/Idei-circular.png"
        rounded: 8px
YAML);
    $preview = $compiler->compileSlot($ast);
    $imgNode = collect($preview)->first(fn ($node) => is_array($node) && ($node['name'] ?? null) === 'img_logo');
    expect($imgNode)->not->toBeNull()
        ->and($imgNode['src'] ?? null)->toBe('/images/Idei-circular.png')
        ->and($imgNode['border_radius'] ?? null)->toBe('8px');
});

test('UsimDesignCommand::parseLocalServerTarget parses local HTTP URLs with explicit ports only', function (): void {
    $commandClass = \Idei\Usim\Console\Commands\UsimDesignCommand::class;

    expect($commandClass::parseLocalServerTarget('http://127.0.0.1:8001'))->toBe([
        'host' => '127.0.0.1',
        'bind_host' => '127.0.0.1',
        'port' => 8001,
    ]);

    expect($commandClass::parseLocalServerTarget('http://localhost:8000'))->toBe([
        'host' => 'localhost',
        'bind_host' => '127.0.0.1',
        'port' => 8000,
    ]);

    expect($commandClass::parseLocalServerTarget('http://[::1]:8080'))->toBe([
        'host' => '::1',
        'bind_host' => '::1',
        'port' => 8080,
    ]);

    expect($commandClass::parseLocalServerTarget('https://localhost:8000'))->toBeNull();
    expect($commandClass::parseLocalServerTarget('http://example.com:8000'))->toBeNull();
    expect($commandClass::parseLocalServerTarget('http://localhost'))->toBeNull();
});

test('usim:design supports --no-serve and auto-starts temporary server only when port is not listening', function (): void {
    $this->artisan('usim:design Demo/FormDemo --no-open --no-serve')
        ->assertSuccessful()
        ->expectsOutputToContain('/_usim/design?token=');

    $makeStubCommand = static function (bool $listening): \Idei\Usim\Console\Commands\UsimDesignCommand {
        return new class($listening) extends \Idei\Usim\Console\Commands\UsimDesignCommand
        {
            public bool $autoServerStarted = false;

            public function __construct(private readonly bool $listening)
            {
                parent::__construct();
            }

            protected function shouldAutoServe(): bool
            {
                return ! (bool) $this->option('no-serve');
            }

            protected function isServerListening(string $host, int $port): bool
            {
                return $this->listening;
            }

            protected function runWithTemporaryServer(
                string $bindHost,
                string $probeHost,
                int $port,
                string $url,
                string $resolvedScreenId,
            ): int {
                $this->autoServerStarted = true;
                $this->line("stub-started:{$bindHost}:{$port}");

                return self::SUCCESS;
            }
        };
    };

    $runCommand = function (\Idei\Usim\Console\Commands\UsimDesignCommand $cmd, array $input): array {
        $buffered = new \Symfony\Component\Console\Output\BufferedOutput;
        $outputStyle = new \Illuminate\Console\OutputStyle(new \Symfony\Component\Console\Input\ArrayInput($input), $buffered);
        $cmd->setLaravel($this->app);
        $cmd->setInput(new \Symfony\Component\Console\Input\ArrayInput($input, $cmd->getDefinition()));
        $cmd->setOutput($outputStyle);

        $exitCode = $cmd->handle(
            app(\Idei\Usim\Design\DesignSessionManager::class),
            app(\Idei\Usim\Design\DesignScreenCatalog::class),
            app(\Idei\Usim\Design\DesignHistoryManager::class),
            app(\Idei\Usim\Console\Commands\Support\ScaffoldUndoRunner::class),
        );

        return ['code' => $exitCode, 'output' => $buffered->fetch()];
    };

    // Port NOT listening + no --no-serve -> auto-starts temporary server
    $cmdStart = $makeStubCommand(listening: false);
    $resStart = $runCommand($cmdStart, ['screen' => 'Demo/FormDemo', '--port' => '8123', '--no-open' => true]);
    expect($resStart['code'])->toBe(0)
        ->and($cmdStart->autoServerStarted)->toBeTrue()
        ->and($resStart['output'])->toContain('stub-started:127.0.0.1:8123');

    // Port IS already listening -> reuses active server
    $cmdReuse = $makeStubCommand(listening: true);
    $resReuse = $runCommand($cmdReuse, ['screen' => 'Demo/FormDemo', '--port' => '8123', '--no-open' => true]);
    expect($resReuse['code'])->toBe(0)
        ->and($cmdReuse->autoServerStarted)->toBeFalse()
        ->and($resReuse['output'])->toContain('Detected active local server at http://127.0.0.1:8123.');

    // Port NOT listening + --no-serve -> does NOT auto-start
    $cmdNoServe = $makeStubCommand(listening: false);
    $resNoServe = $runCommand($cmdNoServe, ['screen' => 'Demo/FormDemo', '--port' => '8123', '--no-open' => true, '--no-serve' => true]);
    expect($resNoServe['code'])->toBe(0)
        ->and($cmdNoServe->autoServerStarted)->toBeFalse()
        ->and($resNoServe['output'])->toContain('Make sure your local Laravel server is running');

    app(DesignSessionManager::class)->revoke();
});

test('DesignAssetCatalog and /api/assets/images discover public and storage images safely', function (): void {
    \Illuminate\Support\Facades\Storage::fake('local');
    config(['usim.upload_disk' => 'local']);

    \Illuminate\Support\Facades\Storage::disk('local')->put('uploads/banners/hero.png', 'fake-png');
    \Illuminate\Support\Facades\Storage::disk('local')->put('uploads/banners/notes.txt', 'ignore-me');

    $catalog = app(\Idei\Usim\Design\DesignAssetCatalog::class);
    $storageItems = $catalog->listImages('uploads/banners');

    expect($storageItems[0] ?? null)->toBe([
        'value' => 'hero.png',
        'preview_url' => '/files/uploads/banners/hero.png',
        'label' => 'hero.png',
        'source' => 'storage',
    ]);
    expect(array_column($storageItems, 'value'))
        ->not->toContain('notes.txt')
        ->toContain('/images/Idei-circular.png');

    // Path traversal is rejected silently (falls back to public images only)
    $traversalItems = $catalog->listImages('../secret');
    expect(array_column($traversalItems, 'source'))->not->toContain('storage');

    $token = app(DesignSessionManager::class)->createToken();
    $resp = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
        ->getJson('/_usim/design/api/assets/images')
        ->assertOk();

    $images = $resp->json('images');
    expect(array_column($images, 'value'))->toContain('/images/Idei-circular.png');
    $idei = collect($images)->firstWhere('value', '/images/Idei-circular.png');
    expect($idei['source'] ?? null)->toBe('public')
        ->and($idei['preview_url'] ?? null)->toBe('/images/Idei-circular.png');

    app(DesignSessionManager::class)->revoke();
});

test('usim:design --new supports --dry-run and scaffolds a declarative screen cleanly', function (): void {
    $fs = new Filesystem;
    $historyPath = base_path('.usim-screen-history.json');
    $cachePath = base_path('bootstrap/cache/usim_screens.php');
    $historyBackup = $fs->exists($historyPath) ? $fs->get($historyPath) : null;
    $cacheBackup = $fs->exists($cachePath) ? $fs->get($cachePath) : null;

    $screenDir = app_path('UI/Screens/TempDesignNew');
    $langEnDir = lang_path('en/screens/temp_design_new');
    $langEsDir = lang_path('es/screens/temp_design_new');

    try {
        $this->artisan('usim:design TempDesignNew/SampleCard --new --dry-run --no-open --no-serve')
            ->assertSuccessful();

        expect($fs->exists($screenDir.'/SampleCard.php'))->toBeFalse()
            ->and($fs->exists($screenDir.'/sample-card.layout.yaml'))->toBeFalse();

        $this->artisan('usim:design TempDesignNew/SampleCard --new --i18n --no-open --no-serve')
            ->assertSuccessful()
            ->expectsOutputToContain('Target screen: TempDesignNew/SampleCard');

        expect($fs->exists($screenDir.'/SampleCard.php'))->toBeTrue()
            ->and($fs->exists($screenDir.'/sample-card.layout.yaml'))->toBeTrue()
            ->and($fs->exists($langEnDir.'/sample_card.php'))->toBeTrue()
            ->and($fs->exists($langEsDir.'/sample_card.php'))->toBeTrue();
    } finally {
        $fs->deleteDirectory($screenDir);
        $fs->deleteDirectory($langEnDir);
        $fs->deleteDirectory($langEsDir);
        if ($historyBackup === null) {
            $fs->delete($historyPath);
        } else {
            $fs->put($historyPath, $historyBackup);
        }
        if ($cacheBackup === null) {
            $fs->delete($cachePath);
        } else {
            $fs->put($cachePath, $cacheBackup);
        }
        app(DesignSessionManager::class)->revoke();
    }
});

test('POST /_usim/design/api/screens validates names and scaffolds a new declarative screen', function (): void {
    config(['usim.design.overlay' => true]);

    $this->postJson('/_usim/design/api/screens', ['name' => '../Bad'])->assertStatus(422);
    $this->postJson('/_usim/design/api/screens', ['name' => '123Bad'])->assertStatus(422);

    $fs = new Filesystem;
    $historyPath = base_path('.usim-screen-history.json');
    $cachePath = base_path('bootstrap/cache/usim_screens.php');
    $historyBackup = $fs->exists($historyPath) ? $fs->get($historyPath) : null;
    $cacheBackup = $fs->exists($cachePath) ? $fs->get($cachePath) : null;

    $screenDir = app_path('UI/Screens/TempDesignApi');
    $langEnDir = lang_path('en/screens/temp_design_api');
    $langEsDir = lang_path('es/screens/temp_design_api');

    try {
        $resp = $this->postJson('/_usim/design/api/screens', [
            'name' => 'TempDesignApi/ApiCard',
            'type' => 'basic',
            'visibility' => 'public',
            'i18n' => true,
        ])->assertStatus(201);

        expect($resp->json('created'))->toBeTrue()
            ->and($resp->json('screen.id'))->toBe('TempDesignApi/ApiCard')
            ->and($resp->json('screen.slug'))->toBe('/temp-design-api/api-card')
            ->and($fs->exists($screenDir.'/ApiCard.php'))->toBeTrue()
            ->and($fs->exists($screenDir.'/api-card.layout.yaml'))->toBeTrue();
    } finally {
        $fs->deleteDirectory($screenDir);
        $fs->deleteDirectory($langEnDir);
        $fs->deleteDirectory($langEsDir);
        if ($historyBackup === null) {
            $fs->delete($historyPath);
        } else {
            $fs->put($historyPath, $historyBackup);
        }
        if ($cacheBackup === null) {
            $fs->delete($cachePath);
        } else {
            $fs->put($cachePath, $cacheBackup);
        }
    }
});
