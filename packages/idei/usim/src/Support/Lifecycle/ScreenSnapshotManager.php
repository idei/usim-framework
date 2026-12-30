<?php

declare(strict_types=1);

namespace Idei\Usim\Support\Lifecycle;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Calendar;
use Idei\Usim\Components\Card;
use Idei\Usim\Components\CardGrid;
use Idei\Usim\Components\Carousel;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Form;
use Idei\Usim\Components\Image;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\ItemCard;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\Label;
use Idei\Usim\Components\MenuDropdown;
use Idei\Usim\Components\NavTree;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\RichText;
use Idei\Usim\Components\Select;
use Idei\Usim\Components\Split;
use Idei\Usim\Components\Table;
use Idei\Usim\Components\TableCell;
use Idei\Usim\Components\TableHeaderCell;
use Idei\Usim\Components\TableHeaderRow;
use Idei\Usim\Components\TableRow;
use Idei\Usim\Components\Textarea;
use Idei\Usim\Components\Timer;
use Idei\Usim\Components\Uploader;
use Idei\Usim\Contracts\ComponentIdGeneratorInterface;
use Idei\Usim\Contracts\UIElement;
use Idei\Usim\Contracts\UIStateRepositoryInterface;
use Idei\Usim\Enums\LayoutType;
use Idei\Usim\Screen;
use Idei\Usim\Support\ClientContextHolder;
use Idei\Usim\Support\DesignOverlayConfig;
use Idei\Usim\UI;
use RuntimeException;

/**
 * Manages cached Screen snapshots: validation, persistence, clearing,
 * and deterministic JSON-to-Container tree reconstruction.
 */
final class ScreenSnapshotManager
{
    /**
     * @var array<string, class-string<UIElement>>
     */
    private const array TYPE_CLASS_MAP = [
        'label' => Label::class,
        'newlabel' => NewLabel::class,
        'button' => Button::class,
        'input' => Input::class,
        'select' => Select::class,
        'checkbox' => Checkbox::class,
        'card' => Card::class,
        'image' => Image::class,
        'table' => Table::class,
        'container' => Container::class,
        'tablerow' => TableRow::class,
        'tablecell' => TableCell::class,
        'tableheadercell' => TableHeaderCell::class,
        'form' => Form::class,
        'tableheaderrow' => TableHeaderRow::class,
        'menudropdown' => MenuDropdown::class,
        'navtree' => NavTree::class,
        'nav_tree' => NavTree::class,
        'uploader' => Uploader::class,
        'calendar' => Calendar::class,
        'carousel' => Carousel::class,
        'textarea' => Textarea::class,
        'rich_text' => RichText::class,
        'richtext' => RichText::class,
        'split' => Split::class,
        'timer' => Timer::class,
        'item_list' => ItemList::class,
        'itemlist' => ItemList::class,
        'item_card' => ItemCard::class,
        'itemcard' => ItemCard::class,
        'card_grid' => CardGrid::class,
        'cardgrid' => CardGrid::class,
    ];

    public function __construct(
        private readonly UIStateRepositoryInterface $stateRepository,
        private readonly ComponentIdGeneratorInterface $idGenerator,
    ) {}

    /**
     * Reconstruct the current screen component tree from cache,
     * regenerating it via buildBaseUI if missing, invalid, or built in a different locale/ClientContext.
     */
    public function reconstructTree(Screen $screen, mixed ...$params): Container
    {
        ['ui' => $jsonUI, 'locale' => $locale, 'client_context' => $clientContext] = $this->resolveCachedSnapshot($screen, ...$params);

        $rootContainer = $this->reconstructContainerFromJson($jsonUI, $screen->getContextIdentifier());
        $rootContainer->setSnapshotLocale($locale);
        $rootContainer->setSnapshotClientContext($clientContext);

        return $rootContainer;
    }

    /**
     * Get stored UI state from cache, regenerating it if missing, invalid, or built in a different locale.
     *
     * @return array<int|string, array<string, mixed>>
     */
    public function getCachedSnapshot(Screen $screen, mixed ...$params): array
    {
        return $this->resolveCachedSnapshot($screen, ...$params)['ui'];
    }

