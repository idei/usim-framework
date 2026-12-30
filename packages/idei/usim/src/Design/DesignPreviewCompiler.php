<?php

declare(strict_types=1);

namespace Idei\Usim\Design;

use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\ItemList;
use Idei\Usim\DTOs\ClientContext;
use Idei\Usim\Support\ClientContextHolder;
use Idei\Usim\Support\LayoutLoader\ComponentSlotResolver;
use Idei\Usim\Support\LayoutLoader\LayoutApplicationContext;
use Idei\Usim\Support\LayoutLoader\LayoutOrchestrator;
use Idei\Usim\UI;

/**
 * Compiles any draft Layout Studio AST into a real USIM `UIRenderer` JSON tree
 * using USIM's authentic `LayoutOrchestrator`, enriched with `data-design-*` attributes
 * for WYSIWYG selection and drag-and-drop.
 */
final class DesignPreviewCompiler
{
    public function __construct(
        private readonly LayoutAstNormalizer $normalizer = new LayoutAstNormalizer,
        private readonly ComponentSlotResolver $slotResolver = new ComponentSlotResolver,
        private readonly DesignComponentPalette $palette = new DesignComponentPalette,
    ) {}

    /**
     * Compile the requested slot (`main`, `top_bar`, `left_panel`, etc.) of a draft AST
     * into real USIM JSON ready for `UIRenderer.render()`.
     *
     * @param  array<string, mixed>  $ast
     * @return array<int|string, array<string, mixed>>
     */
    public function compileSlot(
        array $ast,
        string $slot = 'main',
        ?string $callingContext = null,
        ?string $baseDir = null,
        bool $showHidden = true,
        bool $isolateIds = false,
        ?ClientContext $clientContext = null,
    ): array {
        $hadExplicitContext = ClientContextHolder::hasExplicitContext();
        $previousContext = ClientContextHolder::current();

        if ($clientContext !== null) {
            ClientContextHolder::set($clientContext);
        }

        try {
            return $this->compileSlotInternal(
                ast: $ast,
                slot: $slot,
                callingContext: $callingContext,
                baseDir: $baseDir,
                showHidden: $showHidden,
                isolateIds: $isolateIds,
            );
        } finally {
            if ($clientContext !== null) {
                if ($hadExplicitContext) {
                    ClientContextHolder::set($previousContext);
                } else {
                    ClientContextHolder::clear();
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $ast
     * @return array<int|string, array<string, mixed>>
     */
    private function compileSlotInternal(
        array $ast,
        string $slot,
        ?string $callingContext,
        ?string $baseDir,
        bool $showHidden,
        bool $isolateIds,
    ): array {
        $targetNode = $this->resolveSlotContainerNode($ast, $slot);
        if ($targetNode === null) {
            return [];
        }

        $slotAst = [
            'name' => isset($targetNode['name']) && is_string($targetNode['name']) ? $targetNode['name'] : 'design_preview_root',
            'i18n' => $ast['i18n'] ?? null,
            'root' => $targetNode,
            'slots' => [],
        ];

        /** @var array<string, mixed> $definition */
        $definition = $this->sanitizePreviewDefinition($this->normalizer->astToDefinitionArray($slotAst));

        $rootName = isset($definition['name']) && is_string($definition['name']) && $definition['name'] !== ''
            ? $definition['name']
            : 'design_preview_root';

        $rootContainer = UI::container($rootName, $callingContext ?? 'design_preview')
            ->parent('design-canvas-mount');

        $this->mountAstChildren($rootContainer, $targetNode);

        $orchestrator = LayoutOrchestrator::createDefault();
        $orchestrator->applyToContainer(
            $rootContainer,
            $definition,
            new LayoutApplicationContext(
                callingContext: $callingContext,
                autoTranslate: ($ast['i18n'] ?? null) === 'auto' || ($ast['i18n'] ?? null) === true,
                baseDir: $baseDir,
            ),
        );

        $this->seedSampleCollectionItems($rootContainer);

        /** @var array<int|string, array<string, mixed>> $json */
        $json = $rootContainer->toJson();

        $nodeIndex = $this->indexNodesByName($targetNode);

        $annotated = $this->annotateWithDesignMetadata($json, $nodeIndex, $showHidden);

        return $isolateIds ? $this->remapIds($annotated) : $annotated;
    }

    /**
     * Remap numeric component IDs into an isolated range so in-app overlay previews
     * never collide with the live Screen's deterministic `data-component-id` values.
     *
     * @param  array<int|string, array<string, mixed>>  $json
     * @return array<int|string, array<string, mixed>>
     */
    private function remapIds(array $json): array
    {
        /** @var array<string, int> $idMap */
        $idMap = [];
        $counter = 0;

        foreach (array_keys($json) as $key) {
            if (is_int($key) || ctype_digit($key)) {
                $idMap[(string) $key] = 900000000 + $counter;
                $counter++;
            }
        }

        $remapped = [];
        foreach ($json as $key => $config) {
            $keyStr = (string) $key;
            $newKey = $idMap[$keyStr] ?? $key;

            if (array_key_exists('parent', $config) && (is_int($config['parent']) || is_string($config['parent']))) {
                $parentStr = (string) $config['parent'];
                if (isset($idMap[$parentStr])) {
                    $config['parent'] = $idMap[$parentStr];
                }
            }

            $remapped[$newKey] = $config;
        }

        return $remapped;
    }

    /**
     * Recursively instantiate child UIElement instances on `$container` matching the AST
     * so `LayoutOrchestrator` can apply every declarative rule, grid track, span, and translation.
     *
     * @param  array<int|string, mixed>  $astNode
     */
    private function mountAstChildren(Container $container, array $astNode): void
    {
        $children = isset($astNode['children']) && is_array($astNode['children']) ? $astNode['children'] : [];
        foreach ($children as $child) {
            if (! is_array($child)) {
                continue;
            }
            $name = isset($child['name']) && is_string($child['name']) ? trim($child['name']) : '';
            if ($name === '') {
                continue;
            }

            if ((bool) ($child['is_container'] ?? false)) {
                $sub = UI::container($name);
                $this->mountAstChildren($sub, $child);
                $container->add($sub);

                continue;
            }

            /** @var array<string, mixed> $props */
            $props = isset($child['props']) && is_array($child['props']) ? $child['props'] : [];
            $type = isset($child['type']) && is_string($child['type']) ? $child['type'] : '';

            $element = $this->slotResolver->instantiateElementForSlot($name, $props);
            if ($element === null) {
                $class = $this->palette->componentClassForType($type) ?? Input::class;
                $element = new $class($name);
            }

            $container->add($element);
        }
    }

    /**
     * @param  array<string, mixed>  $ast
     * @return array<int|string, mixed>|null
     */
    private function resolveSlotContainerNode(array $ast, string $slot): ?array
    {
        if ($slot === 'main' || $slot === 'content' || $slot === '') {
            return isset($ast['root']) && is_array($ast['root']) ? $ast['root'] : null;
        }

        $slots = isset($ast['slots']) && is_array($ast['slots']) ? $ast['slots'] : [];
        if (! isset($slots[$slot]) || ! is_array($slots[$slot])) {
            return null;
        }

        $slotData = $slots[$slot];
        if (isset($slotData['node']) && is_array($slotData['node'])) {
            return $slotData['node'];
        }

        return $slotData;
    }

    /**
     * Strip live-backend side-effects (`service`, `timers`, `refresh`) during offline visual preview
     * so preview never runs unintended DB queries or starts timers.
     *
     * @param  array<int|string, mixed>  $node
     * @return array<int|string, mixed>
     */
    private function sanitizePreviewDefinition(array $node): array
    {
        unset($node['timers'], $node['refresh']);

        foreach ($node as $key => $val) {
            if ($key === 'service' || $key === 'job_subject') {
                unset($node[$key]);

                continue;
            }
            if (is_array($val)) {
                $node[$key] = $this->sanitizePreviewDefinition($val);
            }
        }

        return $node;
    }

    /**
     * Populate realistic placeholder rows on empty `ItemList` widgets in preview mode.
     */
    private function seedSampleCollectionItems(Container $container): void
    {
        foreach ($container->getChildren() as $child) {
            if ($child instanceof ItemList) {
                $child->items([
                    ['id' => 1, 'label' => 'Sample item #1', 'subtitle' => 'Preview item subtitle', 'badge' => 'Active', 'badge_style' => 'primary'],
                    ['id' => 2, 'label' => 'Sample item #2', 'subtitle' => 'Second preview record', 'badge' => 'Draft', 'badge_style' => 'secondary'],
                    ['id' => 3, 'label' => 'Sample item #3', 'subtitle' => 'Third preview record'],
                ]);
            } elseif ($child instanceof Container) {
                $this->seedSampleCollectionItems($child);
            }
        }
    }

    /**
     * @param  array<int|string, mixed>  $node
     * @return array<string, array{uid: string, type: string, is_container: bool, is_root: bool}>
     */
    private function indexNodesByName(array $node): array
    {
        $index = [];
        $this->collectNodeMeta($node, $index);

        return $index;
    }

    /**
     * @param  array<int|string, mixed>  $node
     * @param  array<string, array{uid: string, type: string, is_container: bool, is_root: bool}>  $index
     */
    private function collectNodeMeta(array $node, array &$index): void
    {
        $name = isset($node['name']) && is_string($node['name']) ? trim($node['name']) : '';
        $uid = isset($node['_uid']) && is_string($node['_uid']) ? $node['_uid'] : '';
        if ($name !== '' && $uid !== '') {
            $index[$name] = [
                'uid' => $uid,
                'type' => isset($node['type']) && is_string($node['type']) ? $node['type'] : 'container',
                'is_container' => (bool) ($node['is_container'] ?? false),
                'is_root' => (bool) ($node['is_root'] ?? false),
            ];
        }

        $children = isset($node['children']) && is_array($node['children']) ? $node['children'] : [];
        foreach ($children as $child) {
            if (is_array($child)) {
                $this->collectNodeMeta($child, $index);
            }
        }
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $json
     * @param  array<string, array{uid: string, type: string, is_container: bool, is_root: bool}>  $nodeIndex
     * @return array<int|string, array<string, mixed>>
     */
    private function annotateWithDesignMetadata(array $json, array $nodeIndex, bool $showHidden): array
    {
        foreach ($json as $id => $config) {
            $name = isset($config['name']) && is_string($config['name']) ? $config['name'] : '';
            $meta = $nodeIndex[$name] ?? null;

            $dataAttrs = isset($config['data_attributes']) && is_array($config['data_attributes'])
                ? $config['data_attributes']
                : [];

            if ($meta !== null) {
                $dataAttrs['design-uid'] = $meta['uid'];
                $dataAttrs['design-type'] = $meta['type'];
                $dataAttrs['design-name'] = $name;
                if ($meta['is_container']) {
                    $dataAttrs['design-container'] = '1';
                }
                if ($meta['is_root']) {
                    $dataAttrs['design-root'] = '1';
                }
            }

            $isHidden = ($config['visible'] ?? true) === false;
            if ($isHidden && $showHidden) {
                $config['visible'] = true;
                $dataAttrs['design-hidden'] = '1';
            }

            if (($config['requires_verification'] ?? false) === true) {
                $config['requires_verification'] = false;
                $dataAttrs['design-gated'] = 'verification';
            }
            if (array_key_exists('enabled', $config) && $config['enabled'] === false) {
                $config['enabled'] = true;
                $dataAttrs['design-disabled'] = '1';
            }
            if (($config['disabled'] ?? false) === true) {
                $config['disabled'] = false;
                $dataAttrs['design-disabled'] = '1';
            }

            $config['data_attributes'] = $dataAttrs;
            $json[$id] = $config;
        }

        return $json;
    }
}
