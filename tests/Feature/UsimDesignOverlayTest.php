<?php

declare(strict_types=1);

use Idei\Usim\Design\DesignPreviewCompiler;
use Idei\Usim\Design\DesignSessionManager;
use Idei\Usim\Design\LayoutAstNormalizer;

test('design overlay is disabled by default in testing environment', function (): void {
    app(DesignSessionManager::class)->revoke();
    config(['usim.design.overlay' => null]);

    $this->get('/auth/login')
        ->assertOk()
        ->assertDontSee('design-overlay.js', false);

    $this->getJson('/_usim/design/api/screens')->assertStatus(403);

    $payload = $this->getJson('/api/ui/auth/login')
        ->assertOk()
        ->json();

    $root = collect($payload)->first(fn ($node) => is_array($node) && ($node['name'] ?? null) === 'idei_usim_screens_auth_login');
    expect($root)->not->toBeNull()
        ->and($root['data_attributes']['usim-screen'] ?? null)->toBeNull();
});

test('design overlay injects assets, unlocks loopback design endpoints, and marks screen roots when enabled', function (): void {
    app(DesignSessionManager::class)->revoke();
    config(['usim.design.overlay' => true]);

    $this->get('/auth/login')
        ->assertOk()
        ->assertSee('design-overlay.js', false)
        ->assertSee('design-studio.css', false)
        ->assertSee('design-overlay.css', false);

    $this->getJson('/_usim/design/api/screens')
        ->assertOk()
        ->assertJsonStructure(['screens', 'has_undo']);

    $payload = $this->getJson('/api/ui/auth/login')
        ->assertOk()
        ->json();

    $root = collect($payload)->first(fn ($node) => is_array($node) && ($node['name'] ?? null) === 'idei_usim_screens_auth_login');
    expect($root)->not->toBeNull()
        ->and($root['data_attributes']['usim-screen'] ?? null)->toBe('Idei\\Usim\\Screens\\Auth\\Login');
});

test('POST /_usim/design/api/code-target resolves property, handler, yaml lines and returns 404 when missing', function (): void {
    config([
        'usim.design.overlay' => true,
        'usim.design.editor' => 'vscode',
        'usim.design.editor_open_mode' => 'url',
    ]);

    $loginPhpLines = preg_split('/\r\n|\n|\r/', (string) file_get_contents(base_path('packages/idei/usim/src/Screens/Auth/Login.php')));
    expect($loginPhpLines)->toBeArray();

    $propLine = null;
    $handlerStart = null;
    $handlerEnd = null;
    foreach ($loginPhpLines as $idx => $text) {
        if ($propLine === null && str_contains($text, 'protected Input $login_email;')) {
            $propLine = $idx + 1;
        }
        if ($handlerStart === null && preg_match('/public function onSubmitLogin\s*\(/', $text) === 1) {
            $handlerStart = $idx + 1;
        } elseif ($handlerStart !== null && $handlerEnd === null && $text === '    }') {
            $handlerEnd = $idx + 1;
        }
    }

    expect($propLine)->not->toBeNull()
        ->and($handlerStart)->not->toBeNull()
        ->and($handlerEnd)->not->toBeNull();

    // Property lookup
    $propResp = $this->postJson('/_usim/design/api/code-target', [
        'screen' => 'vendor/Auth/Login',
        'target' => 'property',
        'component' => 'login_email',
    ])->assertOk();

    expect($propResp->json('line'))->toBe($propLine)
        ->and($propResp->json('created'))->toBeFalse()
        ->and($propResp->json('opened_via'))->toBe('url')
        ->and($propResp->json('open_url'))->toBeTrue()
        ->and($propResp->json('editor_url'))->toStartWith('vscode://file/');

    // Handler lookup
    $handlerResp = $this->postJson('/_usim/design/api/code-target', [
        'screen' => 'vendor/Auth/Login',
        'target' => 'handler',
        'component' => 'btn_submit_login',
        'action' => 'submit_login',
        'create_if_missing' => false,
    ])->assertOk();

    expect($handlerResp->json('line'))->toBeGreaterThanOrEqual($handlerStart)
        ->and($handlerResp->json('line'))->toBeLessThanOrEqual($handlerEnd)
        ->and($handlerResp->json('created'))->toBeFalse();

    // YAML node lookup
    $yamlLines = preg_split('/\r\n|\n|\r/', (string) file_get_contents(base_path('packages/idei/usim/src/Screens/Auth/login.layout.yaml')));
    expect($yamlLines)->toBeArray();
    $yamlLine = null;
    foreach ($yamlLines as $idx => $text) {
        if (str_contains($text, 'btn_submit_login:')) {
            $yamlLine = $idx + 1;
            break;
        }
    }
    expect($yamlLine)->not->toBeNull();

    $yamlResp = $this->postJson('/_usim/design/api/code-target', [
        'screen' => 'vendor/Auth/Login',
        'target' => 'yaml',
        'component' => 'btn_submit_login',
    ])->assertOk();

    expect($yamlResp->json('line'))->toBe($yamlLine)
        ->and($yamlResp->json('created'))->toBeFalse();

    // Missing property -> 404
    $this->postJson('/_usim/design/api/code-target', [
        'screen' => 'vendor/Auth/Login',
        'target' => 'property',
        'component' => 'nope_missing',
    ])->assertNotFound();
});

