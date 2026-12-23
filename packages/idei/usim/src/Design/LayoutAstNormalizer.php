<?php

declare(strict_types=1);

namespace Idei\Usim\Design;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\CardGrid;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Image;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\Label;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\RichText;
use Idei\Usim\Components\Select;
use Idei\Usim\Components\Split;
use Idei\Usim\Components\Table;
use Idei\Usim\Components\Textarea;
use Idei\Usim\Components\Uploader;
use Idei\Usim\Support\LayoutLoader\ComponentSlotResolver;
use InvalidArgumentException;
use Symfony\Component\Yaml\Yaml;

/**
 * Bidirectional converter between declarative USIM `.layout.yaml` files and the
 * normalized tree AST manipulated by USIM Layout Studio.
 */
final class LayoutAstNormalizer
{
    /** @var list<string> */
    private const ROOT_META_KEYS = ['name', 'i18n', 'refresh', 'timers'];

    /** @var list<string> */
    private const SLOT_META_KEYS = ['open', 'size', 'fallback', 'persist_on_navigate', 'screen', 'params', 'name'];

    /** @var list<string> */
    private const STRUCTURAL_NODE_KEYS = ['grid', 'children', 'slots', 'name', 'refresh', 'timers', 'i18n'];

    private int $uidCounter = 0;

    public function __construct(
        private readonly ComponentSlotResolver $slotResolver = new ComponentSlotResolver,
    ) {}

    /**
     * Parse raw `.layout.yaml` text into a normalized Layout Studio AST.
     *
     * @return array{
     *     name: string,
     *     i18n: mixed,
     *     refresh: ?array<int|string, mixed>,
     *     timers: ?array<int|string, mixed>,
     *     root: array<string, mixed>,
     *     slots: array<string, array<string, mixed>>
     * }
     */
    public function parseYamlToAst(string $yaml): array
    {
        $this->uidCounter = 0;
        $parsed = Yaml::parse($yaml);
        if (! is_array($parsed)) {
            throw new InvalidArgumentException('Layout YAML root must be a mapping.');
        }

        /** @var array<string, mixed> $definition */
        $definition = $parsed;
        $rootName = isset($definition['name']) && is_string($definition['name']) && trim($definition['name']) !== ''
            ? trim($definition['name'])
            : 'screen_wrapper';

        $rootNode = $this->normalizeContainerNode($rootName, $definition, isRoot: true);

        $slots = [];
        if (isset($definition['slots']) && is_array($definition['slots'])) {
            foreach ($definition['slots'] as $slotKey => $slotConfig) {
                if (! is_string($slotKey) || trim($slotKey) === '' || ! is_array($slotConfig)) {
                    continue;
                }
                /** @var array<string, mixed> $slotRule */
                $slotRule = $slotConfig;
                $slotName = trim($slotKey);
                $slots[$slotName] = $this->normalizeSlot($slotName, $slotRule);
            }
        }

        return [
            'name' => $rootName,
            'i18n' => $definition['i18n'] ?? null,
            'refresh' => isset($definition['refresh']) && is_array($definition['refresh']) ? $definition['refresh'] : null,
            'timers' => isset($definition['timers']) && is_array($definition['timers']) ? $definition['timers'] : null,
            'root' => $rootNode,
            'slots' => $slots,
        ];
    }

