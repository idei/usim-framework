<?php

declare(strict_types=1);

namespace Idei\Usim\Design\Map;

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

/**
 * Persists and merges user customizations for the USIM Architecture Map
 * in root `usim-map.yaml` (2D node positions, custom edge labels, manual edges,
 * manual external/legacy stores, and viewport state).
 */
final class DesignMapStore
{
    /** @var list<string> */
    private const VALID_PORTS = [
        'top-1',
        'top-2',
        'right-1',
        'right-2',
        'bottom-1',
        'bottom-2',
        'left-1',
        'left-2',
    ];

    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem,
        private readonly ?string $mapPath = null,
    ) {}

    public function resolvePath(): string
    {
        return $this->mapPath ?? base_path('usim-map.yaml');
    }

    public function relativePath(): string
    {
        $path = str_replace('\\', '/', $this->resolvePath());
        try {
            $base = rtrim(str_replace('\\', '/', base_path()), '/').'/';
            if (str_starts_with($path, $base)) {
                return substr($path, strlen($base));
            }
        } catch (\Throwable) {
            // ignore
        }

        return basename($path);
    }

    /**
     * @return array{
     *     version: int,
     *     viewport: array{x: float, y: float, zoom: float},
     *     view: array{vendor_mode: string, group_by_folder: bool, show_testing: bool, spotlight: bool},
     *     folders: list<string>,
     *     groups: array<string, array{collapsed?: bool, x?: float, y?: float}>,
     *     nodes: array<string, array{x: float, y: float}>,
     *     edge_labels: array<string, string>,
     *     edge_ports: array<string, array{source_port?: string, target_port?: string}>,
     *     manual_edges: list<array{id: string, from: string, to: string, label: string, kind: string}>,
     *     manual_stores: list<array{id: string, label: string, subtitle: string, store_kind: string, connection: string, offline: bool, ephemeral: bool, x: float, y: float}>
     * }
     */
    public function load(): array
    {
        $empty = [
            'version' => 1,
            'viewport' => ['x' => 0.0, 'y' => 0.0, 'zoom' => 1.0],
            'view' => $this->defaultView(),
            'folders' => [],
            'groups' => [],
            'nodes' => [],
            'edge_labels' => [],
            'edge_ports' => [],
            'manual_edges' => [],
            'manual_stores' => [],
        ];

        $path = $this->resolvePath();
        if (! $this->filesystem->exists($path)) {
            return $empty;
        }

        try {
            $parsed = Yaml::parse($this->filesystem->get($path));
        } catch (\Throwable) {
            return $empty;
        }

        if (! is_array($parsed)) {
            return $empty;
        }

        $viewport = $this->normalizeViewport($parsed['viewport'] ?? null);
        $view = $this->normalizeView($parsed['view'] ?? null);
        $folders = $this->normalizeFolders($parsed['folders'] ?? null);
        $groups = $this->normalizeGroups($parsed['groups'] ?? null);
        $nodes = $this->normalizeNodes($parsed['nodes'] ?? null);
        $edgeLabels = $this->normalizeEdgeLabels($parsed['edge_labels'] ?? null);
        $edgePorts = $this->normalizeEdgePorts($parsed['edge_ports'] ?? null);
        $manualEdges = $this->normalizeManualEdges($parsed['manual_edges'] ?? null);
        $manualStores = $this->normalizeManualStores($parsed['manual_stores'] ?? null);

        return [
            'version' => 1,
            'viewport' => $viewport,
            'view' => $view,
            'folders' => $folders,
            'groups' => $groups,
            'nodes' => $nodes,
            'edge_labels' => $edgeLabels,
            'edge_ports' => $edgePorts,
            'manual_edges' => $manualEdges,
            'manual_stores' => $manualStores,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function save(array $payload): string
    {
        $normalized = [
            'version' => 1,
            'viewport' => $this->normalizeViewport($payload['viewport'] ?? null),
            'view' => $this->normalizeView($payload['view'] ?? null),
            'folders' => $this->normalizeFolders($payload['folders'] ?? null),
            'groups' => $this->normalizeGroups($payload['groups'] ?? null),
            'nodes' => $this->normalizeNodes($payload['nodes'] ?? null),
            'edge_labels' => $this->normalizeEdgeLabels($payload['edge_labels'] ?? null),
            'edge_ports' => $this->normalizeEdgePorts($payload['edge_ports'] ?? null),
            'manual_edges' => $this->normalizeManualEdges($payload['manual_edges'] ?? null),
            'manual_stores' => $this->normalizeManualStores($payload['manual_stores'] ?? null),
        ];

        ksort($normalized['groups']);
        ksort($normalized['nodes']);
        ksort($normalized['edge_labels']);
        ksort($normalized['edge_ports']);

        $yaml = Yaml::dump($normalized, 4, 2);
        $path = $this->resolvePath();
        $this->filesystem->ensureDirectoryExists(dirname($path));
        $this->filesystem->put($path, $yaml);

        return $this->relativePath();
    }

    /**
     * Register a reusable folder/domain in `usim-map.yaml` if it is not already present.
     *
     * Returns `true` when the folder was newly added and persisted, `false` if already present or invalid.
     */
    public function ensureFolder(string $folder): bool
    {
        $normalized = self::normalizeFolder($folder);
        if ($normalized === null) {
            return false;
        }

        $saved = $this->load();
        foreach ($saved['folders'] as $existing) {
            if (strtolower($existing) === strtolower($normalized)) {
                return false;
            }
        }

        $saved['folders'][] = $normalized;
        $this->save($saved);

        return true;
    }

    /**
     * Remove a declared folder/domain from `usim-map.yaml` if present.
     */
    public function removeFolder(string $folder): bool
    {
        $normalized = self::normalizeFolder($folder);
        if ($normalized === null || ! $this->filesystem->exists($this->resolvePath())) {
            return false;
        }

        $saved = $this->load();
        $filtered = array_values(array_filter(
            $saved['folders'],
            static fn (string $existing): bool => strtolower($existing) !== strtolower($normalized),
        ));

        if (count($filtered) === count($saved['folders'])) {
            return false;
        }

        $saved['folders'] = $filtered;
        $this->save($saved);

        return true;
    }

    /**
     * Normalize a single folder/domain path into canonical slash-separated StudlyCase segments.
     */
    public static function normalizeFolder(string $raw): ?string
    {
        $clean = trim(str_replace('\\', '/', trim($raw)), '/');
        if ($clean === '') {
            return null;
        }

        if (preg_match('/^[A-Za-z][A-Za-z0-9_]*(\/[A-Za-z][A-Za-z0-9_]*)*$/', $clean) !== 1) {
            return null;
        }

        return $clean;
    }

    /**
     * @param  array{
     *     nodes: list<array<string, mixed>>,
     *     edges: list<array<string, mixed>>,
     *     models?: list<array<string, mixed>>,
     *     data_model?: array{tables: list<array<string, mixed>>, relations: list<array<string, mixed>>},
     *     summary: array<string, int>
     * }  $scanned
     * @param  array{
     *     version: int,
     *     viewport: array{x: float, y: float, zoom: float},
     *     view?: array{vendor_mode: string, group_by_folder: bool, show_testing: bool, spotlight: bool},
     *     folders?: list<string>,
     *     groups?: array<string, array{collapsed?: bool, x?: float, y?: float}>,
     *     nodes: array<string, array{x: float, y: float}>,
     *     edge_labels: array<string, string>,
     *     edge_ports?: array<string, array{source_port?: string, target_port?: string}>,
     *     manual_edges: list<array{id: string, from: string, to: string, label: string, kind: string}>,
     *     manual_stores: list<array{id: string, label: string, subtitle: string, store_kind: string, connection: string, offline: bool, ephemeral: bool, x: float, y: float}>
     * }  $saved
     * @return array{
     *     nodes: list<array<string, mixed>>,
     *     edges: list<array<string, mixed>>,
     *     models: list<array<string, mixed>>,
     *     data_model: array{tables: list<array<string, mixed>>, relations: list<array<string, mixed>>},
     *     viewport: array{x: float, y: float, zoom: float},
     *     view: array{vendor_mode: string, group_by_folder: bool, show_testing: bool, spotlight: bool},
     *     folders: list<string>,
     *     groups: array<string, array{collapsed?: bool, x?: float, y?: float}>,
     *     edge_ports: array<string, array{source_port?: string, target_port?: string}>,
     *     summary: array<string, int>,
     *     map_file: string,
     *     has_saved_map: bool
     * }
     */
    public function mergeWithGraph(array $scanned, array $saved): array
    {
        $nodes = $scanned['nodes'];
        $nodeIds = [];

        foreach ($nodes as &$node) {
            $id = is_string($node['id'] ?? null) ? $node['id'] : '';
            $nodeIds[$id] = true;
            if (isset($saved['nodes'][$id])) {
                $node['x'] = $saved['nodes'][$id]['x'];
                $node['y'] = $saved['nodes'][$id]['y'];
            }
        }
        unset($node);

        foreach ($saved['manual_stores'] as $store) {
            if (isset($nodeIds[$store['id']])) {
                continue;
            }
            $savedPos = $saved['nodes'][$store['id']] ?? null;
            $nodes[] = [
                'id' => $store['id'],
                'type' => 'datastore',
                'label' => $store['label'],
                'subtitle' => $store['subtitle'] !== '' ? $store['subtitle'] : $store['store_kind'],
                'file' => '',
                'relative_file' => 'usim-map.yaml',
                'line' => 1,
                'origin' => 'app',
                'folder' => '',
                'group_id' => null,
                'is_testing' => false,
                'x' => $savedPos['x'] ?? $store['x'],
                'y' => $savedPos['y'] ?? $store['y'],
                'manual' => true,
                'meta' => [
                    'store_kind' => $store['store_kind'],
                    'connection' => $store['connection'],
                    'driver' => $store['store_kind'],
                    'offline' => $store['offline'],
                    'ephemeral' => $store['ephemeral'],
                    'tables' => [],
                    'manual' => true,
                ],
            ];
            $nodeIds[$store['id']] = true;
        }

        $edgePorts = $saved['edge_ports'] ?? [];
        $edges = $scanned['edges'];
        foreach ($edges as &$edge) {
            $id = is_string($edge['id'] ?? null) ? $edge['id'] : '';
            if (isset($saved['edge_labels'][$id])) {
                $edge['label'] = $saved['edge_labels'][$id];
            }
            if (isset($edgePorts[$id])) {
                if (isset($edgePorts[$id]['source_port'])) {
                    $edge['source_port'] = $edgePorts[$id]['source_port'];
                }
                if (isset($edgePorts[$id]['target_port'])) {
                    $edge['target_port'] = $edgePorts[$id]['target_port'];
                }
            }
        }
        unset($edge);

        foreach ($saved['manual_edges'] as $manualEdge) {
            if (! isset($nodeIds[$manualEdge['from']], $nodeIds[$manualEdge['to']])) {
                continue;
            }
            $edgeItem = [
                'id' => $manualEdge['id'],
                'from' => $manualEdge['from'],
                'to' => $manualEdge['to'],
                'kind' => $manualEdge['kind'],
                'label' => $saved['edge_labels'][$manualEdge['id']] ?? $manualEdge['label'],
                'default_label' => $manualEdge['label'],
                'manual' => true,
            ];
            if (isset($edgePorts[$manualEdge['id']])) {
                if (isset($edgePorts[$manualEdge['id']]['source_port'])) {
                    $edgeItem['source_port'] = $edgePorts[$manualEdge['id']]['source_port'];
                }
                if (isset($edgePorts[$manualEdge['id']]['target_port'])) {
                    $edgeItem['target_port'] = $edgePorts[$manualEdge['id']]['target_port'];
                }
            }
            $edges[] = $edgeItem;
        }

        $summary = [];
        foreach ($nodes as $n) {
            $t = is_string($n['type'] ?? null) ? $n['type'] : '';
            $summary[$t] = ($summary[$t] ?? 0) + 1;
        }
        $summary['edges'] = count($edges);

        return [
            'nodes' => $nodes,
            'edges' => $edges,
            'models' => $scanned['models'] ?? [],
            'data_model' => $scanned['data_model'] ?? ['tables' => [], 'relations' => []],
            'viewport' => $saved['viewport'],
            'view' => $saved['view'] ?? $this->defaultView(),
            'folders' => $saved['folders'] ?? [],
            'groups' => $saved['groups'] ?? [],
            'edge_ports' => $edgePorts,
            'summary' => $summary,
            'map_file' => $this->relativePath(),
            'has_saved_map' => $this->filesystem->exists($this->resolvePath()),
        ];
    }

    /**
     * @return array{vendor_mode: string, group_by_folder: bool, show_testing: bool, spotlight: bool}
     */
    private function defaultView(): array
    {
        return [
            'vendor_mode' => 'hidden',
            'group_by_folder' => true,
            'show_testing' => false,
            'spotlight' => true,
        ];
    }

    /**
     * @return array{vendor_mode: string, group_by_folder: bool, show_testing: bool, spotlight: bool}
     */
    private function normalizeView(mixed $raw): array
    {
        $defaults = $this->defaultView();
        if (! is_array($raw)) {
            return $defaults;
        }

        $vendorMode = is_string($raw['vendor_mode'] ?? null) ? strtolower(trim($raw['vendor_mode'])) : $defaults['vendor_mode'];
        if (! in_array($vendorMode, ['hidden', 'referenced', 'all'], true)) {
            $vendorMode = $defaults['vendor_mode'];
        }

        return [
            'vendor_mode' => $vendorMode,
            'group_by_folder' => array_key_exists('group_by_folder', $raw) ? (bool) $raw['group_by_folder'] : $defaults['group_by_folder'],
            'show_testing' => array_key_exists('show_testing', $raw) ? (bool) $raw['show_testing'] : $defaults['show_testing'],
            'spotlight' => array_key_exists('spotlight', $raw) ? (bool) $raw['spotlight'] : $defaults['spotlight'],
        ];
    }

    /**
     * @return list<string>
     */
    private function normalizeFolders(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $folders = [];
        $seenLower = [];
        foreach ($raw as $entry) {
            if (! is_string($entry)) {
                continue;
            }
            $clean = trim(str_replace('\\', '/', trim($entry)), '/');
            if ($clean === '') {
                continue;
            }
            if (preg_match('/^[A-Za-z][A-Za-z0-9_]*(\/[A-Za-z][A-Za-z0-9_]*)*$/', $clean) !== 1) {
                continue;
            }
            $key = strtolower($clean);
            if (isset($seenLower[$key])) {
                continue;
            }
            $seenLower[$key] = true;
            $folders[] = $clean;
        }

        sort($folders, SORT_NATURAL | SORT_FLAG_CASE);

        return $folders;
    }

    /**
     * @return array<string, array{collapsed?: bool, x?: float, y?: float}>
     */
    private function normalizeGroups(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $groups = [];
        foreach ($raw as $id => $entry) {
            if (! is_string($id) || trim($id) === '' || ! is_array($entry)) {
                continue;
            }
            $clean = [];
            if (array_key_exists('collapsed', $entry)) {
                $clean['collapsed'] = (bool) $entry['collapsed'];
            }
            if (is_numeric($entry['x'] ?? null)) {
                $clean['x'] = round((float) $entry['x'], 1);
            }
            if (is_numeric($entry['y'] ?? null)) {
                $clean['y'] = round((float) $entry['y'], 1);
            }
            if ($clean !== []) {
                $groups[trim($id)] = $clean;
            }
        }

        return $groups;
    }

    /**
     * @return array{x: float, y: float, zoom: float}
     */
    private function normalizeViewport(mixed $raw): array
    {
        if (! is_array($raw)) {
            return ['x' => 0.0, 'y' => 0.0, 'zoom' => 1.0];
        }

        $x = is_numeric($raw['x'] ?? null) ? (float) $raw['x'] : 0.0;
        $y = is_numeric($raw['y'] ?? null) ? (float) $raw['y'] : 0.0;
        $zoom = is_numeric($raw['zoom'] ?? null) ? (float) $raw['zoom'] : 1.0;

        return [
            'x' => round($x, 1),
            'y' => round($y, 1),
            'zoom' => round(max(0.2, min(2.5, $zoom)), 3),
        ];
    }

    /**
     * @return array<string, array{x: float, y: float}>
     */
    private function normalizeNodes(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $nodes = [];
        foreach ($raw as $id => $pos) {
            if (! is_string($id) || trim($id) === '' || ! is_array($pos)) {
                continue;
            }
            if (! is_numeric($pos['x'] ?? null) || ! is_numeric($pos['y'] ?? null)) {
                continue;
            }
            $nodes[$id] = [
                'x' => round((float) $pos['x'], 1),
                'y' => round((float) $pos['y'], 1),
            ];
        }

        return $nodes;
    }

    /**
     * @return array<string, string>
     */
    private function normalizeEdgeLabels(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $labels = [];
        foreach ($raw as $id => $label) {
            if (! is_string($id) || trim($id) === '' || ! is_string($label)) {
                continue;
            }
            $trimmed = trim($label);
            if ($trimmed !== '') {
                $labels[$id] = $trimmed;
            }
        }

        return $labels;
    }

    /**
     * @return array<string, array{source_port?: string, target_port?: string}>
     */
    private function normalizeEdgePorts(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $ports = [];
        foreach ($raw as $id => $entry) {
            if (! is_string($id) || trim($id) === '' || ! is_array($entry)) {
                continue;
            }
            $clean = [];
            $source = is_string($entry['source_port'] ?? null) ? trim($entry['source_port']) : '';
            $target = is_string($entry['target_port'] ?? null) ? trim($entry['target_port']) : '';
            if (in_array($source, self::VALID_PORTS, true)) {
                $clean['source_port'] = $source;
            }
            if (in_array($target, self::VALID_PORTS, true)) {
                $clean['target_port'] = $target;
            }
            if ($clean !== []) {
                $ports[trim($id)] = $clean;
            }
        }

        return $ports;
    }

    /**
     * @return list<array{id: string, from: string, to: string, label: string, kind: string}>
     */
    private function normalizeManualEdges(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $edges = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $id = is_string($item['id'] ?? null) ? trim($item['id']) : '';
            $from = is_string($item['from'] ?? null) ? trim($item['from']) : '';
            $to = is_string($item['to'] ?? null) ? trim($item['to']) : '';
            $label = is_string($item['label'] ?? null) ? trim($item['label']) : 'uses';
            $kind = is_string($item['kind'] ?? null) ? trim($item['kind']) : 'manual';

            if ($id === '' || $from === '' || $to === '' || $from === $to) {
                continue;
            }

            $edges[] = [
                'id' => $id,
                'from' => $from,
                'to' => $to,
                'label' => $label !== '' ? $label : 'uses',
                'kind' => $kind !== '' ? $kind : 'manual',
            ];
        }

        return $edges;
    }

    /**
     * @return list<array{id: string, label: string, subtitle: string, store_kind: string, connection: string, offline: bool, ephemeral: bool, x: float, y: float}>
     */
    private function normalizeManualStores(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $stores = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $id = is_string($item['id'] ?? null) ? trim($item['id']) : '';
            $label = is_string($item['label'] ?? null) ? trim($item['label']) : '';
            if ($id === '' || $label === '') {
                continue;
            }
            $stores[] = [
                'id' => $id,
                'label' => $label,
                'subtitle' => is_string($item['subtitle'] ?? null) ? trim($item['subtitle']) : '',
                'store_kind' => is_string($item['store_kind'] ?? null) ? trim($item['store_kind']) : 'external',
                'connection' => is_string($item['connection'] ?? null) ? trim($item['connection']) : '',
                'offline' => (bool) ($item['offline'] ?? false),
                'ephemeral' => (bool) ($item['ephemeral'] ?? false),
                'x' => is_numeric($item['x'] ?? null) ? round((float) $item['x'], 1) : 1760.0,
                'y' => is_numeric($item['y'] ?? null) ? round((float) $item['y'], 1) : 480.0,
            ];
        }

        return $stores;
    }
}
