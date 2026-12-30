<?php

namespace Idei\Usim\Components;

use Idei\Usim\Concerns\HasGap;
use Idei\Usim\Concerns\HasMargin;
use Idei\Usim\Concerns\HasPadding;
use Idei\Usim\Concerns\HasSizing;
use Idei\Usim\Contracts\Gapable;
use Idei\Usim\Contracts\Marginable;
use Idei\Usim\Contracts\Paddable;
use Idei\Usim\Contracts\Sizeable;
use Idei\Usim\Contracts\UIElement;
use Idei\Usim\Enums\AlignItems;
use Idei\Usim\Enums\ContainerAppearance;
use Idei\Usim\Enums\JustifyContent;
use Idei\Usim\Enums\LayoutType;
use Idei\Usim\Screen;
use Idei\Usim\Support\ContainerLayoutLoader;
use Idei\Usim\Support\UIIdGenerator;
use Idei\Usim\ValueObjects\Size;

/**
 * Composite UI Container that can hold and manage child UI elements
 *
 * This class implements the Composite pattern, allowing UI elements to be
 * organized in a tree structure. It provides methods to add, remove, update,
 * and find child elements, as well as recursive JSON serialization.
 */
class Container implements Gapable, Marginable, Paddable, Sizeable, UIElement
{
    use HasGap, HasMargin, HasPadding, HasSizing;

    protected int $id;

    protected string $type = 'container';

    protected ?string $name = null;

    public ?string $debugInfo = null;

    protected int|string|null $parent = null;

    /** @var array<string, mixed> */
    protected array $config = [];

    /** @var array<int|string, UIElement> Map of element ID to UIElement instance */
    protected array $children = [];

    /** @var array<string, mixed>|null Legacy elements array for backward compatibility */
    public ?array $legacyElements = null;

    /** @var array<string, mixed>|null Declarative layout definition (.layout.yaml) */
    protected ?array $layoutDefinition = null;

    /** @var string|null Screen or class context used to resolve relative i18n keys in layouts */
    protected ?string $layoutContext = null;

    /** @var bool Whether convention-based auto-translation is enabled for this container's layout */
    protected bool $layoutAutoTranslate = false;

    /** @var string|null Base directory of the loaded .layout.yaml file for relative includes */
    protected ?string $layoutBaseDir = null;

    /** @var string|null Resolved filesystem path of the loaded .layout.yaml file */
    protected ?string $layoutSourcePath = null;

    /**
     * Declarative layout slot metadata (when this container acts as an AbstractLayout slot).
     *
     * @var array{name: string, aliases: list<string>, screen: ?string, persist_on_navigate: bool}|null
     */
    protected ?array $layoutSlotMeta = null;

    /** Locale in which this root container tree was originally built (server-side snapshot metadata only). */
    protected ?string $snapshotLocale = null;

    /** ClientContext fingerprint in which this root container tree was built (server-side snapshot metadata only). */
    protected ?string $snapshotClientContext = null;