    /**
     * Convert a normalized Layout Studio AST back into an array definition accepted by `LayoutOrchestrator`.
     *
     * @param  array<string, mixed>  $ast
     * @return array<string, mixed>
     */
    public function astToDefinitionArray(array $ast): array
    {
        $rootNode = isset($ast['root']) && is_array($ast['root']) ? $ast['root'] : [];
        $rootName = isset($ast['name']) && is_string($ast['name']) && trim($ast['name']) !== ''
            ? trim($ast['name'])
            : (isset($rootNode['name']) && is_string($rootNode['name']) ? trim($rootNode['name']) : 'screen_wrapper');

        $out = ['name' => $rootName];

        $rootProps = isset($rootNode['props']) && is_array($rootNode['props']) ? $rootNode['props'] : [];
        foreach ($rootProps as $key => $val) {
            if (! is_string($key) || in_array($key, self::ROOT_META_KEYS, true) || in_array($key, self::STRUCTURAL_NODE_KEYS, true)) {
                continue;
            }
            $out[$key] = $val;
        }

        if (($ast['i18n'] ?? null) !== null && $ast['i18n'] !== '') {
            $out['i18n'] = $ast['i18n'];
        }

        if (isset($ast['refresh']) && is_array($ast['refresh']) && $ast['refresh'] !== []) {
            $out['refresh'] = $ast['refresh'];
        }

        if (isset($ast['timers']) && is_array($ast['timers']) && $ast['timers'] !== []) {
            $out['timers'] = $ast['timers'];
        }

        $rootGrid = $this->serializeContainerBody($rootNode);
        if (isset($rootGrid['grid'])) {
            $out['grid'] = $rootGrid['grid'];
        } elseif (isset($rootGrid['children'])) {
            $out['children'] = $rootGrid['children'];
        }

        if (isset($ast['slots']) && is_array($ast['slots']) && $ast['slots'] !== []) {
            $serializedSlots = [];
            foreach ($ast['slots'] as $slotKey => $slotData) {
                if (! is_string($slotKey) || ! is_array($slotData)) {
                    continue;
                }
                $serializedSlots[$slotKey] = $this->serializeSlot($slotData);
            }
            if ($serializedSlots !== []) {
                $out['slots'] = $serializedSlots;
            }
        }

        return $out;
    }

    /**
     * Serialize a normalized Layout Studio AST into clean, idiomatic USIM `.layout.yaml`.
     *
     * @param  array<string, mixed>  $ast
     */
    public function serializeAstToYaml(array $ast): string
    {
        $definition = $this->astToDefinitionArray($ast);

        return $this->renderYamlDocument($definition)."\n";
    }

    /**
     * Flatten all component nodes across `root` and every `slot` (for PHP/Request synchronization).
     *
     * @param  array<string, mixed>  $ast
     * @return list<array{name: string, type: string, is_container: bool, props: array<string, mixed>, slot: string}>
     */
    public function flattenNodes(array $ast): array
    {
        $collected = [];
        $root = isset($ast['root']) && is_array($ast['root']) ? $ast['root'] : null;
        if ($root !== null) {
            $this->collectChildren($root, 'main', $collected);
        }

        if (isset($ast['slots']) && is_array($ast['slots'])) {
            foreach ($ast['slots'] as $slotKey => $slotData) {
                if (! is_string($slotKey) || ! is_array($slotData)) {
                    continue;
                }
                $slotNode = isset($slotData['node']) && is_array($slotData['node']) ? $slotData['node'] : $slotData;
                $this->collectChildren($slotNode, $slotKey, $collected);
            }
        }

        return $collected;
    }

