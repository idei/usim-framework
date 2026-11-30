<?php

namespace Idei\Usim\Navigation;

use Closure;
use Idei\Usim\Components\MenuDropdown;
use Idei\Usim\Components\NavTree;
use Idei\Usim\Navigation\Contracts\MenuProviderInterface;
use Idei\Usim\Screen;
use Idei\Usim\Support\Config\NavigationConfig;
use Idei\Usim\UI;
use Idei\Usim\ValueObjects\Size;

class MenuBuilder
{
    protected ?string $id;

    /** @var list<MenuItem> */
    protected array $items = [];

    /** @var array<string, list<Closure(MenuBuilder): void>> */
    protected array $groupExtensions = [];

    protected ?TriggerConfig $triggerConfig = null;

    protected string $position = 'bottom-left';

    protected ?string $width = null;

    protected bool $visible = true;

    public function __construct(?string $id = null)
    {
        $this->id = $id;
    }

    public static function make(?string $id = null): self
    {
        return new self($id);
    }

    public function trigger(
        TriggerConfig|string|null $label = '☰',
        ?string $icon = null,
        ?string $image = null,
        ?string $alt = null,
        string $style = 'default'
    ): self {
        if ($label instanceof TriggerConfig) {
            $this->triggerConfig = $label;

            return $this;
        }

        if ($image !== null) {
            $this->triggerConfig = TriggerConfig::image(
                image: $image,
                alt: $alt ?? 'User',
                label: $label,
                style: $style
            );

            return $this;
        }

        $this->triggerConfig = TriggerConfig::make(
            label: $label,
            icon: $icon,
            style: $style
        );

        return $this;
    }

    public function triggerImage(
        string $image,
        string $alt = 'User',
        ?string $label = null,
        string $style = 'default'
    ): self {
        $this->triggerConfig = TriggerConfig::image(
            image: $image,
            alt: $alt,
            label: $label,
            style: $style
        );

        return $this;
    }

    public function getTrigger(): ?TriggerConfig
    {
        return $this->triggerConfig;
    }

    public function position(string $position): self
    {
        $this->position = $position;

        return $this;
    }

    public function width(Size|string $width): self
    {
        $this->width = $width instanceof Size ? (string) $width : $width;

        return $this;
    }

    public function visible(bool $visible): self
    {
        $this->visible = $visible;

        return $this;
    }

    public function link(
        string $label,
        string $url,
        ?string $icon = null,
        Closure|bool|null $when = null
    ): MenuItem {
        $item = MenuItem::make($label)
            ->url($url)
            ->icon($icon)
            ->when($when);

        $this->items[] = $item;

        return $item;
    }

