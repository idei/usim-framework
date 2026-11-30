<?php

namespace Idei\Usim\Navigation;

use Closure;
use Idei\Usim\Navigation\Contracts\MenuTargetInterface;
use Idei\Usim\Screen;
use Illuminate\Support\Facades\Gate;

class MenuItem
{
    protected ?string $key = null;

    protected ?string $icon = null;

    protected ?string $url = null;

    protected ?string $action = null;

    /** @var array<string, mixed> */
    protected array $params = [];

    /** @var class-string<Screen>|null */
    protected ?string $screenClass = null;

    protected bool $isSeparator = false;

    protected bool $isSubmenuContainer = false;

    /** @var list<MenuItem> */
    protected array $children = [];

    /** @var list<Closure|bool> */
    protected array $conditions = [];

    /** @var list<string> */
    protected array $permissions = [];

    public function __construct(
        protected ?string $label = null
    ) {}

    public static function make(?string $label = null): self
    {
        return new self($label);
    }

    public static function separator(): self
    {
        $item = new self;
        $item->isSeparator = true;

        return $item;
    }

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function key(?string $key): self
    {
        $this->key = ($key !== null && trim($key) !== '') ? trim($key) : null;

        return $this;
    }

    public function getKey(): ?string
    {
        return $this->key;
    }

    public function asSubmenuContainer(bool $isContainer = true): self
    {
        $this->isSubmenuContainer = $isContainer;

        return $this;
    }

    public function isSubmenuContainer(): bool
    {
        return $this->isSubmenuContainer;
    }

    public function icon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function url(string $url): self
    {
        $this->url = $url;

        return $this;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function action(string $action, array $params = []): self
    {
        $this->action = $action;
        $this->params = $params;

        return $this;
    }

    public function getAction(): ?string
    {
        return $this->action;
    }

    /**
     * @return array<string, mixed>
     */
    public function getParams(): array
    {
        return $this->params;
    }

    /**
     * @param  class-string<Screen>  $screenClass
     */
    public function screen(string $screenClass, ?string $label = null, ?string $icon = null): self
    {
        $this->screenClass = $screenClass;
        if ($label !== null) {
            $this->label = $label;
        }
        if ($icon !== null) {
            $this->icon = $icon;
        }

        return $this;
    }

    /**
     * @return class-string<Screen>|null
     */
    public function getScreenClass(): ?string
    {
        return $this->screenClass;
    }

    public function when(Closure|bool|null $condition): self
    {
        if ($condition !== null) {
            $this->conditions[] = $condition;
        }

        return $this;
    }

    public function can(string $permission): self
    {
        $this->permissions[] = $permission;

        return $this;
    }

    public function addChild(MenuItem $child): self
    {
        $this->children[] = $child;

        return $this;
    }

    /**
     * @return list<MenuItem>
     */
    public function getChildren(): array
    {
        return $this->children;
    }

    public function isSeparator(): bool
    {
        return $this->isSeparator;
    }

    /**
     * Evaluates all visibility conditions, permissions, and screen access dynamically.
     */
    public function isVisible(): bool
    {
        // 1. Evaluate explicit conditions
        foreach ($this->conditions as $condition) {
            $result = $condition instanceof Closure ? $condition() : $condition;
            if (! $result) {
                return false;
            }
        }

        // 2. Evaluate Laravel permissions / gates
        foreach ($this->permissions as $permission) {
            if (! Gate::allows($permission)) {
                return false;
            }
        }

        // 3. Evaluate Screen permissions dynamically using checkAccess()
        if ($this->screenClass !== null) {
            if (! class_exists($this->screenClass) || ! is_subclass_of($this->screenClass, Screen::class)) {
                return false;
            }

            return $this->screenClass::checkAccess()['allowed'];
        }

        return true;
    }

    /**
     * Resolves metadata and converts to an array structure suitable for MenuDropdown.
     *
     * @return array<string, mixed>|null Returns null if not visible.
     */
    public function toArray(): ?array
    {
        if (! $this->isVisible()) {
            return null;
        }

        if ($this->isSeparator) {
            return ['type' => 'separator'];
        }

        $visibleChildren = $this->resolveVisibleChildren();
        if ($this->isSubmenuContainer && $visibleChildren === []) {
            return null;
        }

        [$label, $icon, $url] = $this->resolveDisplayMetadata();

        $data = [
            'label' => $label,
            'icon' => $icon,
            'url' => $url,
            'action' => $this->action,
            'params' => $this->params,
        ];

        if ($this->key !== null) {
            $data['key'] = $this->key;
        }

        if ($visibleChildren !== []) {
            $data['submenu'] = $visibleChildren;
        }

        return $data;
    }

    /**
     * Applies this item to any MenuTargetInterface component (MenuDropdown, NavTree, etc.).
     */
    public function applyTo(MenuTargetInterface $target): void
    {
        if (! $this->isVisible()) {
            return;
        }

        if ($this->isSeparator) {
            $target->separator();

            return;
        }

        $visibleChildren = $this->resolveVisibleChildren();
        if ($this->isSubmenuContainer && $visibleChildren === []) {
            return;
        }

        [$resolvedLabel, $icon, $url] = $this->resolveDisplayMetadata();

        if ($url !== null) {
            $target->link($resolvedLabel, $url, $icon);
        } elseif ($visibleChildren !== []) {
            $target->item($resolvedLabel, $this->action, $this->params, $icon, $visibleChildren, true, $this->key);
        } else {
            $target->item($resolvedLabel, $this->action, $this->params, $icon, [], true, $this->key);
        }
    }

    /**
     * @return array{0: string, 1: ?string, 2: ?string}
     */
    private function resolveDisplayMetadata(): array
    {
        $label = $this->label;
        $icon = $this->icon;
        $url = $this->url;

        if ($this->screenClass !== null) {
            $label = $label ?? $this->screenClass::getMenuLabel();
            $icon = $icon ?? $this->screenClass::getMenuIcon();
            if ($this->action === null) {
                $url = $url ?? $this->screenClass::getRoutePath();
            }
        }

        return [$label ?? '', $icon, $url];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function resolveVisibleChildren(): array
    {
        $visibleChildren = [];
        foreach ($this->children as $child) {
            $childArray = $child->toArray();
            if ($childArray !== null) {
                $visibleChildren[] = $childArray;
            }
        }

        return $visibleChildren;
    }
}