    /**
     * @param  array<int|string, mixed>  $container
     * @param  list<array{name: string, type: string, is_container: bool, props: array<string, mixed>, slot: string}>  $collected
     */
    private function collectChildren(array $container, string $slot, array &$collected): void
    {
        $children = isset($container['children']) && is_array($container['children']) ? $container['children'] : [];
        foreach ($children as $child) {
            if (! is_array($child)) {
                continue;
            }
            $name = isset($child['name']) && is_string($child['name']) ? trim($child['name']) : '';
            if ($name !== '') {
                /** @var array<string, mixed> $props */
                $props = isset($child['props']) && is_array($child['props']) ? $child['props'] : [];
                $collected[] = [
                    'name' => $name,
                    'type' => isset($child['type']) && is_string($child['type']) ? $child['type'] : 'input',
                    'is_container' => (bool) ($child['is_container'] ?? false),
                    'props' => $props,
                    'slot' => $slot,
                ];
            }

            if (isset($child['children']) && is_array($child['children'])) {
                $this->collectChildren($child, $slot, $collected);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return array<string, mixed>
     */
    private function normalizeSlot(string $slotName, array $rule): array
    {
        $meta = [];
        foreach (self::SLOT_META_KEYS as $key) {
            if (array_key_exists($key, $rule)) {
                $meta[$key] = $rule[$key];
            }
        }

        $containerName = isset($rule['name']) && is_string($rule['name']) && trim($rule['name']) !== ''
            ? trim($rule['name'])
            : "slot_{$slotName}";

        $nodeRule = array_diff_key($rule, array_flip(self::SLOT_META_KEYS));

        return [
            'slot' => $slotName,
            'meta' => $meta,
            'node' => $this->normalizeContainerNode($containerName, $nodeRule, isRoot: true),
        ];
    }

    /**
     * @param  array<int|string, mixed>  $slotData
     * @return array<string, mixed>
     */
    private function serializeSlot(array $slotData): array
    {
        $out = [];
        $meta = isset($slotData['meta']) && is_array($slotData['meta']) ? $slotData['meta'] : [];
        foreach (self::SLOT_META_KEYS as $key) {
            if (array_key_exists($key, $meta) && $meta[$key] !== null && $meta[$key] !== '') {
                $out[$key] = $meta[$key];
            }
        }

        $node = isset($slotData['node']) && is_array($slotData['node']) ? $slotData['node'] : [];
        $props = isset($node['props']) && is_array($node['props']) ? $node['props'] : [];
        foreach ($props as $key => $val) {
            if (! is_string($key) || in_array($key, self::STRUCTURAL_NODE_KEYS, true)) {
                continue;
            }
            $out[$key] = $val;
        }

        $body = $this->serializeContainerBody($node);
        if (isset($body['grid'])) {
            $out['grid'] = $body['grid'];
        } elseif (isset($body['children'])) {
            $out['children'] = $body['children'];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return array<string, mixed>
     */
    private function normalizeContainerNode(string $name, array $rule, bool $isRoot = false): array
    {
        $props = [];
        foreach ($rule as $key => $val) {
            if (! is_string($key)) {
                continue;
            }
            if (in_array($key, self::STRUCTURAL_NODE_KEYS, true)) {
                continue;
            }
            $props[$key] = $val;
        }

        $gridConfig = null;
        $rawChildren = [];

        if (isset($rule['grid']) && is_array($rule['grid'])) {
            $gridConfig = [];
            foreach ($rule['grid'] as $gKey => $gVal) {
                if (! is_string($gKey) || $gKey === 'children') {
                    continue;
                }
                $gridConfig[$gKey] = $gVal;
            }
            if (isset($rule['grid']['children']) && is_array($rule['grid']['children'])) {
                $rawChildren = $rule['grid']['children'];
            }
        } elseif (isset($rule['children']) && is_array($rule['children'])) {
            $rawChildren = $rule['children'];
        }

        $children = $this->normalizeChildrenList($rawChildren);

        return [
            '_uid' => $this->nextUid(),
            'name' => $name,
            'type' => 'container',
            'is_container' => true,
            'is_root' => $isRoot,
            'props' => $props,
            'grid' => $gridConfig,
            'children' => $children,
        ];
    }

    /**
     * @param  array<int|string, mixed>  $rawChildren
     * @return list<array<string, mixed>>
     */
    private function normalizeChildrenList(array $rawChildren): array
    {
        $nodes = [];
        foreach ($rawChildren as $key => $entry) {
            if (is_int($key) && is_string($entry) && trim($entry) !== '') {
                $name = trim($entry);
                $nodes[] = $this->normalizeLeafOrContainer($name, []);

                continue;
            }

            if (is_int($key) && is_array($entry) && count($entry) === 1) {
                $entryKey = array_key_first($entry);
                $entryVal = $entry[$entryKey];
                if (is_string($entryKey) && trim($entryKey) !== '') {
                    /** @var array<string, mixed> $childRule */
                    $childRule = is_array($entryVal) ? $entryVal : [];
                    $nodes[] = $this->normalizeLeafOrContainer(trim($entryKey), $childRule);

                    continue;
                }
            }

            if (is_string($key) && trim($key) !== '') {
                /** @var array<string, mixed> $childRule */
                $childRule = is_array($entry) ? $entry : [];
                $nodes[] = $this->normalizeLeafOrContainer(trim($key), $childRule);
            }
        }

        return $nodes;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return array<string, mixed>
     */
    private function normalizeLeafOrContainer(string $name, array $rule): array
    {
        $isContainer = (isset($rule['grid']) && is_array($rule['grid']))
            || (isset($rule['children']) && is_array($rule['children']))
            || str_starts_with($name, 'cnt_')
            || (($rule['component'] ?? null) === 'container');

        if ($isContainer) {
            return $this->normalizeContainerNode($name, $rule, isRoot: false);
        }

        $type = $this->inferNodeType($name, $rule);
        $props = [];
        foreach ($rule as $key => $val) {
            if (! is_string($key) || in_array($key, ['grid', 'children'], true)) {
                continue;
            }
            $props[$key] = $val;
        }

        return [
            '_uid' => $this->nextUid(),
            'name' => $name,
            'type' => $type,
            'is_container' => false,
            'is_root' => false,
            'props' => $props,
            'grid' => null,
            'children' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function serializeContainerBody(array $node): array
    {
        $children = isset($node['children']) && is_array($node['children']) ? $node['children'] : [];
        $serializedChildren = [];
        foreach ($children as $child) {
            if (! is_array($child)) {
                continue;
            }
            $childName = isset($child['name']) && is_string($child['name']) ? trim($child['name']) : '';
            if ($childName === '') {
                continue;
            }
            $serializedChildren[] = [$childName => $this->serializeChildNode($child)];
        }

        if (isset($node['grid']) && is_array($node['grid'])) {
            $grid = [];
            foreach ($node['grid'] as $gKey => $gVal) {
                if (! is_string($gKey) || $gKey === 'children' || $gVal === null || $gVal === '') {
                    continue;
                }
                $grid[$gKey] = $gVal;
            }
            if ($serializedChildren !== []) {
                $grid['children'] = $serializedChildren;
            }

            return ['grid' => $grid];
        }

        if ($serializedChildren !== []) {
            return ['children' => $serializedChildren];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function serializeChildNode(array $node): array
    {
        $out = [];
        $props = isset($node['props']) && is_array($node['props']) ? $node['props'] : [];
        foreach ($props as $key => $val) {
            if (! is_string($key) || in_array($key, ['grid', 'children'], true)) {
                continue;
            }
            if ($val === null) {
                continue;
            }
            $out[$key] = $val;
        }

        if ((bool) ($node['is_container'] ?? false)) {
            $body = $this->serializeContainerBody($node);
            if (isset($body['grid'])) {
                $out['grid'] = $body['grid'];
            } elseif (isset($body['children'])) {
                $out['children'] = $body['children'];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function inferNodeType(string $name, array $rule): string
    {
        $class = $this->slotResolver->resolveComponentClassForSlot($name, $rule);

        return match ($class) {
            Container::class => 'container',
            Input::class => 'input',
            Textarea::class => 'textarea',
            Select::class => 'select',
            Checkbox::class => 'checkbox',
            RichText::class => 'rich_text',
            Uploader::class => 'uploader',
            Button::class => 'button',
            NewLabel::class, Label::class => 'new_label',
            Image::class => 'image',
            ItemList::class => 'item_list',
            Table::class => 'table',
            CardGrid::class => 'card_grid',
            Split::class => 'split',
            default => $this->inferFallbackTypeFromProps($name, $rule),
        };
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function inferFallbackTypeFromProps(string $name, array $rule): string
    {
        if (isset($rule['action']) && ! isset($rule['service'])) {
            return 'button';
        }
        if (isset($rule['text']) && ! isset($rule['placeholder']) && ! isset($rule['label'])) {
            return 'new_label';
        }
        if (isset($rule['rows'])) {
            return 'textarea';
        }
        if (isset($rule['storage']) && isset($rule['max_files'])) {
            return 'uploader';
        }
        if (str_contains($name, 'accept') || str_contains($name, 'agree') || str_contains($name, 'remember')) {
            return 'checkbox';
        }

        return 'input';
    }

    private function nextUid(): string
    {
        $this->uidCounter++;

        return 'node_'.$this->uidCounter;
    }

    /**
     * Render a clean, idiomatic USIM YAML string (compact scalar lists like `cols: [1fr, 1fr]`).
     *
     * @param  array<string, mixed>  $data
     */
    private function renderYamlDocument(array $data): string
    {
        $lines = [];
        $this->dumpMapping($data, 0, $lines);

        return implode("\n", $lines);
    }

    /**
     * @param  array<int|string, mixed>  $map
     * @param  list<string>  $lines
     */
    private function dumpMapping(array $map, int $indent, array &$lines): void
    {
        $pad = str_repeat(' ', $indent);
        foreach ($map as $key => $value) {
            $keyStr = (string) $key;
            if (is_array($value)) {
                if ($value === []) {
                    $lines[] = "{$pad}{$keyStr}: {}";

                    continue;
                }
                if ($this->isCompactScalarList($value)) {
                    $lines[] = "{$pad}{$keyStr}: [".$this->formatScalarList(array_values($value)).']';

                    continue;
                }
                if (array_is_list($value)) {
                    $lines[] = "{$pad}{$keyStr}:";
                    $this->dumpSequence($value, $indent + 2, $lines);

                    continue;
                }
                $lines[] = "{$pad}{$keyStr}:";
                $this->dumpMapping($value, $indent + 2, $lines);

                continue;
            }

            $lines[] = "{$pad}{$keyStr}: ".$this->formatScalar($value);
        }
    }

    /**
     * @param  list<mixed>  $list
     * @param  list<string>  $lines
     */
    private function dumpSequence(array $list, int $indent, array &$lines): void
    {
        $pad = str_repeat(' ', $indent);
        foreach ($list as $item) {
            if (! is_array($item)) {
                $lines[] = "{$pad}- ".$this->formatScalar($item);

                continue;
            }

            if (count($item) === 1 && ! array_is_list($item)) {
                $entryKey = (string) array_key_first($item);
                $entryVal = $item[$entryKey];
                if (is_array($entryVal)) {
                    if ($entryVal === []) {
                        $lines[] = "{$pad}- {$entryKey}: {}";

                        continue;
                    }
                    if ($this->isInlineFlatMap($entryVal)) {
                        $lines[] = "{$pad}- {$entryKey}: { ".$this->formatInlineMap($entryVal).' }';

                        continue;
                    }
                    $lines[] = "{$pad}- {$entryKey}:";
                    $this->dumpMapping($entryVal, $indent + 4, $lines);

                    continue;
                }
                $lines[] = "{$pad}- {$entryKey}: ".$this->formatScalar($entryVal);

                continue;
            }

            $lines[] = "{$pad}-";
            $this->dumpMapping($item, $indent + 2, $lines);
        }
    }

    /**
     * @param  array<int|string, mixed>  $value
     */
    private function isCompactScalarList(array $value): bool
    {
        if (! array_is_list($value) || count($value) > 8) {
            return false;
        }
        foreach ($value as $item) {
            if (is_array($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int|string, mixed>  $map
     */
    private function isInlineFlatMap(array $map): bool
    {
        if (array_is_list($map) || count($map) > 5) {
            return false;
        }
        $totalLength = 0;
        foreach ($map as $k => $v) {
            if (is_array($v)) {
                return false;
            }
            $totalLength += strlen((string) $k) + strlen($this->formatScalar($v)) + 4;
        }

        return $totalLength <= 96;
    }

    /**
     * @param  list<mixed>  $list
     */
    private function formatScalarList(array $list): string
    {
        return implode(', ', array_map(fn (mixed $v): string => $this->formatScalar($v), $list));
    }

    /**
     * @param  array<int|string, mixed>  $map
     */
    private function formatInlineMap(array $map): string
    {
        $parts = [];
        foreach ($map as $k => $v) {
            $parts[] = "{$k}: ".$this->formatScalar($v);
        }

        return implode(', ', $parts);
    }

    private function formatScalar(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (! is_string($value)) {
            return '""';
        }
        if ($value === '') {
            return '""';
        }

        $needsQuotes = preg_match('/[:#{}\[\],&*!|>\'"%@`]|^\s|\s$|^(true|false|null|yes|no|on|off|~)$/i', $value) === 1
            || is_numeric($value)
            || str_contains($value, "\n");

        if (! $needsQuotes) {
            return $value;
        }

        return '"'.str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], $value).'"';
    }
}