    /**
     * @param  class-string<Screen>  $screenClass
     */
    public function screen(
        string $screenClass,
        ?string $label = null,
        ?string $icon = null,
        Closure|bool|null $when = null
    ): MenuItem {
        $item = MenuItem::make($label)
            ->screen($screenClass, $label, $icon)
            ->when($when);

        $this->items[] = $item;

        return $item;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function action(
        string $label,
        string $action,
        array $params = [],
        ?string $icon = null,
        Closure|bool|null $when = null
    ): MenuItem {
        $item = MenuItem::make($label)
            ->action($action, $params)
            ->icon($icon)
            ->when($when);

        $this->items[] = $item;

        return $item;
    }

    /**
     * Create a new menu item that shows a screen.
     *
     * @param  class-string<Screen>  $screenClass
     * @param  bool  $modal  Whether to show the screen in a modal dialog (true) or not (false).
     * @param  Closure|bool|null  $when  A condition to determine whether the menu item should be displayed.
     *                                   Can be a Closure that returns a boolean, a boolean value, or null (always displayed).
     * @return MenuItem The created menu item.
     */
    public function screenShow(
        string $screenClass,
        bool $modal = false,
        Closure|bool|null $when = null,
        ?string $label = null,
        ?string $icon = null
    ): MenuItem {
        $resolvedLabel = $label ?? $screenClass::getMenuLabel();
        $resolvedIcon = $icon ?? $screenClass::getMenuIcon();
        $item = MenuItem::make($resolvedLabel)
            ->screen($screenClass, $resolvedLabel, $resolvedIcon)
            ->action('showScreen', ['screen' => $screenClass, 'modal' => $modal])
            ->when($when);

        $this->items[] = $item;

        return $item;
    }

    public function submenu(
        string $label,
        Closure $callback,
        ?string $icon = null,
        Closure|bool|null $when = null,
        ?string $key = null
    ): MenuItem {
        $parentItem = MenuItem::make($label)
            ->key($key)
            ->asSubmenuContainer()
            ->icon($icon)
            ->when($when);

        $subBuilder = new self;
        $subBuilder->groupExtensions = $this->groupExtensions;
        $callback($subBuilder);

        $normalizedKey = $key !== null ? strtolower(trim($key)) : '';
        if ($normalizedKey !== '' && isset($this->groupExtensions[$normalizedKey])) {
            foreach ($this->groupExtensions[$normalizedKey] as $extension) {
                $extension($subBuilder);
            }
        }

        foreach ($subBuilder->getItems() as $subItem) {
            $parentItem->addChild($subItem);
        }

        $this->items[] = $parentItem;

        return $parentItem;
    }

    /**
     * Register a callback to append custom items (e.g. actions or links) to a submenu group by key.
     *
     * @param  Closure(MenuBuilder): void  $callback
     */
    public function extendGroup(string $groupKey, Closure $callback): self
    {
        $normalizedKey = strtolower(trim($groupKey));
        if ($normalizedKey === '') {
            return $this;
        }

        $this->groupExtensions[$normalizedKey][] = $callback;

        $existing = $this->findGroupItemByKey($this->items, $normalizedKey);
        if ($existing !== null) {
            $subBuilder = new self;
            $callback($subBuilder);
            foreach ($subBuilder->getItems() as $subItem) {
                $existing->addChild($subItem);
            }
        }

        return $this;
    }

    /**
     * Append auto-discovered accessible Screens and folder groups (deduplicating already-added Screens).
     */
    public function autoDiscover(?NavigationConfig $config = null): self
    {
        $provider = $config !== null
            ? new AutoDiscoveredMenuProvider(navigationConfig: $config)
            : app(AutoDiscoveredMenuProvider::class);

        return $this->provider($provider);
    }

    /**
     * Collect all Screen FQCNs already registered in this builder (recursively across submenus).
     *
     * @return list<class-string<Screen>>
     */
    public function registeredScreenClasses(): array
    {
        $screens = [];
        $this->collectRegisteredScreens($this->items, $screens);

        return array_values(array_unique($screens));
    }

    public function separator(Closure|bool|null $when = null): MenuItem
    {
        $item = MenuItem::separator()->when($when);
        $this->items[] = $item;

        return $item;
    }

    public function item(MenuItem $item): self
    {
        $this->items[] = $item;

        return $this;
    }

    /**
     * Compose using a MenuProviderInterface
     *
     * @param  class-string<MenuProviderInterface>|MenuProviderInterface  $provider
     */
    public function provider(string|MenuProviderInterface $provider): self
    {
        $instance = is_string($provider) ? app($provider) : $provider;
        $instance->build($this);

        return $this;
    }

    /**
     * @return list<MenuItem>
     */
    public function getItems(): array
    {
        return $this->items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toArray(): array
    {
        $result = [];
        foreach ($this->items as $item) {
            $itemData = $item->toArray();
            if ($itemData !== null) {
                $result[] = $itemData;
            }
        }

        return $result;
    }

    /**
     * Populate an existing MenuDropdown instance with this builder's configuration and visible items.
     */
    public function populate(MenuDropdown $dropdown): MenuDropdown
    {
        $dropdown->clearItems();
        $dropdown->position($this->position);
        $dropdown->visible($this->visible);

        if ($this->width !== null) {
            $dropdown->width(Size::from($this->width));
        }
        $this->triggerConfig?->applyTo($dropdown);

        foreach ($this->items as $item) {
            $item->applyTo($dropdown);
        }

        return $dropdown;
    }

    /**
     * Render as a new MenuDropdown component.
     */
    public function render(?string $id = null): MenuDropdown
    {
        $componentId = $id ?? ($this->id ?? 'menu_'.uniqid());
        $dropdown = UI::menuDropdown($componentId);

        return $this->populate($dropdown);
    }

    /**
     * Populate an existing NavTree instance with this builder's visible items.
     */
    public function populateNavTree(NavTree $navTree): NavTree
    {
        $navTree->clearItems();
        $navTree->visible($this->visible);

        foreach ($this->items as $item) {
            $item->applyTo($navTree);
        }

        return $navTree;
    }

    /**
     * Render as a new NavTree component (sidebar / inline accordion without dropdowns).
     */
    public function renderNavTree(?string $id = null): NavTree
    {
        $componentId = $id ?? ($this->id ?? 'nav_'.uniqid());
        $navTree = UI::navTree($componentId);

        return $this->populateNavTree($navTree);
    }

    /**
     * @param  list<MenuItem>  $items
     */
    private function findGroupItemByKey(array $items, string $normalizedKey): ?MenuItem
    {
        foreach ($items as $item) {
            $itemKey = $item->getKey();
            if ($itemKey !== null && strtolower($itemKey) === $normalizedKey) {
                return $item;
            }

            $nested = $this->findGroupItemByKey($item->getChildren(), $normalizedKey);
            if ($nested !== null) {
                return $nested;
            }
        }

        return null;
    }

    /**
     * @param  list<MenuItem>  $items
     * @param  list<class-string<Screen>>  $collected
     */
    private function collectRegisteredScreens(array $items, array &$collected): void
    {
        foreach ($items as $item) {
            $screenClass = $item->getScreenClass();
            if ($screenClass !== null) {
                $collected[] = $screenClass;
            } else {
                $paramScreen = $item->getParams()['screen'] ?? null;
                if (\is_string($paramScreen) && is_subclass_of($paramScreen, Screen::class)) {
                    $collected[] = $paramScreen;
                }
            }

            if ($item->getChildren() !== []) {
                $this->collectRegisteredScreens($item->getChildren(), $collected);
            }
        }
    }
}