    /**
     * Store UI state snapshot and internal state in repository cache.
     */
    public function cacheSnapshot(Screen $screen, Container $container): void
    {
        $contextKey = $screen->getContextIdentifier();
        $snapshot = $container->toJson();
        $rootId = $container->getId();
        $snapshotLocale = $container->getSnapshotLocale() ?? $this->resolveCurrentLocale();
        $snapshotClientContext = $container->getSnapshotClientContext() ?? $this->resolveExpectedClientContext($screen);

        if (isset($snapshot[$rootId]) && is_array($snapshot[$rootId])) {
            $snapshot[$rootId]['_locale'] = $snapshotLocale;
            if ($snapshotClientContext !== null) {
                $snapshot[$rootId]['_client_context'] = $snapshotClientContext;
            }
        }

        $this->stateRepository->store($contextKey, $snapshot);

        $state = $screen->getStateVariables();
        if (! empty($state)) {
            $this->stateRepository->storeScreenState($contextKey, $state);
        } else {
            $this->stateRepository->clearScreenState($contextKey);
        }
    }

    /**
     * Clear the cached screen snapshot and state variables.
     */
    public function clearCachedSnapshot(Screen $screen): bool
    {
        $contextKey = $screen->getContextIdentifier();
        $this->stateRepository->clearScreenState($contextKey);

        return $this->stateRepository->clear($contextKey);
    }

    /**
     * Reconstruct a UI Container tree from an indexed JSON array snapshot.
     *
     * @param  array<int|string, array<string, mixed>>  $jsonUI
     */
    public function reconstructContainerFromJson(array $jsonUI, string $contextKey): Container
    {
        $components = $this->instantiateComponents($jsonUI, $contextKey);
        $rootContainer = $this->connectComponentHierarchy($components, $jsonUI);

        foreach ($components as $component) {
            $component->postConnect();
        }

        if (! $rootContainer instanceof Container) {
            throw new RuntimeException('No root container found in UI JSON.');
        }

        return $rootContainer;
    }

    /**
     * Map component type string to corresponding PHP class.
     *
     * @return class-string<UIElement>|null
     */
    public function mapTypeToClass(string $type): ?string
    {
        return self::TYPE_CLASS_MAP[$type] ?? null;
    }