test('DesignPreviewCompiler isolates numeric IDs above 900000000 when isolateIds is true', function (): void {
    $normalizer = new LayoutAstNormalizer;
    $compiler = app(DesignPreviewCompiler::class);

    $ast = $normalizer->parseYamlToAst(<<<'YAML'
name: iso_wrapper
grid:
  cols: [1fr]
  children:
    - cnt_inner:
        grid:
          cols: [1fr]
          children:
            - btn_ping: { label: Ping, action: ping }
YAML);

    $compiled = $compiler->compileSlot($ast, isolateIds: true);
    $numericKeys = array_filter(array_keys($compiled), fn ($k) => is_int($k) || (is_string($k) && ctype_digit($k)));
    expect($numericKeys)->not->toBeEmpty();

    $validParents = array_map('strval', $numericKeys);
    $validParents[] = 'design-canvas-mount';

    foreach ($numericKeys as $key) {
        expect((int) $key)->toBeGreaterThanOrEqual(900000000);
        $parent = $compiled[$key]['parent'] ?? null;
        if (is_int($parent) || is_string($parent)) {
            expect($validParents)->toContain((string) $parent);
        }
    }
});

test('DesignPreviewCompiler neutralizes verification-gated and disabled buttons for design interaction', function (): void {
    $normalizer = new LayoutAstNormalizer;
    $compiler = app(DesignPreviewCompiler::class);

    $ast = $normalizer->parseYamlToAst(<<<'YAML'
name: gate_wrapper
grid:
  cols: [1fr]
  children:
    - btn_gated: { label: Send, action: send, requires_verification: true }
    - btn_off: { label: Off, action: off, enabled: false }
    - btn_on: { label: On, action: on }
YAML);

    $compiled = $compiler->compileSlot($ast);
    $byName = collect($compiled)->filter(fn ($v) => is_array($v) && isset($v['name']))->keyBy('name');

    $gated = $byName->get('btn_gated');
    expect($gated)->not->toBeNull()
        ->and($gated['requires_verification'] ?? null)->toBeFalse()
        ->and($gated['data_attributes']['design-gated'] ?? null)->toBe('verification');

    $off = $byName->get('btn_off');
    expect($off)->not->toBeNull()
        ->and($off['enabled'] ?? null)->toBeTrue()
        ->and($off['data_attributes']['design-disabled'] ?? null)->toBe('1');

    $on = $byName->get('btn_on');
    expect($on)->not->toBeNull()
        ->and($on['data_attributes']['design-disabled'] ?? null)->toBeNull()
        ->and($on['data_attributes']['design-gated'] ?? null)->toBeNull();
});
