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
        ->expectsOutputToContain('Auth/Login');

    $this->artisan('usim:design Auth/Login --no-open')
        ->assertSuccessful()
        ->expectsOutputToContain('/_usim/design?token=');

    $token = app(DesignSessionManager::class)->createToken();

    $this->get("/_usim/design?token={$token}&screen=Auth/Login")
        ->assertOk()
        ->assertSee('USIM Layout Studio')
        ->assertCookie(DesignSessionManager::COOKIE_NAME);

    $screensResp = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
        ->getJson('/_usim/design/api/screens')
        ->assertOk();

    $ids = array_column($screensResp->json('screens'), 'id');
    expect($ids)->toContain('Auth/Login');

    $docResp = $this->withHeader(DesignSessionManager::HEADER_NAME, $token)
        ->getJson('/_usim/design/api/document?screen=Auth/Login')
        ->assertOk();

    $ast = $docResp->json('ast');
    expect($ast['name'])->toBe('login_wrapper')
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
            'screen' => 'Auth/Login',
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
