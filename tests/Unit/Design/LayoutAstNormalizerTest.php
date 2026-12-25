<?php

declare(strict_types=1);

use Idei\Usim\Design\DesignPreviewCompiler;
use Idei\Usim\Design\LayoutAstNormalizer;

test('LayoutAstNormalizer round-trips real declarative layouts cleanly and compiles via LayoutOrchestrator', function (): void {
    $normalizer = new LayoutAstNormalizer;
    $compiler = new DesignPreviewCompiler($normalizer);

    $layouts = [
        base_path('packages/idei/usim/src/Screens/Auth/login.layout.yaml'),
        base_path('packages/idei/usim/src/Screens/Admin/users-manager.layout.yaml'),
        base_path('packages/idei/usim/src/Screens/Admin/roles-manager.layout.yaml'),
    ];

    foreach ($layouts as $yamlPath) {
        $raw = (string) file_get_contents($yamlPath);
        $ast = $normalizer->parseYamlToAst($raw);

        expect($ast['name'])->not->toBe('')
            ->and($ast['root']['is_container'])->toBeTrue()
            ->and($ast['root']['children'])->not->toBeEmpty();

        $reserialized = $normalizer->serializeAstToYaml($ast);
        $reparsed = $normalizer->parseYamlToAst($reserialized);

        expect($reparsed['name'])->toBe($ast['name'])
            ->and(array_keys($reparsed['slots']))->toBe(array_keys($ast['slots']))
            ->and(count($normalizer->flattenNodes($reparsed)))->toBe(count($normalizer->flattenNodes($ast)));

        $previewUi = $compiler->compileSlot($reparsed, 'main', null, dirname($yamlPath), showHidden: true);
        expect($previewUi)->not->toBeEmpty();

        // Every rendered node with a matching AST name carries data-design-uid
        $hasDesignUid = false;
        foreach ($previewUi as $cfg) {
            if (isset($cfg['data_attributes']['design-uid'])) {
                $hasDesignUid = true;
                break;
            }
        }
        expect($hasDesignUid)->toBeTrue();
    }
});

test('DesignPreviewCompiler reveals hidden nodes with data-design-hidden when showHidden is enabled', function (): void {
    $normalizer = new LayoutAstNormalizer;
    $compiler = new DesignPreviewCompiler($normalizer);

    $yaml = <<<'YAML'
name: test_wrapper
appearance: card
grid:
  cols: [1fr]
  gap: m
  children:
    - lbl_visible: { text: "Hello" }
    - cnt_secret:
        visible: false
        appearance: subtle
        grid:
          cols: [1fr]
          children:
            - input_secret: { label: "Secret", visible: false }
YAML;

    $ast = $normalizer->parseYamlToAst($yaml);
    $preview = $compiler->compileSlot($ast, 'main', null, null, showHidden: true);

    $secretCfg = null;
    foreach ($preview as $cfg) {
        if (($cfg['name'] ?? null) === 'cnt_secret') {
            $secretCfg = $cfg;
            break;
        }
    }

    expect($secretCfg)->not->toBeNull()
        ->and($secretCfg['visible'])->toBeTrue()
        ->and($secretCfg['data_attributes']['design-hidden'] ?? null)->toBe('1');
});