    /**
     * @phpstan-assert-if-true array<int|string, array<string, mixed>> $ui
     */
    public function isTypedSnapshot(mixed $ui): bool
    {
        if (! is_array($ui)) {
            return false;
        }

        foreach ($ui as $component) {
            if (! is_array($component)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Reject snapshots that reference missing parents or inconsistent table subtrees.
     *
     * @param  array<int|string, array<string, mixed>>  $ui
     */
    public function isValidSnapshot(array $ui): bool
    {
        foreach ($ui as $componentId => $component) {
            if ($this->hasMissingParent($ui, $component)) {
                return false;
            }

            if (($component['type'] ?? null) === 'table' && ! $this->isValidTableSnapshot($ui, $componentId, $component)) {
                return false;
            }
        }

        return true;
    }

    private function restoreStateVariables(Screen $screen, string $contextKey): void
    {
        $cachedState = $this->stateRepository->getScreenState($contextKey);
        if (! empty($cachedState)) {
            $screen->injectStateVariables($cachedState);
        }
    }

    private function buildRootContainer(Screen $screen, string $contextKey, ?string $clientContextFingerprint = null): Container
    {
        $currentClassSlug = strtolower(str_replace('\\', '_', $screen::class))
            .($screen->modalLayerIndex > 0 ? "_{$screen->modalLayerIndex}" : '');

        $container = UI::container($currentClassSlug, $contextKey)
            ->parent($screen->parent)
            ->modalLayerIndex($screen->modalLayerIndex)
            ->setSnapshotLocale($this->resolveCurrentLocale())
            ->setSnapshotClientContext($clientContextFingerprint)
            ->layout(LayoutType::VERTICAL)
            ->justifyContent('center')
            ->alignItems('center');

        if (DesignOverlayConfig::enabled()) {
            $container->dataAttributes(['usim-screen' => $screen::class]);
        }

        return $container;
    }

    /**
     * Resolve cached UI snapshot alongside its locale and optional ClientContext fingerprint,
     * rebuilding cleanly on miss, corruption, locale change, or opt-in ClientContext change.
     *
     * On locale or ClientContext mismatch, `state_*` variables in `ui_screen_state:*` are intentionally
     * preserved and editable form values are migrated by component `name` into the rebuilt tree.
     *
     * @return array{ui: array<int|string, array<string, mixed>>, locale: string, client_context: ?string}
     */
    private function resolveCachedSnapshot(Screen $screen, mixed ...$params): array
    {
        $contextKey = $screen->getContextIdentifier();
        $cachedUI = $this->stateRepository->get($contextKey);
        $currentLocale = $this->resolveCurrentLocale();
        $expectedClientContext = $this->resolveExpectedClientContext($screen);
        /** @var array<string, array{type: string, value?: mixed, checked?: bool, selected_items?: array<int, mixed>}> $preservedValues */
        $preservedValues = [];
        $rebuiltForClientContext = false;

        if ($this->isTypedSnapshot($cachedUI) && $this->isValidSnapshot($cachedUI)) {
            $snapshotLocale = $this->extractSnapshotLocale($cachedUI);
            $snapshotClientContext = $this->extractSnapshotClientContext($cachedUI);
            $localeMatches = $snapshotLocale === $currentLocale;
            $contextMatches = $expectedClientContext === null || $snapshotClientContext === $expectedClientContext;

            if ($localeMatches && $contextMatches) {
                $this->restoreStateVariables($screen, $contextKey);

                return [
                    'ui' => $this->stripSnapshotMetadata($cachedUI),
                    'locale' => $snapshotLocale,
                    'client_context' => $snapshotClientContext,
                ];
            }

            // Locale or opt-in ClientContext changed: keep state_* intact and migrate editable field values by name.
            $this->restoreStateVariables($screen, $contextKey);
            $rebuiltForClientContext = ! $contextMatches;
            if ($rebuiltForClientContext) {
                $preservedValues = $this->extractPreservableComponentValues($cachedUI);
            }
            $this->idGenerator->resetContext($contextKey);
        } elseif ($cachedUI !== null) {
            $this->stateRepository->clear($contextKey);
        }

        $container = $this->buildRootContainer($screen, $contextKey, $expectedClientContext);
        $screen->callBuildBaseUI($container, ...$params);

        if ($preservedValues !== []) {
            $this->applyPreservedComponentValues($container, $preservedValues);
        }

        if ($rebuiltForClientContext) {
            $screen->markRebuiltFromClientContext(true);
        }

        $ui = $container->root(true)->toJson();
        $this->cacheSnapshot($screen, $container);

        return [
            'ui' => $ui,
            'locale' => $container->getSnapshotLocale() ?? $currentLocale,
            'client_context' => $container->getSnapshotClientContext() ?? $expectedClientContext,
        ];
    }

    private function resolveExpectedClientContext(Screen $screen): ?string
    {
        $dimensions = $screen::responsiveContextDimensions();
        if ($dimensions === []) {
            return null;
        }

        $fingerprint = ClientContextHolder::current()->fingerprint($dimensions);

        return $fingerprint !== '' ? $fingerprint : null;
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $ui
     */
    private function extractSnapshotClientContext(array $ui): ?string
    {
        foreach ($ui as $component) {
            if (($component['root'] ?? false) === true) {
                $ctx = $component['_client_context'] ?? null;

                return is_string($ctx) && trim($ctx) !== ''
                    ? trim($ctx)
                    : null;
            }
        }

        return null;
    }

    /**
     * Extract user-editable component values indexed by component `name` from a previous snapshot.
     *
     * @param  array<int|string, array<string, mixed>>  $ui
     * @return array<string, array{type: string, value?: mixed, checked?: bool, selected_items?: array<int, mixed>}>
     */
    private function extractPreservableComponentValues(array $ui): array
    {
        $preserved = [];

        foreach ($ui as $component) {
            $name = $component['name'] ?? null;
            $type = $component['type'] ?? null;
            if (! is_string($name) || $name === '' || ! is_string($type)) {
                continue;
            }

            $normalizedType = strtolower($type);
            if (in_array($normalizedType, ['input', 'textarea', 'rich_text', 'richtext', 'select'], true) && array_key_exists('value', $component)) {
                $preserved[$name] = ['type' => $normalizedType, 'value' => $component['value']];
            } elseif ($normalizedType === 'checkbox' && array_key_exists('checked', $component)) {
                $preserved[$name] = ['type' => 'checkbox', 'checked' => (bool) $component['checked']];
            } elseif (in_array($normalizedType, ['item_list', 'itemlist'], true) && isset($component['selected_items']) && is_array($component['selected_items'])) {
                $preserved[$name] = ['type' => 'item_list', 'selected_items' => array_values($component['selected_items'])];
            }
        }

        return $preserved;
    }

    /**
     * Re-apply preserved editable values onto a freshly rebuilt component tree by component `name`.
     *
     * @param  array<string, array{type: string, value?: mixed, checked?: bool, selected_items?: array<int, mixed>}>  $preserved
     */
    private function applyPreservedComponentValues(Container $container, array $preserved): void
    {
        foreach ($container->getChildren() as $child) {
            if ($child instanceof Container) {
                $this->applyPreservedComponentValues($child, $preserved);

                continue;
            }

            $name = $child->getName();
            if (! is_string($name) || $name === '' || ! isset($preserved[$name])) {
                continue;
            }

            $entry = $preserved[$name];
            if ($child instanceof Input || $child instanceof Textarea || $child instanceof RichText || $child instanceof Select) {
                if (array_key_exists('value', $entry)) {
                    $child->value($entry['value']);
                }
            } elseif ($child instanceof Checkbox && array_key_exists('checked', $entry)) {
                $child->checked((bool) $entry['checked']);
            } elseif ($child instanceof ItemList && isset($entry['selected_items']) && method_exists($child, 'selectedItems')) {
                $child->selectedItems($entry['selected_items']);
            }
        }
    }

    private function resolveCurrentLocale(): string
    {
        $locale = app()->getLocale();
        if (is_string($locale) && trim($locale) !== '') {
            return strtolower(trim($locale));
        }

        $fallback = config('usim.i18n.fallback_locale', 'en');

        return is_string($fallback) && trim($fallback) !== ''
            ? strtolower(trim($fallback))
            : 'en';
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $ui
     */
    private function extractSnapshotLocale(array $ui): ?string
    {
        foreach ($ui as $component) {
            if (($component['root'] ?? false) === true) {
                $locale = $component['_locale'] ?? null;

                return is_string($locale) && trim($locale) !== ''
                    ? strtolower(trim($locale))
                    : null;
            }
        }

        return null;
    }

    /**
     * Strip internal snapshot-only metadata keys before returning UI payloads to callers.
     *
     * @param  array<int|string, array<string, mixed>>  $ui
     * @return array<int|string, array<string, mixed>>
     */
    private function stripSnapshotMetadata(array $ui): array
    {
        foreach ($ui as $id => $component) {
            if (array_key_exists('_locale', $component)) {
                unset($ui[$id]['_locale']);
            }
            if (array_key_exists('_client_context', $component)) {
                unset($ui[$id]['_client_context']);
            }
        }

        return $ui;
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $jsonUI
     * @return array<int|string, UIElement>
     */
    private function instantiateComponents(array $jsonUI, string $contextKey): array
    {
        $components = [];

        foreach ($jsonUI as $id => $component) {
            $className = $this->resolveComponentClass($component);
            $numericId = (int) $id;

            if (is_numeric($id)) {
                $this->idGenerator->reserveContextId($contextKey, $numericId);
            }

            $components[$id] = $className::deserialize($numericId, $component);
        }

        return $components;
    }

    /**
     * @param  array<string, mixed>  $component
     * @return class-string<UIElement>
     */
    private function resolveComponentClass(array $component): string
    {
        $type = $component['type'] ?? null;
        if (! is_string($type) || $type === '') {
            throw new RuntimeException('Unknown component type.');
        }

        $className = $this->mapTypeToClass($type);
        if ($className === null) {
            throw new RuntimeException("Unknown component type '{$type}'.");
        }

        return $className;
    }

    /**
     * @param  array<int|string, UIElement>  $components
     * @param  array<int|string, array<string, mixed>>  $jsonUI
     */
    private function connectComponentHierarchy(array $components, array $jsonUI): ?Container
    {
        $rootContainer = null;

        foreach ($components as $id => $component) {
            if ($component instanceof Container && $component->isRoot()) {
                $rootContainer = $component;
            }

            $parentId = $this->resolveConnectableParentId($jsonUI[$id]['parent'] ?? null, $components);
            if ($parentId !== null) {
                $components[$parentId]->connectChild($component);
            }
        }

        return $rootContainer;
    }

    /**
     * @param  array<int|string, UIElement>  $components
     */
    private function resolveConnectableParentId(mixed $parentId, array $components): int|string|null
    {
        if (! is_int($parentId) && ! is_string($parentId)) {
            return null;
        }

        if (! $parentId || ! isset($components[$parentId])) {
            return null;
        }

        return $parentId;
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $ui
     * @param  array<string, mixed>  $component
     */
    private function hasMissingParent(array $ui, array $component): bool
    {
        $parent = $component['parent'] ?? null;
        $isRoot = (bool) ($component['root'] ?? false);

        return ! $isRoot
            && is_int($parent)
            && ! isset($ui[$parent])
            && ! isset($ui[(string) $parent]);
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $ui
     * @param  array<string, mixed>  $component
     */
    private function isValidTableSnapshot(array $ui, int|string $componentId, array $component): bool
    {
        return $this->hasValidTableChild($ui, $componentId, $component['rows_container'] ?? null)
            && $this->hasValidTableChild($ui, $componentId, $component['header_row'] ?? null);
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $ui
     */
    private function hasValidTableChild(array $ui, int|string $tableId, mixed $childId): bool
    {
        if (! is_int($childId) || ! isset($ui[$childId])) {
            return false;
        }

        return ($ui[$childId]['parent'] ?? null) === $tableId;
    }
}