    public function __construct(?string $name = null, ?string $context = null)
    {
        $this->name = $name;

        if ($context === null) {
            // Detectar automáticamente el contexto desde la clase que invoca o contexto activo
            $context = UIIdGenerator::getCurrentContext() ?? $this->detectCallingContext();
        }

        // Generar ID según si tiene nombre o no
        if ($this->name !== null) {
            // ID DETERMINÍSTICO: Usar generador centralizado
            $this->id = UIIdGenerator::generateFromName($context, $this->name);
        } else {
            // ID AUTO-INCREMENT: Para contenedores temporales
            $this->id = UIIdGenerator::generate($context);
        }

        $this->config = [
            'type' => $this->type,
            'name' => $this->name,
            'visible' => true,
            'layout' => LayoutType::VERTICAL->value,
            'parent' => null,
            'root' => false,
            'appearance' => 'plain',
            'tabs' => [],
            'tabs_active' => null,
            'tabs_on_change' => null,
            'tabs_on_close' => null,
            'tabs_colors' => [
                'list_background_color' => null,
                'border_color' => null,
                'tab_color' => null,
                'tab_text_color' => null,
                'active_tab_color' => null,
                'active_tab_text_color' => null,
                'disabled_tab_color' => null,
                'disabled_tab_text_color' => null,
                'close_color' => null,
                'close_hover_color' => null,
            ],

            // Flexbox properties
            'flex_direction' => null,
            'justify_content' => null,
            'align_items' => null,
            'align_content' => null,
            'flex_wrap' => null,
            'flex_grow' => null,
            'flex_shrink' => null,
            'flex_basis' => null,
            'order' => null,

            // Grid properties
            'grid_template_columns' => null,
            'grid_template_rows' => null,
            'grid_template_areas' => null,
            'grid_auto_columns' => null,
            'grid_auto_rows' => null,
            'grid_auto_flow' => null,
            'grid_column' => null,
            'grid_row' => null,
            'grid_area' => null,
            'justify_self' => null,
            'align_self' => null,

            // Gap/Spacing
            'gap' => null,
            'row_gap' => null,
            'column_gap' => null,

            // Padding
            'padding' => null,
            'padding_top' => null,
            'padding_right' => null,
            'padding_bottom' => null,
            'padding_left' => null,

            // Margin
            'margin' => null,
            'margin_top' => null,
            'margin_right' => null,
            'margin_bottom' => null,
            'margin_left' => null,

            // Sizing
            'width' => null,
            'height' => null,
            'min_width' => null,
            'min_height' => null,
            'max_width' => null,
            'max_height' => null,

            // Visual styling
            'background_color' => null,
            'background_image' => null,
            'background_size' => null,
            'background_position' => null,
            'border' => null,
            'border_radius' => 0,
            'box_shadow' => 0,
            'opacity' => null,

            // Position
            'position' => null,
            'top' => null,
            'right' => null,
            'bottom' => null,
            'left' => null,
            'z_index' => null,

            // Overflow & Scroll
            'overflow' => null,
            'overflow_x' => null,
            'overflow_y' => null,
            'scroll_behavior' => null,

            // Display
            'display' => null,

            // Responsive
            'responsive' => [],
            'breakpoints' => [],
            'hide_on' => [],
            'show_on' => [],

            // Custom
            'custom_class' => null,
            'custom_style' => null,
            'data_attributes' => [],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function isContainer(): bool
    {
        return true;
    }

    /**
     * {@inheritDoc}
     */
    /**
     * @param  array<string, mixed>  $data
     */
    public static function deserialize(int $id, array $data): Container
    {
        $container = new self;
        $container->id = $id;

        $type = $data['type'] ?? 'container';
        $container->type = is_string($type) ? $type : 'container';

        $name = $data['name'] ?? null;
        $container->name = is_string($name) ? $name : null;

        $parent = $data['parent'] ?? null;
        $container->parent = is_int($parent) || is_string($parent) || $parent === null ? $parent : null;

        if (isset($data['_locale'])) {
            if (is_string($data['_locale']) && $data['_locale'] !== '') {
                $container->snapshotLocale = $data['_locale'];
            }
            unset($data['_locale']);
        }

        if (isset($data['_client_context'])) {
            if (is_string($data['_client_context']) && $data['_client_context'] !== '') {
                $container->snapshotClientContext = $data['_client_context'];
            }
            unset($data['_client_context']);
        }

        $container->config = array_merge($container->config, $data);

        return $container;
    }

    /**
     * {@inheritDoc}
     */
    public function connectChild(UIElement $element): void
    {
        $this->add($element);
    }

    /**
     * {@inheritDoc}
     */
    public function postConnect(): void
    {
        // No-op for container
    }

    public function toString(): string
    {
        return "Container(id={$this->id}, name={$this->name})";
    }

    /**
     * {@inheritDoc}
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Get the container name
     *
     * @return string|null Container name or null if not set
     */
    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * {@inheritDoc}
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * {@inheritDoc}
     */
    public function isVisible(): bool
    {
        return (bool) ($this->config['visible'] ?? true);
    }

    /**
     * {@inheritDoc}
     */
    public function setVisible(bool $visible): self
    {
        return $this->setConfig('visible', $visible);
    }

    /**
     * {@inheritDoc}
     */
    protected function setConfig(string $key, mixed $value): static
    {
        $this->config[$key] = $value;

        return $this;
    }

    /**
     * Fluent API for setting visibility
     */
    public function visible(bool $visible = true): self
    {
        return $this->setVisible($visible);
    }

    /**
     * Set the root flag for this container
     *
     * @param  bool  $root  True if this is the root container, false otherwise
     * @return self For method chaining
     */
    public function root(bool $root = true): self
    {
        $this->config['root'] = $root;

        return $this;
    }

    /**
     * Set the modal layer / stack index for this container
     */
    public function modalLayerIndex(int $index): self
    {
        $this->config['_layer_index'] = $index;

        return $this;
    }

    /**
     * Record the locale in which this container tree was built (never serialized to client JSON).
     */
    public function setSnapshotLocale(?string $locale): self
    {
        $this->snapshotLocale = ($locale !== null && trim($locale) !== '')
            ? strtolower(trim($locale))
            : null;

        return $this;
    }

    /**
     * Get the locale in which this container tree was built, if recorded.
     */
    public function getSnapshotLocale(): ?string
    {
        return $this->snapshotLocale;
    }

    /**
     * Record the ClientContext fingerprint in which this container tree was built (never serialized to client JSON).
     */
    public function setSnapshotClientContext(?string $fingerprint): self
    {
        $this->snapshotClientContext = ($fingerprint !== null && trim($fingerprint) !== '')
            ? trim($fingerprint)
            : null;

        return $this;
    }

    /**
     * Get the ClientContext fingerprint in which this container tree was built, if recorded.
     */
    public function getSnapshotClientContext(): ?string
    {
        return $this->snapshotClientContext;
    }

    /**
     * Check if this container is marked as root
     *
     * @return bool True if root, false otherwise
     */
    public function isRoot(): bool
    {
        return (bool) ($this->config['root'] ?? false);
    }

    /**
     * Set the name for this container
     *
     * @param  string|null  $name  The container name
     * @return self For method chaining
     */
    public function name(?string $name): self
    {
        $this->name = $name;

        return $this;
    }

    /**
     * Set the name for this container
     *
     * @param  string|null  $name  The container name
     * @return self For method chaining
     */
    public function setName(?string $name): self
    {
        $this->name = $name;
        if ($name !== null) {
            $this->config['name'] = $name;
        } else {
            unset($this->config['name']);
        }

        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function setId(int $id): static
    {
        $this->id = $id;

        return $this;
    }

    /**
     * Reindex a direct or nested child component when its ID changes.
     */
    public function reindexChild(int|string $oldId, int|string $newId): void
    {
        $oldKey = (string) $oldId;
        $newKey = (string) $newId;

        if (array_key_exists($oldKey, $this->children)) {
            $newChildren = [];
            foreach ($this->children as $key => $child) {
                if ((string) $key === $oldKey) {
                    $newChildren[$newKey] = $child;
                } else {
                    $newChildren[$key] = $child;
                }
            }
            $this->children = $newChildren;

            return;
        }

        foreach ($this->children as $child) {
            if ($child instanceof Container) {
                $child->reindexChild($oldId, $newId);
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function getParent(): int|string|null
    {
        return $this->parent;
    }

    /**
     * {@inheritDoc}
     */
    public function setParent(int|string|null $parent): self
    {
        $this->parent = $parent;
        $this->config['parent'] = $parent;

        return $this;
    }

    /**
     * Set the parent reference for this container
     *
     * @param  int|string|null  $parent  The parent (int = parent ID, string = parent name, null = delete)
     * @return self For method chaining
     */
    public function parent(int|string|null $parent): self
    {
        return $this->setParent($parent);
    }

    /**
     * Assign this container to a named or identified tab within another tabbed container.
     *
     * @param  int|string|null  $tab  The target tab id/name, or null to clear it
     */
    public function tab(int|string|null $tab): self
    {
        if ($tab === null) {
            unset($this->config['tab']);

            return $this;
        }

        $this->config['tab'] = is_string($tab) ? trim($tab) : $tab;

        return $this;
    }

    /**
     * Assign this container to a specific layout slot by name or 1-based position within a parent container.
     *
     * @param  int|string|null  $slot  Target slot name or 1-based position, or null to clear it
     */
    public function slot(int|string|null $slot): self
    {
        if ($slot === null) {
            unset($this->config['slot']);

            return $this;
        }

        $this->config['slot'] = is_string($slot) ? trim($slot) : $slot;

        return $this;
    }

    /**
     * Get the explicitly assigned layout slot, if any.
     */
    public function getSlot(): int|string|null
    {
        $slot = $this->config['slot'] ?? null;

        return is_int($slot) || is_string($slot) ? $slot : null;
    }

    /**
     * Attach declarative page-layout slot metadata (used by AbstractLayout auto-registration).
     *
     * @param  list<string>  $aliases
     */
    public function layoutSlot(
        string $name,
        array $aliases = [],
        ?string $screen = null,
        bool $persistOnNavigate = true
    ): static {
        $meta = [
            'name' => $name,
            'aliases' => $aliases,
            'screen' => $screen,
            'persist_on_navigate' => $persistOnNavigate,
        ];
        $this->layoutSlotMeta = $meta;
        $this->config['_layout_slot_meta'] = $meta;

        $dataAttrs = isset($this->config['data_attributes']) && is_array($this->config['data_attributes'])
            ? $this->config['data_attributes']
            : [];
        $dataAttrs['layout-slot'] = $name;
        $this->config['data_attributes'] = $dataAttrs;

        return $this;
    }

    /**
     * Get declarative page-layout slot metadata, if any.
     *
     * @return array{name: string, aliases: list<string>, screen: ?string, persist_on_navigate: bool}|null
     */
    public function getLayoutSlotMeta(): ?array
    {
        if ($this->layoutSlotMeta !== null) {
            return $this->layoutSlotMeta;
        }

        $raw = $this->config['_layout_slot_meta'] ?? null;
        if (is_array($raw) && is_string($raw['name'] ?? null) && trim($raw['name']) !== '') {
            $aliases = [];
            if (isset($raw['aliases']) && is_array($raw['aliases'])) {
                foreach ($raw['aliases'] as $alias) {
                    if (is_string($alias) && trim($alias) !== '') {
                        $aliases[] = trim($alias);
                    }
                }
            }

            $screen = is_string($raw['screen'] ?? null) && trim($raw['screen']) !== ''
                ? trim($raw['screen'])
                : null;

            $this->layoutSlotMeta = [
                'name' => trim($raw['name']),
                'aliases' => $aliases,
                'screen' => $screen,
                'persist_on_navigate' => array_key_exists('persist_on_navigate', $raw) ? (bool) $raw['persist_on_navigate'] : true,
            ];

            return $this->layoutSlotMeta;
        }

        return null;
    }

    /**
     * Mark this container as a portal projected into a named AbstractLayout slot (e.g. left_panel, right_panel, status_bar).
     */
    public function portalSlot(
        ?string $slot,
        bool $open = true,
        ?string $size = null,
        string $fallback = 'ignore',
        bool $persistOnNavigate = false
    ): static {
        if ($slot === null || trim($slot) === '') {
            return $this->clearPortalTarget();
        }

        $this->config['portal_slot'] = trim($slot);
        $this->config['portal_open'] = $open;
        if ($size !== null && trim($size) !== '') {
            $this->config['portal_size'] = trim($size);
        } else {
            unset($this->config['portal_size']);
        }
        $this->config['portal_fallback'] = $fallback;
        $this->config['portal_persist_on_navigate'] = $persistOnNavigate;

        return $this;
    }

    /**
     * Remove portal metadata from this container (e.g. when degrading via `fallback: inline`).
     */
    public function clearPortalTarget(): static
    {
        unset(
            $this->config['portal_slot'],
            $this->config['portal_open'],
            $this->config['portal_size'],
            $this->config['portal_fallback'],
            $this->config['portal_persist_on_navigate'],
            $this->config['portal_target_id'],
            $this->config['portal_unmounted']
        );

        return $this;
    }

    /**
     * Get the target layout slot name if this container is a Screen portal.
     */
    public function getPortalSlot(): ?string
    {
        $slot = $this->config['portal_slot'] ?? null;

        return is_string($slot) && trim($slot) !== '' ? trim($slot) : null;
    }

    /**
     * Get complete portal metadata if this container is projected into a layout slot.
     *
     * @return array{slot: string, open: bool, size: ?string, fallback: string, persist_on_navigate: bool, target_id: ?int, unmounted: bool}|null
     */
    public function getPortalMeta(): ?array
    {
        $slot = $this->getPortalSlot();
        if ($slot === null) {
            return null;
        }

        $size = $this->config['portal_size'] ?? null;
        $fallback = $this->config['portal_fallback'] ?? 'ignore';
        $targetId = $this->config['portal_target_id'] ?? null;

        return [
            'slot' => $slot,
            'open' => array_key_exists('portal_open', $this->config) ? (bool) $this->config['portal_open'] : true,
            'size' => is_string($size) && trim($size) !== '' ? trim($size) : null,
            'fallback' => is_string($fallback) && trim($fallback) !== '' ? trim($fallback) : 'ignore',
            'persist_on_navigate' => (bool) ($this->config['portal_persist_on_navigate'] ?? false),
            'target_id' => is_int($targetId) ? $targetId : (is_string($targetId) && ctype_digit($targetId) ? (int) $targetId : null),
            'unmounted' => (bool) ($this->config['portal_unmounted'] ?? false),
        ];
    }

    /**
     * Update the resolved canonical portal slot name (e.g. 'status_bar' -> 'status_bar_center').
     */
    public function setPortalSlotName(string $slot): static
    {
        $this->config['portal_slot'] = trim($slot);

        return $this;
    }

    /**
     * Set or clear the resolved DOM target container ID for a portal container.
     */
    public function portalTargetId(?int $containerId): static
    {
        if ($containerId === null) {
            unset($this->config['portal_target_id']);
        } else {
            $this->config['portal_target_id'] = $containerId;
        }

        return $this;
    }

    public function getPortalTargetId(): ?int
    {
        $id = $this->config['portal_target_id'] ?? null;

        return is_int($id) ? $id : (is_string($id) && ctype_digit($id) ? (int) $id : null);
    }

    /**
     * Mark whether this portal is currently unmounted in DOM (e.g. `fallback: ignore` when slot does not exist).
     */
    public function portalUnmounted(bool $unmounted = true): static
    {
        if ($unmounted) {
            $this->config['portal_unmounted'] = true;
        } else {
            unset($this->config['portal_unmounted']);
        }

        return $this;
    }

    public function isPortalUnmounted(): bool
    {
        return (bool) ($this->config['portal_unmounted'] ?? false);
    }

    /**
     * Store declarative `screen:` slot entries declared in this container's `.layout.yaml`.
     *
     * @param  list<array{slot: string, screen: string, params: array<int|string, mixed>, open: bool, size: ?string, fallback: string, persist_on_navigate: bool}>  $screens
     */
    public function setDeclaredSlotScreens(array $screens): static
    {
        if ($screens === []) {
            unset($this->config['_declared_slot_screens']);
        } else {
            $this->config['_declared_slot_screens'] = $screens;
        }

        return $this;
    }

    /**
     * Get declarative `screen:` slot entries stored on this container or its descendants.
     *
     * @return list<array{slot: string, screen: string, params: array<int|string, mixed>, open: bool, size: ?string, fallback: string, persist_on_navigate: bool}>
     */
    public function getDeclaredSlotScreens(): array
    {
        /** @var list<array{slot: string, screen: string, params: array<int|string, mixed>, open: bool, size: ?string, fallback: string, persist_on_navigate: bool}> $result */
        $result = [];

        if (isset($this->config['_declared_slot_screens']) && is_array($this->config['_declared_slot_screens'])) {
            foreach ($this->config['_declared_slot_screens'] as $entry) {
                if (is_array($entry) && is_string($entry['slot'] ?? null) && is_string($entry['screen'] ?? null)) {
                    $params = isset($entry['params']) && is_array($entry['params']) ? $entry['params'] : [];
                    $size = is_string($entry['size'] ?? null) ? $entry['size'] : null;
                    $fallback = is_string($entry['fallback'] ?? null) ? $entry['fallback'] : 'ignore';
                    $result[] = [
                        'slot' => $entry['slot'],
                        'screen' => $entry['screen'],
                        'params' => $params,
                        'open' => (bool) ($entry['open'] ?? true),
                        'size' => $size,
                        'fallback' => $fallback,
                        'persist_on_navigate' => (bool) ($entry['persist_on_navigate'] ?? false),
                    ];
                }
            }
        }

        foreach ($this->children as $child) {
            if ($child instanceof self) {
                $result = array_merge($result, $child->getDeclaredSlotScreens());
            }
        }

        return $result;
    }

    /**
     * Recursively collect all portal containers attached inside this container tree.
     *
     * @return list<self>
     */
    public function collectPortalContainers(): array
    {
        $portals = [];
        if ($this->getPortalSlot() !== null) {
            $portals[] = $this;
        }

        foreach ($this->children as $child) {
            if ($child instanceof self) {
                $portals = array_merge($portals, $child->collectPortalContainers());
            }
        }

        return $portals;
    }

    /**
     * Move an existing child element to the beginning of this container's children list.
     */
    public function moveChildToStart(int|string $childId): static
    {
        $key = (string) $childId;
        if (! array_key_exists($key, $this->children)) {
            return $this;
        }

        $target = $this->children[$key];
        unset($this->children[$key]);
        $this->children = [$key => $target] + $this->children;

        return $this;
    }

    /**
     * Mark which pane ('first' or 'second') this container belongs to inside a parent Split.
     */
    public function splitPane(?string $pane): static
    {
        $dataAttrs = isset($this->config['data_attributes']) && is_array($this->config['data_attributes'])
            ? $this->config['data_attributes']
            : [];

        if ($pane === 'first' || $pane === 'second') {
            $dataAttrs['split-pane'] = $pane;
        } else {
            unset($dataAttrs['split-pane']);
        }

        $this->config['data_attributes'] = $dataAttrs;

        return $this;
    }

    /**
     * Set the layout type or load a declarative YAML layout file for this container.
     *
     * @param  LayoutType|string  $layout  LayoutType enum or path/name of a .layout.yaml file
     * @return self For method chaining
     */
    public function layout(LayoutType|string $layout): self
    {
        if ($layout instanceof LayoutType) {
            $this->config['layout'] = $layout->value;

            return $this;
        }

        $enumCase = LayoutType::tryFrom(strtolower(trim($layout)));
        if ($enumCase !== null) {
            $this->config['layout'] = $enumCase->value;

            return $this;
        }

        return $this->layoutFile($layout);
    }

    /**
     * Load and apply a declarative YAML layout definition (.layout.yaml) to this container.
     * When $path is null, resolves `<kebab-screen-name>.layout.yaml` in the calling Screen's directory.
     */
    public function layoutFile(?string $path = null, ?string $callingContext = null): self
    {
        $resolvedContext = $callingContext ?? UIIdGenerator::getCurrentContext() ?? $this->detectCallingContext();
        $meta = ContainerLayoutLoader::loadFileWithMeta($path, $resolvedContext, $this->layoutBaseDir);
        $this->layoutSourcePath = $meta['resolvedPath'];
        $this->layoutBaseDir = dirname($meta['resolvedPath']);

        return $this->layoutDefinition($meta['definition'], $resolvedContext);
    }

    /**
     * Set the resolved filesystem path of the loaded .layout.yaml file.
     */
    public function layoutSourcePath(?string $sourcePath): self
    {
        $this->layoutSourcePath = $sourcePath;

        return $this;
    }

    /**
     * Get the resolved filesystem path of the loaded .layout.yaml file, if any.
     */
    public function getLayoutSourcePath(): ?string
    {
        return $this->layoutSourcePath;
    }

    /**
     * Set the base directory for resolving relative layout references within this container.
     */
    public function layoutBaseDir(?string $baseDir): self
    {
        $this->layoutBaseDir = $baseDir;

        return $this;
    }

    /**
     * Get the base directory for resolving relative layout references within this container.
     */
    public function getLayoutBaseDir(): ?string
    {
        return $this->layoutBaseDir;
    }

    /**
     * Apply a declarative layout definition array to this container.
     *
     * @param  array<string, mixed>  $definition
     */
    public function layoutDefinition(array $definition, ?string $callingContext = null, bool $autoTranslate = false): self
    {
        $this->layoutDefinition = $definition;
        if ($callingContext !== null) {
            $this->layoutContext = $callingContext;
        }
        if ($autoTranslate) {
            $this->layoutAutoTranslate = true;
        }

        ContainerLayoutLoader::applyContainerConfig($this, $definition);

        if ($this->children !== []) {
            ContainerLayoutLoader::applyToContainer(
                $this,
                $definition,
                $this->layoutContext,
                $this->layoutAutoTranslate
            );
        }

        return $this;
    }

    /**
     * Get the declarative layout definition attached to this container, if any.
     *
     * @return array<string, mixed>|null
     */
    public function getLayoutDefinition(): ?array
    {
        return $this->layoutDefinition;
    }

    /**
     * Materialize the attached declarative layout definition onto this container and its children.
     */
    public function applyLayoutDefinition(?string $callingContext = null, ?bool $autoTranslate = null): self
    {
        if ($callingContext !== null) {
            $this->layoutContext = $callingContext;
        }
        if ($autoTranslate !== null) {
            $this->layoutAutoTranslate = $autoTranslate;
        }

        if ($this->layoutDefinition !== null) {
            ContainerLayoutLoader::applyToContainer(
                $this,
                $this->layoutDefinition,
                $this->layoutContext,
                $this->layoutAutoTranslate
            );
        }

        return $this;
    }

    /**
     * Reorder direct child components to match the provided list of slot/component names.
     * Prioritizes explicit child->getSlot() (by name or 1-based index), then child->getName(),
     * and fills remaining open slots with untargeted children in their relative order.
     *
     * @param  list<string>  $orderedNames
     */
    public function reorderChildrenByNames(array $orderedNames): void
    {
        if ($orderedNames === [] || count($this->children) <= 1) {
            return;
        }

        $slotCount = count($orderedNames);
        $slotIndexByName = [];
        foreach ($orderedNames as $sIdx => $slotName) {
            if ($slotName !== '') {
                $slotIndexByName[$slotName] = $sIdx;
            }
        }

        $currentChildren = array_values($this->children);
        /** @var array<int, UIElement> $assignedSlots */
        $assignedSlots = [];
        /** @var array<int, bool> $usedChildIndices */
        $usedChildIndices = [];

        // Pass 1: Explicit slot assignment (->slot(...) / addToSlot(...))
        foreach ($currentChildren as $cIdx => $child) {
            $explicitSlot = ($child instanceof UIComponent || $child instanceof self) ? $child->getSlot() : null;
            if ($explicitSlot === null) {
                continue;
            }

            $targetSlotIdx = null;
            if (is_int($explicitSlot) || ctype_digit(trim($explicitSlot))) {
                $posCandidate = (int) $explicitSlot;
                if ($posCandidate >= 1 && $posCandidate <= $slotCount) {
                    $targetSlotIdx = $posCandidate - 1;
                }
            } elseif (isset($slotIndexByName[trim($explicitSlot)])) {
                $targetSlotIdx = $slotIndexByName[trim($explicitSlot)];
            }

            if ($targetSlotIdx !== null && ! isset($assignedSlots[$targetSlotIdx])) {
                $assignedSlots[$targetSlotIdx] = $child;
                $usedChildIndices[$cIdx] = true;
            }
        }

        // Pass 2: Match by component name
        foreach ($currentChildren as $cIdx => $child) {
            if (isset($usedChildIndices[$cIdx])) {
                continue;
            }

            $explicitSlot = ($child instanceof UIComponent || $child instanceof self) ? $child->getSlot() : null;
            if ($explicitSlot !== null) {
                continue;
            }

            $name = $child->getName();
            if ($name !== null && isset($slotIndexByName[$name])) {
                $targetSlotIdx = $slotIndexByName[$name];
                if (! isset($assignedSlots[$targetSlotIdx])) {
                    $assignedSlots[$targetSlotIdx] = $child;
                    $usedChildIndices[$cIdx] = true;
                }
            }
        }

        // Pass 3: Fill remaining open slots with untargeted children in their relative order
        foreach ($currentChildren as $cIdx => $child) {
            if (isset($usedChildIndices[$cIdx])) {
                continue;
            }

            for ($sIdx = 0; $sIdx < $slotCount; $sIdx++) {
                if (! isset($assignedSlots[$sIdx])) {
                    $assignedSlots[$sIdx] = $child;
                    $usedChildIndices[$cIdx] = true;
                    break;
                }
            }
        }

        ksort($assignedSlots);

        $reordered = [];
        foreach ($assignedSlots as $child) {
            $reordered[(string) $child->getId()] = $child;
        }

        foreach ($this->children as $key => $child) {
            $strKey = (string) $key;
            if (! array_key_exists($strKey, $reordered)) {
                $reordered[$strKey] = $child;
            }
        }

        $this->children = $reordered;
    }

    public function width(Size $width): static
    {
        return $this->setConfig('width', (string) Size::from($width));
    }

    public function getWidth(): Size
    {
        /** @var Size|int|string $widthValue */
        $widthValue = $this->config['width'] ?? Size::auto();

        return Size::from($widthValue);
    }

    public function height(Size $height): static
    {
        return $this->setConfig('height', (string) Size::from($height));
    }

    public function getHeight(): Size
    {
        /** @var Size|int|string $heightValue */
        $heightValue = $this->config['height'] ?? Size::auto();

        return Size::from($heightValue);
    }

    public function minWidth(Size $width): static
    {
        return $this->setConfig('min_width', (string) Size::from($width));
    }

    public function getMinWidth(): ?Size
    {
        /** @var Size|int|string|null $value */
        $value = $this->config['min_width'] ?? null;

        return $value !== null ? Size::from($value) : null;
    }

    public function minHeight(Size $height): static
    {
        return $this->setConfig('min_height', (string) Size::from($height));
    }

    public function getMinHeight(): ?Size
    {
        /** @var Size|int|string|null $value */
        $value = $this->config['min_height'] ?? null;

        return $value !== null ? Size::from($value) : null;
    }

    public function maxWidth(Size $width): static
    {
        return $this->setConfig('max_width', (string) Size::from($width));
    }

    public function getMaxWidth(): ?Size
    {
        /** @var Size|int|string|null $value */
        $value = $this->config['max_width'] ?? null;

        return $value !== null ? Size::from($value) : null;
    }

    public function maxHeight(Size $height): static
    {
        return $this->setConfig('max_height', (string) Size::from($height));
    }

    public function getMaxHeight(): ?Size
    {
        /** @var Size|int|string|null $value */
        $value = $this->config['max_height'] ?? null;

        return $value !== null ? Size::from($value) : null;
    }

    /**
     * Add a child element to this container
     *
     * @param  UIElement  $element  The element to add
     * @param  bool  $result  Reference parameter to indicate if the element was added (true) or ignored due to duplicate ID (false)
     * @param  int|string|null  $tab  Optional target tab id or name
     * @param  int|string|null  $slot  Optional target layout slot name or 1-based position
     * @return static For method chaining
     *
     * @throws \InvalidArgumentException If element with same ID already exists
     */
    public function add(
        UIElement $element,
        ?bool &$result = null,
        int|string|null $tab = null,
        int|string|null $slot = null
    ): static {
        $elementId = (string) $element->getId();

        if (array_key_exists($elementId, $this->children)) {
            $result = false;

            return $this;
        }

        if ($tab !== null) {
            $this->assignElementToTab($element, $tab);
        }

        if ($slot !== null && ($element instanceof UIComponent || $element instanceof self)) {
            $element->slot($slot);
        }

        // Automatically set the child's parent to this container's ID
        $element->setParent($this->id);

        $this->children[$elementId] = $element;
        $result = true;

        return $this;
    }

    /**
     * Add a child element directly to a target tab.
     *
     * @param  UIElement  $element  The element to add
     * @param  int|string  $tab  The target tab id or name
     * @param  bool|null  $result  Set to true when added, false when ignored due to duplicate ID
     */
    public function addToTab(UIElement $element, int|string $tab, ?bool &$result = null): self
    {
        return $this->add($element, $result, $tab);
    }

    /**
     * Add a child element directly to a target layout slot.
     * Supports both argument orders: addToSlot($slot, $element) and addToSlot($element, $slot).
     *
     * @param  UIElement|int|string  $slotOrElement  Target slot identifier or element to add
     * @param  UIElement|int|string  $elementOrSlot  Element to add or target slot identifier
     * @param  bool|null  $result  Set to true when added, false when ignored due to duplicate ID
     */
    public function addToSlot(
        UIElement|int|string $slotOrElement,
        UIElement|int|string $elementOrSlot,
        ?bool &$result = null
    ): self {
        if ($slotOrElement instanceof UIElement && (is_int($elementOrSlot) || is_string($elementOrSlot))) {
            return $this->add($slotOrElement, $result, null, $elementOrSlot);
        }

        if ((is_int($slotOrElement) || is_string($slotOrElement)) && $elementOrSlot instanceof UIElement) {
            return $this->add($elementOrSlot, $result, null, $slotOrElement);
        }

        throw new \InvalidArgumentException('Container::addToSlot expects one UIElement and one int|string slot identifier.');
    }

    /**
     * Add multiple child elements to this container
     *
     * @param  array<UIElement>  $elements  Array of elements to add
     * @return self For method chaining
     */
    public function addMany(array $elements): self
    {
        foreach ($elements as $element) {
            $this->add($element);
        }

        return $this;
    }

    /**
     * Remove a child element from this container by ID
     *
     * @param  int|string  $elementId  The ID of the element to remove
     * @return self For method chaining
     *
     * @throws \InvalidArgumentException If element not found
     */
    public function remove(int|string $elementId): self
    {
        $elementId = (string) $elementId;
        if (! isset($this->children[$elementId])) {
            throw new \InvalidArgumentException(
                "Element with ID '{$elementId}' not found in container '{$this->id}'"
            );
        }

        // Mark the element for deletion by setting parent to null
        $this->children[$elementId]->setParent(null);

        unset($this->children[$elementId]);

        return $this;
    }

    /**
     * Remove a child element from this container by ID (silent version)
     * Returns true if element was removed, false if not found
     *
     * @param  int|string  $elementId  The ID of the element to remove
     * @return bool True if removed, false if not found
     */
    public function tryRemove(int|string $elementId): bool
    {
        $elementId = (string) $elementId;
        if (isset($this->children[$elementId])) {
            // Mark the element for deletion by setting parent to null
            $this->children[$elementId]->setParent(null);

            unset($this->children[$elementId]);

            return true;
        }

        return false;
    }

    /**
     * Update a child element by replacing it with a new element
     *
     * @param  int|string  $elementId  The ID of the element to update
     * @param  UIElement  $newElement  The new element to replace with
     * @return self For method chaining
     *
     * @throws \InvalidArgumentException If element not found or IDs don't match
     */
    public function update(int|string $elementId, UIElement $newElement): self
    {
        $elementId = (string) $elementId;
        if (! isset($this->children[$elementId])) {
            throw new \InvalidArgumentException(
                "Element with ID '{$elementId}' not found in container '{$this->id}'"
            );
        }

        if ((string) $newElement->getId() !== $elementId) {
            throw new \InvalidArgumentException(
                "New element ID '{$newElement->getId()}' does not match target ID '{$elementId}'"
            );
        }

        $this->children[$elementId] = $newElement;

        return $this;
    }

    /**
     * Find a child element by ID (searches recursively through the tree)
     *
     * @param  int|string  $elementId  The ID of the element to find
     * @return UIElement|null The found element, or null if not found
     */
    public function find(int|string $elementId): ?UIElement
    {
        $elementId = (string) $elementId;
        // Check direct children first
        if (isset($this->children[$elementId])) {
            return $this->children[$elementId];
        }

        // Search recursively in child containers
        foreach ($this->children as $child) {
            if ($child instanceof Container) {
                $found = $child->find($elementId);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * Check if this container has a specific child element
     *
     * @param  int|string  $elementId  The ID of the element to check
     * @return bool True if element exists as direct child, false otherwise
     */
    public function has(int|string $elementId): bool
    {
        $elementId = (string) $elementId;

        return isset($this->children[$elementId]);
    }

    /**
     * Get all direct child elements
     *
     * @return array<UIElement> Array of child elements
     */
    public function getChildren(): array
    {
        return array_values($this->children);
    }

    /**
     * Get the number of direct children
     *
     * @return int The number of children
     */
    public function count(): int
    {
        return count($this->children);
    }

    /**
     * Remove all child elements
     *
     * @return self For method chaining
     */
    public function clear(): self
    {
        foreach ($this->children as $child) {
            $child->setParent(null);
        }

        /** @var array<string, UIElement> $emptyChildren */
        $emptyChildren = [];
        $this->children = $emptyChildren;

        return $this;
    }

    /**
     * Remove any direct child elements currently occupying the specified layout slot.
     *
     * @param  int|string  $slot  Target slot name or 1-based position
     * @return list<UIElement> Removed elements
     */
    public function clearSlot(int|string $slot): array
    {
        $slotStr = trim((string) $slot);
        if ($slotStr === '') {
            return [];
        }

        $matchingSlotKeys = [$slotStr];
        if (
            $this->layoutDefinition !== null
            && isset($this->layoutDefinition['grid'])
            && is_array($this->layoutDefinition['grid'])
            && isset($this->layoutDefinition['grid']['children'])
            && is_array($this->layoutDefinition['grid']['children'])
        ) {
            foreach (array_values($this->layoutDefinition['grid']['children']) as $idx => $entry) {
                $posStr = (string) ($idx + 1);
                $entrySlot = (is_array($entry) && isset($entry['slot']) && (is_string($entry['slot']) || is_int($entry['slot'])))
                    ? trim((string) $entry['slot'])
                    : $posStr;

                if ($slotStr === $posStr || $slotStr === $entrySlot) {
                    $matchingSlotKeys[] = $posStr;
                    $matchingSlotKeys[] = $entrySlot;
                }
            }
        }

        $removed = [];
        foreach ($this->children as $key => $child) {
            $childSlot = ($child instanceof UIComponent || $child instanceof self) ? $child->getSlot() : null;
            $childName = $child->getName();

            $matchesExplicitSlot = $childSlot !== null && in_array(trim((string) $childSlot), $matchingSlotKeys, true);
            $matchesNameSlot = $childSlot === null && $childName !== null && in_array($childName, $matchingSlotKeys, true);

            if ($matchesExplicitSlot || $matchesNameSlot) {
                $child->setParent(null);
                unset($this->children[$key]);
                $removed[] = $child;
            }
        }

        return $removed;
    }

    /**
     * Get the 1-based visual order index of a direct child element.
     */
    public function getChildOrder(int|string $elementId): ?int
    {
        $targetKey = (string) $elementId;
        $order = 1;
        foreach ($this->children as $key => $child) {
            if ((string) $key === $targetKey || (string) $child->getId() === $targetKey) {
                return $order;
            }
            $order++;
        }

        return null;
    }

    /**
     * Embed a Screen inside this container.
     * When $slot is null, clears all existing children first.
     * When $slot is provided, replaces only the occupant of that slot.
     *
     * @param  class-string<Screen>  $screenClass
     * @param  array<int|string, mixed>  $params
     * @param  int|string|null  $slot  Optional target layout slot name or 1-based position
     * @return static For method chaining
     */
    public function embed(string $screenClass, array $params = [], int|string|null $slot = null): static
    {
        if ($slot === null) {
            $this->clear();
        }

        Screen::embedInto($screenClass, $this, $params, $slot);

        return $this;
    }

    /**
     * Embed a Screen into a specific layout slot of this container without clearing other slots.
     * Supports both argument orders: embedToSlot($slot, $screenClass, $params) and embedToSlot($screenClass, $slot, $params).
     *
     * @param  int|string  $slotOrScreen  Target slot identifier or Screen class name
     * @param  int|string  $screenOrSlot  Screen class name or target slot identifier
     * @param  array<int|string, mixed>  $params
     */
    public function embedToSlot(
        int|string $slotOrScreen,
        int|string $screenOrSlot,
        array $params = []
    ): static {
        if (is_int($slotOrScreen) && is_string($screenOrSlot)) {
            /** @var class-string<Screen> $screenClass */
            $screenClass = $screenOrSlot;

            return $this->embed($screenClass, $params, $slotOrScreen);
        }

        if (is_string($slotOrScreen) && is_int($screenOrSlot)) {
            /** @var class-string<Screen> $screenClass */
            $screenClass = $slotOrScreen;

            return $this->embed($screenClass, $params, $screenOrSlot);
        }

        if (is_string($slotOrScreen) && is_string($screenOrSlot)) {
            if (class_exists($slotOrScreen) && is_subclass_of($slotOrScreen, Screen::class)) {
                return $this->embed($slotOrScreen, $params, $screenOrSlot);
            }

            /** @var class-string<Screen> $screenClass */
            $screenClass = $screenOrSlot;

            return $this->embed($screenClass, $params, $slotOrScreen);
        }

        throw new \InvalidArgumentException('Container::embedToSlot expects a Screen class name and a slot identifier.');
    }

    // ========================================================================
    // FLEXBOX METHODS
    // ========================================================================

    /**
     * Set flex direction
     *
     * @param  string  $direction  Direction: row, row-reverse, column, column-reverse
     * @return self For method chaining
     */
    public function flexDirection(string $direction): self
    {
        $this->config['flex_direction'] = $direction;

        return $this;
    }

    /**
     * Set justify content (main axis alignment)
     *
     * @param  JustifyContent|string  $justify  Alignment value
     * @return self For method chaining
     */
    public function justifyContent(JustifyContent|string $justify): self
    {
        $this->config['justify_content'] = $justify instanceof JustifyContent
            ? $justify->value
            : $justify;

        return $this;
    }

    /**
     * Set align items (cross axis alignment)
     *
     * @param  AlignItems|string  $align  Alignment value
     * @return self For method chaining
     */
    public function alignItems(AlignItems|string $align): self
    {
        $this->config['align_items'] = $align instanceof AlignItems
            ? $align->value
            : $align;

        return $this;
    }

    /**
     * Set align content (multi-line alignment)
     *
     * @param  string  $align  Values: flex-start, flex-end, center, space-between, space-around, stretch
     * @return self For method chaining
     */
    public function alignContent(string $align): self
    {
        $this->config['align_content'] = $align;

        return $this;
    }

    /**
     * Set flex wrap
     *
     * @param  string  $wrap  Values: nowrap, wrap, wrap-reverse
     * @return self For method chaining
     */
    public function flexWrap(string $wrap): self
    {
        $this->config['flex_wrap'] = $wrap;

        return $this;
    }

    /**
     * Set flex grow factor
     *
     * @param  int|float  $grow  Grow factor (typically 0-1)
     * @return self For method chaining
     */
    public function flexGrow(int|float $grow): self
    {
        $this->config['flex_grow'] = $grow;

        return $this;
    }

    /**
     * Set flex shrink factor
     *
     * @param  int|float  $shrink  Shrink factor (typically 0-1)
     * @return self For method chaining
     */
    public function flexShrink(int|float $shrink): self
    {
        $this->config['flex_shrink'] = $shrink;

        return $this;
    }

    /**
     * Set flex basis (initial size)
     *
     * @param  string  $basis  Size value (px, %, auto, etc)
     * @return self For method chaining
     */
    public function flexBasis(string $basis): self
    {
        $this->config['flex_basis'] = $basis;

        return $this;
    }

    /**
     * Set order for flex item
     *
     * @param  int  $order  Order value
     * @return self For method chaining
     */
    public function order(int $order): self
    {
        $this->config['order'] = $order;

        return $this;
    }

    // ========================================================================
    // GRID METHODS
    // ========================================================================

    /**
     * Set grid template columns
     *
     * @param  string  $template  Template string (e.g., '1fr 2fr', 'repeat(3, 1fr)', '100px auto')
     * @return self For method chaining
     */
    public function gridTemplateColumns(string $template): self
    {
        $this->config['grid_template_columns'] = $template;

        return $this;
    }

    /**
     * Set grid template rows
     *
     * @param  string  $template  Template string
     * @return self For method chaining
     */
    public function gridTemplateRows(string $template): self
    {
        $this->config['grid_template_rows'] = $template;

        return $this;
    }

    /**
     * Set grid template areas
     *
     * @param  list<string>|string  $areas  Area names or array of area strings
     * @return self For method chaining
     */
    public function gridTemplateAreas(array|string $areas): self
    {
        if (is_array($areas)) {
            $areas = implode(' ', array_map(fn ($a) => '"'.$a.'"', $areas));
        }
        $this->config['grid_template_areas'] = $areas;

        return $this;
    }

    /**
     * Set grid auto columns
     *
     * @param  string  $size  Size value (auto, minmax(), etc)
     * @return self For method chaining
     */
    public function gridAutoColumns(string $size): self
    {
        $this->config['grid_auto_columns'] = $size;

        return $this;
    }

    /**
     * Set grid auto rows
     *
     * @param  string  $size  Size value
     * @return self For method chaining
     */
    public function gridAutoRows(string $size): self
    {
        $this->config['grid_auto_rows'] = $size;

        return $this;
    }

    /**
     * Set grid auto flow
     *
     * @param  string  $flow  Values: row, column, row dense, column dense
     * @return self For method chaining
     */
    public function gridAutoFlow(string $flow): self
    {
        $this->config['grid_auto_flow'] = $flow;

        return $this;
    }

    /**
     * Set grid column span/position
     *
     * @param  string  $column  Column value (e.g., '1 / 3', 'span 2')
     * @return self For method chaining
     */
    public function gridColumn(string $column): self
    {
        $this->config['grid_column'] = $column;

        return $this;
    }

    /**
     * Set grid row span/position
     *
     * @param  string  $row  Row value
     * @return self For method chaining
     */
    public function gridRow(string $row): self
    {
        $this->config['grid_row'] = $row;

        return $this;
    }

    /**
     * Set grid area name
     *
     * @param  string  $area  Area name
     * @return self For method chaining
     */
    public function gridArea(string $area): self
    {
        $this->config['grid_area'] = $area;

        return $this;
    }

    /**
     * Set number of grid columns this container spans when placed inside a parent grid.
     */
    public function columnSpan(int|string $span): self
    {
        $this->config['grid_column'] = is_int($span) || ctype_digit((string) $span) ? "span {$span}" : (string) $span;

        return $this;
    }

    /**
     * Set number of grid rows this container spans when placed inside a parent grid.
     */
    public function rowSpan(int|string $span): self
    {
        $this->config['grid_row'] = is_int($span) || ctype_digit((string) $span) ? "span {$span}" : (string) $span;

        return $this;
    }

    /**
     * Set inline-axis self alignment within a parent grid cell.
     */
    public function justifySelf(?string $justify): self
    {
        $this->config['justify_self'] = $justify;

        return $this;
    }

    /**
     * Set block-axis self alignment within a parent grid/flex cell.
     */
    public function alignSelf(?string $align): self
    {
        $this->config['align_self'] = $align;

        return $this;
    }

    // ========================================================================
    // VISUAL STYLING METHODS
    // ========================================================================

    /**
     * Set background color
     *
     * @param  string  $color  Color value (hex, rgb, named)
     * @return self For method chaining
     */
    public function backgroundColor(string $color): self
    {
        $this->config['background_color'] = $color;

        return $this;
    }

    /**
     * Set background image
     *
     * @param  string  $url  Image URL
     * @return self For method chaining
     */
    public function backgroundImage(string $url): self
    {
        $this->config['background_image'] = $url;

        return $this;
    }

    /**
     * Set background size
     *
     * @param  string  $size  Size value (cover, contain, auto, etc)
     * @return self For method chaining
     */
    public function backgroundSize(string $size): self
    {
        $this->config['background_size'] = $size;

        return $this;
    }

    /**
     * Set background position
     *
     * @param  string  $position  Position value (center, top, bottom, etc)
     * @return self For method chaining
     */
    public function backgroundPosition(string $position): self
    {
        $this->config['background_position'] = $position;

        return $this;
    }

    /**
     * Set border
     *
     * @param  string  $border  Border value (e.g., '1px solid #ccc')
     * @return self For method chaining
     */
    public function border(string $border): self
    {
        $this->config['border'] = $border;

        return $this;
    }

    /**
     * Set border radius
     *
     * @param  string  $radius  Radius value
     * @return self For method chaining
     */
    public function borderRadius(string $radius): self
    {
        $this->config['border_radius'] = $radius;

        return $this;
    }

    /**
     * Set box shadow
     *
     * @param  string  $shadow  Shadow value
     * @return self For method chaining
     */
    public function boxShadow(string $shadow): self
    {
        $this->config['box_shadow'] = $shadow;

        return $this;
    }

    /**
     * Set opacity
     *
     * @param  float  $opacity  Opacity value (0-1)
     * @return self For method chaining
     */
    public function opacity(float $opacity): self
    {
        $this->config['opacity'] = $opacity;

        return $this;
    }

    /**
     * Center the container horizontally using margin auto
     *
     * @return self For method chaining
     */
    public function centerHorizontal(): self
    {
        $this->config['margin_left'] = 'auto';
        $this->config['margin_right'] = 'auto';

        return $this;
    }

    // ========================================================================
    // POSITION METHODS
    // ========================================================================

    /**
     * Set position type
     *
     * @param  string  $position  Position value (static, relative, absolute, fixed, sticky)
     * @return self For method chaining
     */
    public function position(string $position): self
    {
        $this->config['position'] = $position;

        return $this;
    }

    /**
     * Set top position
     *
     * @param  string  $top  Top value
     * @return self For method chaining
     */
    public function top(string $top): self
    {
        $this->config['top'] = $top;

        return $this;
    }

    /**
     * Set right position
     *
     * @param  string  $right  Right value
     * @return self For method chaining
     */
    public function right(string $right): self
    {
        $this->config['right'] = $right;

        return $this;
    }

    /**
     * Set bottom position
     *
     * @param  string  $bottom  Bottom value
     * @return self For method chaining
     */
    public function bottom(string $bottom): self
    {
        $this->config['bottom'] = $bottom;

        return $this;
    }

    /**
     * Set left position
     *
     * @param  string  $left  Left value
     * @return self For method chaining
     */
    public function left(string $left): self
    {
        $this->config['left'] = $left;

        return $this;
    }

    /**
     * Set z-index
     *
     * @param  int  $zIndex  Z-index value
     * @return self For method chaining
     */
    public function zIndex(int $zIndex): self
    {
        $this->config['z_index'] = $zIndex;

        return $this;
    }

    // ========================================================================
    // OVERFLOW & SCROLL METHODS
    // ========================================================================

    /**
     * Set overflow behavior
     *
     * @param  string  $overflow  Overflow value (visible, hidden, scroll, auto)
     * @return self For method chaining
     */
    public function overflow(string $overflow): self
    {
        $this->config['overflow'] = $overflow;

        return $this;
    }

    /**
     * Set horizontal overflow
     *
     * @param  string  $overflow  Overflow value
     * @return self For method chaining
     */
    public function overflowX(string $overflow): self
    {
        $this->config['overflow_x'] = $overflow;

        return $this;
    }

    /**
     * Set vertical overflow
     *
     * @param  string  $overflow  Overflow value
     * @return self For method chaining
     */
    public function overflowY(string $overflow): self
    {
        $this->config['overflow_y'] = $overflow;

        return $this;
    }

    /**
     * Set scroll behavior
     *
     * @param  string  $behavior  Scroll behavior (auto, smooth)
     * @return self For method chaining
     */
    public function scrollBehavior(string $behavior): self
    {
        $this->config['scroll_behavior'] = $behavior;

        return $this;
    }

    // ========================================================================
    // DISPLAY METHOD
    // ========================================================================

    /**
     * Set display property
     *
     * @param  string  $display  Display value (block, inline, inline-block, flex, grid, none)
     * @return self For method chaining
     */
    public function display(string $display): self
    {
        $this->config['display'] = $display;

        return $this;
    }

    // ========================================================================
    // RESPONSIVE METHODS
    // ========================================================================

    /**
     * Set responsive configuration for different breakpoints
     *
     * @param  array<string, array<string, mixed>>  $config  Responsive configuration [breakpoint => config]
     * @return self For method chaining
     */
    public function responsive(array $config): self
    {
        $this->config['responsive'] = $config;

        return $this;
    }

    /**
     * Hide container on specific breakpoints
     *
     * @param  list<string>  $breakpoints  Breakpoints to hide on (mobile, tablet, desktop)
     * @return self For method chaining
     */
    public function hideOn(array $breakpoints): self
    {
        $this->config['hide_on'] = $breakpoints;

        return $this;
    }

    /**
     * Show container only on specific breakpoints
     *
     * @param  list<string>  $breakpoints  Breakpoints to show on
     * @return self For method chaining
     */
    public function showOn(array $breakpoints): self
    {
        $this->config['show_on'] = $breakpoints;

        return $this;
    }

    // ========================================================================
    // CUSTOM STYLING METHODS
    // ========================================================================

    /**
     * Set the container's semantic visual appearance.
     *
     * Supported values: plain, subtle, card, elevated, highlight, contrast.
     *
     * @param  ContainerAppearance|string  $appearance  Semantic appearance name or enum
     * @return static For method chaining
     */
    public function appearance(ContainerAppearance|string $appearance): static
    {
        if ($appearance instanceof ContainerAppearance) {
            $this->config['appearance'] = $appearance->value;

            return $this;
        }

        $normalized = ContainerAppearance::tryFrom(strtolower(trim($appearance)));
        $this->config['appearance'] = ($normalized ?? ContainerAppearance::CARD)->value;

        return $this;
    }

    /**
     * Render container with default card-like chrome.
     *
     * @return static For method chaining
     */
    public function card(): static
    {
        $this->config['appearance'] = ContainerAppearance::CARD->value;

        return $this;
    }

    /**
     * Render container without default chrome (no bg, border, shadow).
     *
     * @return static For method chaining
     */
    public function plain(): static
    {
        $this->config['appearance'] = ContainerAppearance::PLAIN->value;

        return $this;
    }

    /**
     * Render container with a soft muted surface for secondary grouping.
     *
     * @return static For method chaining
     */
    public function subtle(): static
    {
        $this->config['appearance'] = ContainerAppearance::SUBTLE->value;

        return $this;
    }

    /**
     * Render container with stronger elevation/shadow to signal higher hierarchy.
     *
     * @return static For method chaining
     */
    public function elevated(): static
    {
        $this->config['appearance'] = ContainerAppearance::ELEVATED->value;

        return $this;
    }

    /**
     * Render container with theme accent emphasis to draw visual focus.
     *
     * @return static For method chaining
     */
    public function highlight(): static
    {
        $this->config['appearance'] = ContainerAppearance::HIGHLIGHT->value;

        return $this;
    }

    /**
     * Render container with high-contrast surface adapted to the active theme.
     *
     * @return static For method chaining
     */
    public function contrast(): static
    {
        $this->config['appearance'] = ContainerAppearance::CONTRAST->value;

        return $this;
    }

    /**
     * Replace all tab definitions for this container.
     *
     * Supported item shapes:
     * - 'General'
     * - ['id' => 'general', 'label' => 'General']
     * - ['general' => ['label' => 'General']]
     *
     * @param  array<int|string, string|array<string, mixed>>  $tabs
     */
    public function tabs(array $tabs, int|string|null $activeTab = null): self
    {
        $this->config['tabs'] = [];

        foreach ($tabs as $key => $tab) {
            if (is_string($tab)) {
                if (is_string($key)) {
                    $this->tabItem($key, $tab);

                    continue;
                }

                $this->tabItem($tab, $tab);

                continue;
            }

            /** @var array<string, mixed> $tabConfig */
            $tabConfig = $tab;
            $tabIdValue = $tabConfig['id'] ?? (is_string($key) ? $key : null) ?? $tabConfig['label'] ?? null;
            if (! is_string($tabIdValue) && ! is_int($tabIdValue)) {
                continue;
            }

            $tabId = is_string($tabIdValue) ? $tabIdValue : (string) $tabIdValue;
            $labelValue = $tabConfig['label'] ?? $tabId;
            $label = is_string($labelValue) ? $labelValue : $tabId;
            $options = $tabConfig;
            unset($options['id'], $options['label'], $options['name']);

            $this->tabItem($tabId, $label, $options);
        }

        if ($activeTab !== null) {
            $this->activeTab($activeTab);
        } elseif (($this->config['tabs_active'] ?? null) === null) {
            $this->config['tabs_active'] = $this->getFirstAvailableTabId();
        }

        return $this;
    }

    /**
     * Append or replace a single tab definition.
     *
     * Options:
     * - name
     * - disabled
     * - closable
     * - color
     * - text_color
     * - active_color
     * - active_text_color
     * - disabled_color
     * - disabled_text_color
     *
     * @param  array<string, mixed>  $options
     */
    public function tabItem(string $id, ?string $label = null, array $options = []): self
    {
        $normalizedId = $this->normalizeTabId($id);
        $labelValue = $label ?? ($options['label'] ?? $id);
        $labelText = is_string($labelValue) ? $labelValue : (string) $id;

        $tab = [
            'id' => $normalizedId,
            'label' => trim($labelText),
            'disabled' => (bool) ($options['disabled'] ?? false),
            'closable' => (bool) ($options['closable'] ?? false),
            'color' => $options['color'] ?? null,
            'text_color' => $options['text_color'] ?? null,
            'active_color' => $options['active_color'] ?? null,
            'active_text_color' => $options['active_text_color'] ?? null,
            'disabled_color' => $options['disabled_color'] ?? null,
            'disabled_text_color' => $options['disabled_text_color'] ?? null,
        ];

        $tabs = $this->tabsConfig();
        $index = $this->findTabIndex($normalizedId);
        if ($index === null) {
            $tabs[] = $tab;
        } else {
            $currentTab = $tabs[$index] ?? [];
            $tabs[$index] = array_merge($currentTab, $tab);
        }
        $this->config['tabs'] = $tabs;

        if (($this->config['tabs_active'] ?? null) === null && ! $tab['disabled']) {
            $this->config['tabs_active'] = $tab['id'];
        }

        return $this;
    }

    /**
     * Set the active tab.
     */
    public function activeTab(int|string $tab): self
    {
        $resolved = $this->resolveTabReference($tab, false);
        $this->config['tabs_active'] = $resolved ?? (is_string($tab) ? trim($tab) : $tab);

        return $this;
    }

    /**
     * Set the backend action to fire when the active tab changes.
     */
    public function onTabChange(string $action): self
    {
        $this->config['tabs_on_change'] = trim($action);

        return $this;
    }

    /**
     * Set the backend action to fire when a tab close button is clicked.
     */
    public function onTabClose(string $action): self
    {
        $this->config['tabs_on_close'] = trim($action);

        return $this;
    }

    /**
     * Configure default colors for the tabs chrome.
     *
     * @param  array<string, mixed>  $colors
     */
    public function tabColors(array $colors): self
    {
        $allowed = [
            'list_background_color',
            'border_color',
            'tab_color',
            'tab_text_color',
            'active_tab_color',
            'active_tab_text_color',
            'disabled_tab_color',
            'disabled_tab_text_color',
            'close_color',
            'close_hover_color',
        ];

        $current = is_array($this->config['tabs_colors'] ?? null) ? $this->config['tabs_colors'] : [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $colors)) {
                $current[$key] = $colors[$key];
            }
        }

        $this->config['tabs_colors'] = $current;

        return $this;
    }

    /**
     * Mark a tab as disabled or enabled.
     */
    public function disableTab(int|string $tab, bool $disabled = true): self
    {
        $index = $this->findTabIndex($tab);
        if ($index === null) {
            return $this;
        }

        $tabs = $this->tabsConfig();
        $tabs[$index]['disabled'] = $disabled;
        $this->config['tabs'] = $tabs;

        /** @var string|int|null $activeTabId */
        $activeTabId = $tabs[$index]['id'] ?? null;
        if ($disabled && ($this->config['tabs_active'] ?? null) === $activeTabId) {
            $this->config['tabs_active'] = $this->getFirstAvailableTabId();
        }

        return $this;
    }

    /**
     * Remove a tab definition.
     */
    public function removeTab(int|string $tab): self
    {
        $index = $this->findTabIndex($tab);
        if ($index === null) {
            return $this;
        }

        $tabs = $this->tabsConfig();
        $removed = $tabs[$index]['id'] ?? null;
        array_splice($tabs, $index, 1);
        $this->config['tabs'] = $tabs;

        if (($this->config['tabs_active'] ?? null) === $removed) {
            $this->config['tabs_active'] = $this->getFirstAvailableTabId();
        }

        return $this;
    }

    /**
     * Add custom CSS class
     *
     * @param  string  $class  CSS class name
     * @return self For method chaining
     */
    public function customClass(string $class): self
    {
        $this->config['custom_class'] = $class;

        return $this;
    }

    /**
     * Add custom inline style
     *
     * @param  string  $style  CSS style string
     * @return self For method chaining
     */
    public function customStyle(string $style): self
    {
        $this->config['custom_style'] = $style;

        return $this;
    }

    private function assignElementToTab(UIElement $element, int|string $tab): void
    {
        $resolvedTab = $this->resolveTabReference($tab, true);
        if ($resolvedTab === null || ! method_exists($element, 'tab')) {
            return;
        }

        $element->tab($resolvedTab);
    }

    private function resolveTabReference(int|string $tab, bool $autoCreate = false): ?string
    {
        $search = trim((string) $tab);
        if ($search === '') {
            return null;
        }

        foreach ($this->tabsConfig() as $tabConfig) {
            $tabId = $this->sanitizeTabString($tabConfig['id'] ?? '');
            $tabName = $this->sanitizeTabString($tabConfig['name'] ?? '');
            $tabLabel = $this->sanitizeTabString($tabConfig['label'] ?? '');

            if ($search === $tabId || $search === $tabName || $search === $tabLabel) {
                return $tabId;
            }

            if (
                mb_strtolower($search) === mb_strtolower($tabId)
                || mb_strtolower($search) === mb_strtolower($tabName)
                || mb_strtolower($search) === mb_strtolower($tabLabel)
            ) {
                return $tabId;
            }
        }

        if ($autoCreate) {
            $this->tabItem($search, $search);

            return $this->resolveTabReference($search, false);
        }

        return null;
    }

    private function findTabIndex(int|string $tab): ?int
    {
        $resolved = $this->resolveTabReference($tab, false);
        if ($resolved === null) {
            return null;
        }

        foreach ($this->tabsConfig() as $index => $tabConfig) {
            if (($tabConfig['id'] ?? null) === $resolved) {
                return $index;
            }
        }

        return null;
    }

    private function getFirstAvailableTabId(): ?string
    {
        $tabs = $this->tabsConfig();
        foreach ($tabs as $tabConfig) {
            if (($tabConfig['disabled'] ?? false) !== true) {
                /** @var string|int|null $tabId */
                $tabId = $tabConfig['id'] ?? null;

                return is_string($tabId) || is_int($tabId) ? (string) $tabId : null;
            }
        }

        /** @var string|int|null $firstTabId */
        $firstTabId = $tabs[0]['id'] ?? null;

        return is_string($firstTabId) || is_int($firstTabId) ? (string) $firstTabId : null;
    }

    private function normalizeTabId(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return 'tab_'.$this->id.'_'.(count($this->tabsConfig()) + 1);
        }

        $normalized = preg_replace('/[^a-zA-Z0-9]+/', '_', mb_strtolower($trimmed));
        if (! is_string($normalized)) {
            return 'tab_'.$this->id.'_'.(count($this->tabsConfig()) + 1);
        }

        $normalized = trim($normalized, '_');

        return $normalized !== '' ? $normalized : 'tab_'.$this->id.'_'.(count($this->tabsConfig()) + 1);
    }

    private function sanitizeTabString(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tabsConfig(): array
    {
        /** @var array<int|string, mixed> $tabs */
        $tabs = $this->config['tabs'] ?? [];

        $normalized = [];
        foreach ($tabs as $tab) {
            if (is_array($tab)) {
                /** @var array<string, mixed> $tabConfig */
                $tabConfig = $tab;
                $normalized[] = $tabConfig;
            }
        }

        return $normalized;
    }

    /**
     * Add custom data attributes
     *
     * @param  array<string, mixed>  $attributes  Key-value pairs of data attributes
     * @return self For method chaining
     */
    public function dataAttributes(array $attributes): self
    {
        $this->config['data_attributes'] = $attributes;

        return $this;
    }

    // ========================================================================
    // HELPER METHODS (SHORTCUTS FOR COMMON PATTERNS)
    // ========================================================================

    /**
     * Configure as flex row layout
     *
     * @return self For method chaining
     */
    public function flexRow(): self
    {
        return $this->layout(LayoutType::FLEX)->flexDirection('row');
    }

    /**
     * Configure as flex column layout
     *
     * @return self For method chaining
     */
    public function flexColumn(): self
    {
        return $this->layout(LayoutType::FLEX)->flexDirection('column');
    }

    /**
     * Center content (flex justify-content and align-items center)
     *
     * @return self For method chaining
     */
    public function centerContent(): self
    {
        return $this->justifyContent('center')->alignItems('center');
    }

    /**
     * Quick grid setup
     *
     * @param  string  $columns  Grid columns template
     * @param  string|null  $rows  Grid rows template
     * @return self For method chaining
     */
    public function grid(string $columns, ?string $rows = null): self
    {
        $this->layout(LayoutType::GRID)->gridTemplateColumns($columns);
        if ($rows !== null) {
            $this->gridTemplateRows($rows);
        }

        return $this;
    }

    /**
     * Create equal column grid
     *
     * @param  int  $columns  Number of columns
     * @return self For method chaining
     */
    public function gridColumns(int $columns): self
    {
        return $this->grid("repeat($columns, 1fr)");
    }

    /**
     * Make container full width
     *
     * @return self For method chaining
     */
    public function fullWidth(): self
    {
        return $this->width(Size::full());
    }

    /**
     * Make container full height
     *
     * @return self For method chaining
     */
    public function fullHeight(): self
    {
        return $this->height(Size::full());
    }

    /**
     * Make container scrollable
     *
     * @param  string  $direction  Direction (both, x, y)
     * @return self For method chaining
     */
    public function scrollable(string $direction = 'both'): self
    {
        if ($direction === 'both') {
            return $this->overflow('auto');
        } elseif ($direction === 'x') {
            return $this->overflowX('auto');
        } else {
            return $this->overflowY('auto');
        }
    }

    /**
     * Apply rounded corners
     *
     * @param  string|int  $radius  Radius value (e.g., '8px', 8, 'medium') or integer for pixels
     * @return self For method chaining
     */
    public function rounded(string|int|bool $radius = 8): self
    {
        if (\is_int($radius)) {
            $radius = $radius === 0 ? '0' : "{$radius}px";
        } elseif (\is_bool($radius)) {
            $radius = $radius ? '8px' : '0';
        }

        return $this->borderRadius($radius);
    }

    /**
     * Apply shadow effect
     *
     * @param  string|int|bool  $intensity  Shadow intensity (0=none, 1-3=levels, 'light', 'medium', 'heavy', or custom CSS)
     * @return self For method chaining
     */
    public function shadow(string|int|bool $intensity = 1): self
    {
        if (\is_bool($intensity)) {
            $intensity = $intensity ? 1 : 0;
        }
        if (\is_int($intensity)) {
            $shadows = [
                0 => 'none',
                1 => '0 2px 8px rgba(0, 0, 0, 0.1)',
                2 => '0 4px 16px rgba(0, 0, 0, 0.15)',
                3 => '0 8px 32px rgba(0, 0, 0, 0.2)',
            ];
            $shadow = $shadows[$intensity] ?? $shadows[1];
        } else {
            $shadows = [
                'light' => '0 1px 3px rgba(0,0,0,0.1)',
                'medium' => '0 4px 6px rgba(0,0,0,0.1)',
                'heavy' => '0 10px 15px rgba(0,0,0,0.2)',
            ];
            $shadow = $shadows[$intensity] ?? $intensity;
        }

        return $this->boxShadow($shadow);
    }

    /**
     * Hide container (display: none)
     *
     * @return self For method chaining
     */
    public function hide(): self
    {
        return $this->display('none');
    }

    /**
     * Show container (display: block)
     *
     * @return self For method chaining
     */
    public function show(): self
    {
        return $this->display('block');
    }

    /**
     * {@inheritDoc}
     *
     * Converts this container and all its children to a flat JSON structure
     * All components are returned at the same level, with 'parent' indicating parent-child relationships
     * Null values are filtered out from the configuration
     */
    /**
     * {@inheritDoc}
     */
    public function toJson(?int $order = null): array
    {
        if ($this->layoutDefinition !== null) {
            $this->applyLayoutDefinition();
        }

        // Filter out null values from config including empty arrays (like 'tabs' when no tabs are defined)
        $config = array_filter($this->config, fn ($value) => $value !== null && $value !== []);

        // If not tabs defined, ensure 'tabs_colors' is not included as empty
        if (empty($config['tabs'] ?? [])) {
            unset($config['tabs_colors']);
        }

        // Remove default visible value to save JSON size
        if (isset($config['visible']) && $config['visible'] === true) {
            unset($config['visible']);
        }

        // Container receives its own _order from parent
        if ($order !== null) {
            $config['_order'] = $order;
        }

        // Start with this container's config
        $result = [$this->id => $config];

        // Append children with incremental order (1, 2, 3...)
        $childOrder = 1;
        foreach ($this->children as $childId => $child) {
            $childJson = $child->toJson($childOrder);
            $childOrder++;

            // Use + operator to preserve numeric keys (array_merge reindexes them!)
            $result = $result + $childJson;
        }

        return $result;
    }

    /**
     * Convert to array (alias for toJson for backward compatibility)
     *
     * @return array<int, array<string, mixed>>
     */
    public function build(): array
    {
        return $this->toJson();
    }

    /**
     * Detecta automáticamente la clase que está invocando el builder
     * Busca en el stack trace la primera clase fuera del namespace UI
     *
     * @return string El nombre completo con namespace de la clase invocante
     */
    private function detectCallingContext(): string
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10);

        // Buscar en el stack trace la primera clase que NO sea del namespace UI (Legacy o Package)
        foreach ($trace as $frame) {
            if (isset($frame['class'])) {
                $class = (string) $frame['class'];

                // Skip base Screen and base UI class
                if ($class === Screen::class || $class === 'Idei\\Usim\\UI') {
                    continue;
                }

                // Skip internal classes from Legacy Framework (App/UI/Components)
                if (str_starts_with($class, 'App\\UI\\Components\\')) {
                    continue;
                }

                // Skip internal classes from the package framework
                if (str_starts_with($class, 'Idei\\Usim\\Components\\') || str_starts_with($class, 'Idei\\Usim\\Support\\') || str_starts_with($class, 'Idei\\Usim\\Concerns\\')) {
                    continue;
                }

                // Skip Http Controllers
                if (str_starts_with($class, 'Idei\\Usim\\Http\\')) {
                    continue;
                }

                // Found the consumer service!
                return $class;
            }
        }

        return 'default';
    }

    /**
     * Buscar componente hijo por nombre (recursivo)
     *
     * @param  string  $name  Nombre del componente a buscar
     * @return UIElement|null Componente encontrado o null
     */
    public function findByName(string $name): ?UIElement
    {
        foreach ($this->children as $child) {
            if ($child->getName() === $name) {
                return $child;
            }

            // Buscar recursivamente en contenedores
            if ($child instanceof Container) {
                $found = $child->findByName($name);
                if ($found !== null) {
                    return $found;
                }
            }

            // Buscar en tarjetas ItemCard ya montadas dentro de CardGrid
            if ($child instanceof CardGrid) {
                $foundCard = $child->findMountedCardByName($name);
                if ($foundCard !== null) {
                    return $foundCard;
                }
            }
        }

        return null;
    }

    /**
     * Buscar componente hijo por ID (recursivo)
     *
     * @param  int  $id  ID del componente a buscar
     * @return UIElement|null Componente encontrado o null
     */
    public function findById(int $id): ?UIElement
    {
        // Verificar si este contenedor tiene el ID
        if ($this->id === $id) {
            return $this;
        }

        foreach ($this->children as $child) {
            // Verificar ID del hijo
            if ($child->getId() === $id) {
                return $child;
            }

            // Buscar recursivamente en contenedores
            if ($child instanceof Container) {
                $found = $child->findById($id);
                if ($found !== null) {
                    return $found;
                }
            }

            // Buscar en tarjetas ItemCard ya montadas dentro de CardGrid
            if ($child instanceof CardGrid) {
                $foundCard = $child->findMountedCardById($id);
                if ($foundCard !== null) {
                    return $foundCard;
                }
            }
        }

        return null;
    }
}
