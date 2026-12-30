<?php

namespace Idei\Usim;

use Idei\Usim\Components\Container;
use Idei\Usim\Components\Timer;
use Idei\Usim\Concerns\HandlesAuthorization;
use Idei\Usim\Concerns\HandlesEmailVerification;
use Idei\Usim\Concerns\HandlesModals;
use Idei\Usim\Concerns\HandlesNavigation;
use Idei\Usim\Concerns\HandlesScreenProperties;
use Idei\Usim\Concerns\HandlesUsernameVerification;
use Idei\Usim\Contracts\ScreenLifecycleOrchestratorInterface;
use Idei\Usim\Contracts\UIElement;
use Idei\Usim\DTOs\ClientContext;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Events\UsimTopicChanged;
use Idei\Usim\Layout\AbstractLayout;
use Idei\Usim\Layout\MainLayout;
use Idei\Usim\Layout\WorkbenchLayout;
use Idei\Usim\Screens\SidebarMenu;
use Idei\Usim\Screens\StatusBar;
use Idei\Usim\Support\ClientContextHolder;
use Idei\Usim\Support\ContainerLayoutLoader;
use Idei\Usim\Support\MethodParameterResolver;
use Idei\Usim\Support\ScreenRootRegistry;
use Idei\Usim\Support\Translation\TranslationResolver;
use Idei\Usim\Support\UIIdGenerator;
use Idei\Usim\Support\UIStateManager;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use ReflectionClass;
use RuntimeException;
use Throwable;

/**
 * Abstract user Interface Service
 *
 * Base class for all user Interface services that handles:
 * - user Interface state storage and retrieval
 * - Automatic diff calculation
 * - Event lifecycle management
 * - response formatting
 *
 * Child classes only need to:
 * 1. Implement startingUI() or buildBaseUI() to define the component structure
 * 2. Optionally implement updateUI() or postLoadUI() to populate or refresh dynamic state
 * 3. Implement event handlers that modify components (no return needed)
 *
 * The lifecycle is managed by UIEventController:
 * - initializeEventContext() - Called before event handler
 * - onEventHandler($params) - Your event handler
 * - finalizeEventContext() - Called after event handler, returns formatted response
 *
 * @method void buildBaseUI(Container $container, mixed ...$params)
 * @method Container startingUI(mixed ...$params)
 * @method void postLoadUI(mixed ...$params)
 * @method void updateUI(mixed ...$params)
 */
abstract class Screen
{
    use HandlesAuthorization;
    use HandlesEmailVerification;
    use HandlesModals;
    use HandlesNavigation;
    use HandlesUsernameVerification;
    use HandlesScreenProperties;

    public function __construct()
    {
        $this->autoWireComponentProperties();
    }

    /**
     * Whether this screen should remain mounted when embedded in a non-persistent
     * auxiliary layout slot (such as `left_panel`) during main-slot navigation.
     */
    public static bool $persistOnNavigate = false;

    public static function shouldPersistOnNavigate(): bool
    {
        return static::$persistOnNavigate;
    }

    /**
     * Current container instance
     */
    protected Container $container;

    /**
     * State before modifications (for diff calculation)
     *
     * @var array<int|string, array<string, mixed>>|null
     */
    protected ?array $oldUI = null;

    /**
     * State after modifications (for diff calculation)
     *
     * @var array<int|string, array<string, mixed>>|null
     */
    protected ?array $newUI = null;

    /**
     * Query parameters from the request
     *
     * @var array<string, mixed>
     */
    protected array $queryParams = [];

    /**
     * Incoming storage from the request
     *
     * @var array<string, mixed>
     */
    protected array $incomingStorage = [];

    /**
     * Active incoming storage for nested screen embedding
     *
     * @var array<string, mixed>
     */
    protected static array $currentIncomingStorage = [];

    /**
     * Active query parameters for nested screen embedding
     *
     * @var array<string, mixed>
     */
    protected static array $currentQueryParams = [];

    /**
     * Parent context for this screen (used for nested screens)
     */
    public protected(set) int|string|null $parent = 'main';

    /**
     * Component ID of the caller screen if this screen was opened as a modal or child.
     */
    protected ?int $callerScreenId = null;

    /**
     * Class of the caller screen if this screen was opened as a modal or child.
     *
     * @var class-string<Screen>|null
     */
    protected ?string $callerScreenClass = null;

    /**
     * Registered callback action method to trigger on caller screen when this modal finishes.
     */
    protected ?string $callbackAction = null;

    /**
     * Stack / layer index when screen is displayed as a stacked modal.
     */
    public int $modalLayerIndex = 0;

    /**
     * Server-side fingerprint used by `hasDataChanged()` for version-gated refreshes.
     */
    protected ?string $state_data_fingerprint = null;

    /**
     * Get unique context identifier for this screen instance.
     */
    public function getContextIdentifier(): string
    {
        if ($this->modalLayerIndex > 0) {
            return static::class.'@'.$this->modalLayerIndex;
        }

        return static::class;
    }

    /**
     * Layout class to frame this screen.
     * Can be class-string<\Idei\Usim\Layout\AbstractLayout>, 'default', or null for kiosk/standalone.
     *
     * @var class-string<AbstractLayout>|string|null
     */
    public static ?string $layout = 'default';

    /**
     * Optional declarative YAML container layout file (.layout.yaml) for automatic startingUI().
     */
    protected static ?string $layoutFile = null;

    /**
     * Enable convention-based auto-translation for empty component textual properties.
     */
    protected static bool $autoTranslate = false;

    /**
     * ClientContext dimensions that alter this Screen's server-side component tree.
     * Empty by default (opt-in): orientation/viewport adjustments resolve client-side with zero rebuilds.
     *
     * Supported values: 'platform', 'width_class', 'height_class', 'orientation', 'input_mode'.
     *
     * @var list<string>
     */
    protected static array $responsiveContextDimensions = [];

    /**
     * Indicates that this Screen instance just rebuilt its UI tree lazily due to a ClientContext change.
     */
    protected bool $rebuiltFromClientContext = false;

    public function markRebuiltFromClientContext(bool $rebuilt = true): void
    {
        $this->rebuiltFromClientContext = $rebuilt;
    }

    public function wasRebuiltFromClientContext(): bool
    {
        return $this->rebuiltFromClientContext;
    }

    /**
     * Return the ClientContext dimensions that require rebuilding this Screen's cached UI tree.
     *
     * @return list<string>
     */
    public static function responsiveContextDimensions(): array
    {
        return static::$responsiveContextDimensions;
    }

    /**
     * Access the request-scoped ClientContext (two-axis viewport, orientation, input mode, timezone, hardware).
     */
    protected function clientContext(): ClientContext
    {
        return ClientContextHolder::current();
    }

    protected function isCompactWidth(): bool
    {
        return $this->clientContext()->isCompactWidth();
    }

    protected function isMediumWidth(): bool
    {
        return $this->clientContext()->isMediumWidth();
    }

    protected function isExpandedWidth(): bool
    {
        return $this->clientContext()->isExpandedWidth();
    }

    protected function isCompactHeight(): bool
    {
        return $this->clientContext()->isCompactHeight();
    }

    protected function isPortrait(): bool
    {
        return $this->clientContext()->isPortrait();
    }

    protected function isLandscape(): bool
    {
        return $this->clientContext()->isLandscape();
    }

    protected function isTouch(): bool
    {
        return $this->clientContext()->isTouch();
    }

    protected function clientTimezone(): ?string
    {
        return $this->clientContext()->timezone;
    }

    protected function hasHardware(string $capability): bool
    {
        return $this->clientContext()->hasHardware($capability);
    }

    /**
     * Determine whether convention-based auto-translation is enabled on this Screen.
     */
    public function isAutoTranslateEnabled(): bool
    {
        return static::$autoTranslate;
    }

    /**
     * Whether this screen should appear in auto-discovered navigation menus (e.g. built-in SidebarMenu).
     * Set to false on helper/detail/standalone screens that should not be listed automatically.
     */
    public static bool $showInMenu = true;

    /**
     * Optional menu sort order for auto-discovered menus (lower numbers appear first; null = default order).
     */
    public static ?int $menuOrder = null;

    /**
     * Optional explicit menu icon (SVG registry name or emoji) overriding language file defaults.
     */
    public static ?string $menuIcon = null;

    public static function shouldShowInMenu(): bool
    {
        return static::$showInMenu && static::isFeatureEnabled();
    }

    public static function getMenuOrder(): ?int
    {
        return static::$menuOrder;
    }

    /**
     * Default layout slot where this screen is mounted (e.g. 'main', 'center', 'right_panel').
     */
    public static string $defaultSlot = 'main';

    /**
     * Custom menu screen class to embed in the layout.
     * If null, the layout's default menu is used.
     *
     * @var class-string<Screen>|string|null
     */
    public static ?string $menuScreen = null;

    /**
     * Layout instance currently applied to this screen, if any.
     */
    protected ?AbstractLayout $layoutInstance = null;

    /**
     * Resolve a layout declaration (FQCN, 'default', 'workbench', 'main', or null) to a concrete AbstractLayout class.
     *
     * For short aliases ('workbench', 'main') and standard App\UI\Layouts\* names, an application-owned
     * layout class takes precedence when present, falling back cleanly to the built-in package layout.
     *
     * @return class-string<AbstractLayout>|null
     */
    public static function resolveLayoutClass(?string $layout): ?string
    {
        if ($layout === null) {
            return null;
        }

        $trimmed = trim($layout);
        if ($trimmed === '' || strtolower($trimmed) === 'none' || strtolower($trimmed) === 'null') {
            return null;
        }

        /** @var UsimConfig $usimConfig */
        $usimConfig = app(UsimConfig::class);

        if (strtolower($trimmed) === 'default') {
            $isGuest = ! Auth::guard('web')->check() && ! Auth::guard('device')->check();
            $rawGuestLayout = config('usim.guest_layout', $usimConfig->guestLayout);
            $guestLayout = \is_string($rawGuestLayout) && trim($rawGuestLayout) !== '' ? trim($rawGuestLayout) : null;

            $rawDefaultLayout = config('usim.default_layout', $usimConfig->defaultLayout);
            $defaultLayout = \is_string($rawDefaultLayout) && trim($rawDefaultLayout) !== ''
                ? trim($rawDefaultLayout)
                : $usimConfig->defaultLayout;

            $selected = ($isGuest && $guestLayout !== null) ? $guestLayout : $defaultLayout;

            if (strtolower($selected) === 'default') {
                return self::resolveLayoutAlias('workbench', $usimConfig);
            }

            return self::resolveLayoutClass($selected);
        }

        $aliasClass = self::resolveLayoutAlias($trimmed, $usimConfig);
        if ($aliasClass !== null) {
            return $aliasClass;
        }

        if (class_exists($trimmed) && is_subclass_of($trimmed, AbstractLayout::class)) {
            /** @var class-string<AbstractLayout> $trimmed */
            return $trimmed;
        }

        // Resilient fallback if config/screen references App\UI\Layouts\WorkbenchLayout or MainLayout before publishing
        $normalized = ltrim($trimmed, '\\');
        $layoutsNamespace = self::resolveLayoutsNamespace($usimConfig);
        if ($normalized === 'App\\UI\\Layouts\\WorkbenchLayout' || $normalized === $layoutsNamespace.'\\WorkbenchLayout') {
            return WorkbenchLayout::class;
        }
        if ($normalized === 'App\\UI\\Layouts\\MainLayout' || $normalized === $layoutsNamespace.'\\MainLayout') {
            return MainLayout::class;
        }

        return null;
    }

    /**
     * Resolve short built-in layout aliases ('workbench', 'main'), preferring app-level overrides when present.
     *
     * @return class-string<AbstractLayout>|null
     */
    protected static function resolveLayoutAlias(string $alias, UsimConfig $usimConfig): ?string
    {
        $normalized = strtolower(trim($alias));
        $map = [
            'workbench' => ['WorkbenchLayout', WorkbenchLayout::class],
            'main' => ['MainLayout', MainLayout::class],
        ];

        if (! isset($map[$normalized])) {
            return null;
        }

        [$className, $packageFallback] = $map[$normalized];
        $appCandidate = self::resolveLayoutsNamespace($usimConfig).'\\'.$className;

        if (class_exists($appCandidate) && is_subclass_of($appCandidate, AbstractLayout::class)) {
            /** @var class-string<AbstractLayout> $appCandidate */
            return $appCandidate;
        }

        return $packageFallback;
    }

    protected static function resolveLayoutsNamespace(UsimConfig $usimConfig): string
    {
        $screensNamespace = trim($usimConfig->screensNamespace, '\\');

        return str_ends_with($screensNamespace, '\\Screens')
            ? Str::beforeLast($screensNamespace, '\\Screens').'\\Layouts'
            : 'App\\UI\\Layouts';
    }

    /**
     * Resolve a default Workbench shell screen class ('sidebar' or 'status_bar'),
     * preferring the configured app class when it exists and falling back to USIM's built-in screen.
     *
     * @return class-string<Screen>|null
     */
    public static function resolveShellScreenClass(string $slot): ?string
    {
        /** @var UsimConfig $usimConfig */
        $usimConfig = app(UsimConfig::class);

        [$configKey, $configFallback, $packageFallback] = match ($slot) {
            'sidebar' => [
                'usim.default_sidebar_menu_screen',
                $usimConfig->defaultSidebarMenuScreen,
                SidebarMenu::class,
            ],
            'status_bar' => [
                'usim.default_status_bar_screen',
                $usimConfig->defaultStatusBarScreen,
                StatusBar::class,
            ],
            default => [null, null, null],
        };

        if ($configKey === null || $packageFallback === null) {
            return null;
        }

        $configured = config($configKey, $configFallback);
        if (\is_string($configured) && trim($configured) !== '') {
            $candidate = is_subclass_of($configured, self::class)
                ? $configured
                : self::resolveScreenClassFromSlug($configured);

            if ($candidate !== null && class_exists($candidate) && is_subclass_of($candidate, self::class)) {
                /** @var class-string<Screen> $candidate */
                return $candidate;
            }
        }

        return $packageFallback;
    }

    /**
     * Resolve the layout class for this screen.
     *
     * Precedence:
     * 1. static::$layout === null -> standalone/kiosk screen (no layout, always wins)
     * 2. static::$layout !== 'default' -> explicit layout class or alias ('workbench', 'main') declared by the Screen
     * 3. static::$layout === 'default' -> guest_layout when unauthenticated (if configured), otherwise default_layout
     *
     * @return class-string<AbstractLayout>|null
     */
    public static function getLayoutClass(): ?string
    {
        return self::resolveLayoutClass(static::$layout);
    }

    /**
     * Get the active layout instance associated with this screen or request context.
     */
    public function getLayout(): ?AbstractLayout
    {
        if ($this->layoutInstance !== null) {
            return $this->layoutInstance;
        }

        if (AbstractLayout::current() !== null) {
            return AbstractLayout::current();
        }

        if (app()->bound(AbstractLayout::class)) {
            /** @var AbstractLayout $layout */
            $layout = app(AbstractLayout::class);

            return $layout;
        }

        $layoutClass = null;

        // 1. Respect the layout physically mounted in the client's root #main (including explicit null for kiosk/standalone)
        if (UIStateManager::hasClientActiveLayout()) {
            $activeLayout = UIStateManager::getClientActiveLayout();
            if ($activeLayout === null) {
                return null;
            }
            $layoutClass = $activeLayout;
        }

        // 2. Otherwise inspect the tracked current screen class
        if ($layoutClass === null) {
            $currentScreenClass = UIStateManager::getClientCurrentScreenClass();
            if ($currentScreenClass !== null && class_exists($currentScreenClass) && is_subclass_of($currentScreenClass, self::class)) {
                $layoutClass = $currentScreenClass::getLayoutClass();
                if ($layoutClass === null) {
                    return null;
                }
            }
        }

        // 3. Fallback to configured layout when invoked without a host page (e.g., standalone Menu tests)
        if ($layoutClass === null) {
            $layoutClass = self::resolveLayoutClass('default');
        }

        if ($layoutClass !== null && class_exists($layoutClass) && is_subclass_of($layoutClass, AbstractLayout::class)) {
            /** @var AbstractLayout $layout */
            $layout = app($layoutClass);
            $layout->initializeEventContext();
            AbstractLayout::setCurrent($layout);

            return $layout;
        }

        return null;
    }

    /**
     * Resolve the menu screen class for this screen.
     *
     * @return class-string<Screen>|null
     */
    public static function getMenuScreen(): ?string
    {
        if (static::$menuScreen !== null) {
            if (class_exists(static::$menuScreen) && is_subclass_of(static::$menuScreen, self::class)) {
                return static::$menuScreen;
            }

            $resolved = static::resolveScreenClassFromSlug(static::$menuScreen);
            if ($resolved !== null && class_exists($resolved) && is_subclass_of($resolved, self::class)) {
                return $resolved;
            }
        }

        /** @var UsimConfig $usimConfig */
        $usimConfig = app(UsimConfig::class);
        $defaultMenu = $usimConfig->defaultMenuScreen;

        if (class_exists($defaultMenu) && is_subclass_of($defaultMenu, self::class)) {
            return $defaultMenu;
        }

        return null;
    }

    /**
     * Resolve a screen class from a route slug (e.g. 'admin/users-manager' -> 'App\UI\Screens\Admin\UsersManager').
     *
     * @return class-string<Screen>|null
     */
    public static function resolveScreenClassFromSlug(string $screenRoute): ?string
    {
        /** @var UsimConfig $usimConfig */
        $usimConfig = app(UsimConfig::class);

        return $usimConfig->resolveScreenClass($screenRoute);
    }

    /**
     * Resolve a screen slug from a class-string (e.g. 'App\UI\Screens\Admin\UsersManager' -> 'admin/users-manager').
     */
    public static function resolveScreenSlug(string $screenClass): string
    {
        /** @var UsimConfig $usimConfig */
        $usimConfig = app(UsimConfig::class);

        return $usimConfig->resolveScreenSlug($screenClass);
    }

    /**
     * Determine if this screen should display a layout.
     */
    public static function hasLayout(): bool
    {
        return static::getLayoutClass() !== null;
    }

    /**
     * Get the default layout slot for this screen.
     */
    public static function getDefaultSlot(): string
    {
        return static::$defaultSlot;
    }

    /**
     * Get the layout instance applied to this screen, if any.
     */
    public function getLayoutInstance(): ?AbstractLayout
    {
        return $this->layoutInstance;
    }

    protected function uiChanges(): UIChangesCollector
    {
        return app(UIChangesCollector::class);
    }

    public function getUiChanges(): UIChangesCollector
    {
        return $this->uiChanges();
    }

    /**
     * Resolve and validate a Screen instance from the service container.
     *
     * @param  class-string<Screen>|string|null  $screenClass
     *
     * @throws RuntimeException If the class does not exist or is not an instantiable Screen.
     */
    public static function make(?string $screenClass = null): Screen
    {
        $targetClass = $screenClass ?? static::class;

        if (! class_exists($targetClass) || ! is_subclass_of($targetClass, self::class)) {
            throw new RuntimeException("Resolved screen [{$targetClass}] is not a valid Screen instance.");
        }

        $reflection = new ReflectionClass($targetClass);
        if ($reflection->isAbstract()) {
            throw new RuntimeException("Cannot instantiate abstract screen [{$targetClass}].");
        }

        /** @var static $screen */
        $screen = app($targetClass);

        return $screen;
    }

    // Modal management and authorization methods are provided by HandlesModals and HandlesAuthorization traits.

    /**
     * Get the menu label for this screen.
     * Defaults to the class name (spaced and capitalized).
     * Override this in child classes to customize.
     */
    public static function getMenuLabel(): string
    {
        return t('screens.'.static::getScreenSlug().'.menu_title');
    }

    /**
     * Get the menu icon for this screen (SVG registry name or emoji).
     * Checks `static::$menuIcon` first, then falls back to `screens.<slug>.icon`.
     */
    public static function getMenuIcon(): ?string
    {
        if (static::$menuIcon !== null && trim(static::$menuIcon) !== '') {
            return trim(static::$menuIcon);
        }

        return t('screens.'.static::getScreenSlug().'.icon');
    }

    /**
     * Resolve translated string, supporting relative keys (e.g. '.labels.intro').
     *
     * @param  array<string, mixed>  $params
     */
    public function t(string $key, array $params = [], ?string $language = null): string
    {
        if (str_starts_with($key, '.')) {
            $prefix = TranslationResolver::resolveClassPrefix(static::class);
            $key = $prefix !== null ? $prefix.$key : $key;
        }

        return t($key, $params, $language);
    }

    /**
     * Get the route path for this screen.
     * Auto-generates based on namespace location relative to Screen root.
     * E.g. App\UI\Screens\Admin\UsersManager -> /admin/dashboard
     */
    public static function getRoutePath(): string
    {
        $prefixConfig = config('usim.screens_namespace', 'App\\UI\\Screens');
        $prefix = \is_string($prefixConfig) ? $prefixConfig : 'App\\UI\\Screens';

        return ScreenRootRegistry::resolveRoutePath(static::class, $prefix);
    }

    /**
     * Normalize parameters into a flat array of scalar query string values for browser URLs.
     *
     * @param  array<int|string, mixed>  $params
     * @return array<string, string|int|float|bool>
     */
    public static function normalizeParamsForUrl(array $params): array
    {
        /** @var array<string, string|int|float|bool> $normalized */
        $normalized = [];
        foreach ($params as $key => $value) {
            if (! is_string($key)) {
                continue;
            }
            if ($value instanceof Model) {
                $keyVal = $value->getKey();
                if (is_scalar($keyVal)) {
                    $normalized[$key] = $keyVal;
                } elseif ($keyVal instanceof \Stringable) {
                    $normalized[$key] = (string) $keyVal;
                }
            } elseif ($value instanceof \BackedEnum) {
                $normalized[$key] = $value->value;
            } elseif (is_scalar($value)) {
                $normalized[$key] = $value;
            } elseif ($value instanceof \Stringable) {
                $normalized[$key] = (string) $value;
            }
        }

        return $normalized;
    }

    /**
     * Get the lifecycle orchestrator instance for this screen.
     */
    public static function getLifecycleOrchestrator(): ScreenLifecycleOrchestratorInterface
    {
        return app(ScreenLifecycleOrchestratorInterface::class);
    }

    public function getContainer(): ?Container
    {
        return $this->container ?? null;
    }

    public function setContainer(Container $container): static
    {
        $this->container = $container;

        return $this;
    }

    public function hasContainer(): bool
    {
        return isset($this->container);
    }

    /**
     * @return array<int|string, array<string, mixed>>|null
     */
    public function getOldUI(): ?array
    {
        return $this->oldUI;
    }

    /**
     * @param  array<int|string, array<string, mixed>>|null  $oldUI
     */
    public function setOldUI(?array $oldUI): static
    {
        $this->oldUI = $oldUI;

        return $this;
    }

    /**
     * @return array<int|string, array<string, mixed>>|null
     */
    public function getNewUI(): ?array
    {
        return $this->newUI;
    }

    /**
     * @param  array<int|string, array<string, mixed>>|null  $newUI
     */
    public function setNewUI(?array $newUI): static
    {
        $this->newUI = $newUI;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getIncomingStorage(): array
    {
        return $this->incomingStorage;
    }

    /**
     * @param  array<string, mixed>  $incomingStorage
     */
    public function setIncomingStorage(array $incomingStorage): static
    {
        $this->incomingStorage = $incomingStorage;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getQueryParams(): array
    {
        return $this->queryParams;
    }

    /**
     * Retrieve a query parameter or all query parameters from the URL.
     */
    public function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return ! empty($this->queryParams) ? $this->queryParams : request()->query();
        }

        $val = data_get($this->queryParams, $key);
        if ($val !== null) {
            return $val;
        }

        return request()->query($key, $default);
    }

    /**
     * @param  array<string, mixed>  $queryParams
     */
    public function setQueryParams(array $queryParams): static
    {
        $this->queryParams = $queryParams;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public static function getCurrentIncomingStorage(): array
    {
        return self::$currentIncomingStorage;
    }

    /**
     * @param  array<string, mixed>  $storage
     */
    public static function setCurrentIncomingStorage(array $storage): void
    {
        self::$currentIncomingStorage = $storage;
    }

    /**
     * @return array<string, mixed>
     */
    public static function getCurrentQueryParams(): array
    {
        return self::$currentQueryParams;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public static function setCurrentQueryParams(array $params): void
    {
        self::$currentQueryParams = $params;
    }

    /**
     * Clear static request-scoped storage and query holders (Octane/RoadRunner hygiene).
     */
    public static function resetRequestContext(): void
    {
        self::$currentIncomingStorage = [];
        self::$currentQueryParams = [];
    }

    public function setParent(int|string|null $parent): static
    {
        $this->parent = $parent;

        return $this;
    }

    public function setLayoutInstance(?AbstractLayout $layoutInstance): static
    {
        $this->layoutInstance = $layoutInstance;

        return $this;
    }

    public function callBuildBaseUI(Container $container, mixed ...$params): void
    {
        $this->autoWireComponentProperties();

        if (method_exists($this, 'buildBaseUI')) {
            $reflectionMethod = new \ReflectionMethod($this, 'buildBaseUI');
            $unpackedParams = (count($params) === 1 && isset($params[0]) && is_array($params[0])) ? $params[0] : $params;

            /** @var MethodParameterResolver $resolver */
            $resolver = app(MethodParameterResolver::class);
            $arguments = $resolver->resolve(
                reflectionMethod: $reflectionMethod,
                screen: $this,
                parameters: $unpackedParams,
                queryParams: static::getCurrentQueryParams(),
                incomingStorage: static::getCurrentIncomingStorage(),
                provided: [
                    Container::class => $container,
                    'container' => $container,
                ]
            );

            $reflectionMethod->invokeArgs($this, $arguments);
        } else {
            $staticUI = $this->callStartingUI(...$params);
            if ($staticUI) {
                $container->add($staticUI);
            } elseif (static::$layoutFile !== null || ContainerLayoutLoader::hasDefaultLayout(static::class)) {
                $container->add($this->layoutContainer(static::$layoutFile));
            } else {
                throw new \LogicException(sprintf('Screen [%s] must implement startingUI():Container method or provide a .layout.yaml file.', static::class));
            }
        }

        $this->reconcileComponentProperties($container);
    }

    /**
     * Build a root Container configured from a declarative .layout.yaml file.
     * Defaults to "<kebab-class-name>.layout.yaml" in the same directory as the Screen.
     */
    protected function layoutContainer(?string $path = null, ?string $name = null): Container
    {
        $resolvedPath = $path ?? static::$layoutFile;
        $meta = ContainerLayoutLoader::loadFileWithMeta($resolvedPath, static::class);
        $definition = $meta['definition'];

        $wrapperName = $name;
        if ($wrapperName === null || trim($wrapperName) === '') {
            $yamlName = $definition['name'] ?? null;
            $wrapperName = is_string($yamlName) && trim($yamlName) !== ''
                ? trim($yamlName)
                : Str::snake(class_basename(static::class)).'_wrapper';
        }

        $containerContext = UIIdGenerator::getCurrentContext() ?? $this->getContextIdentifier();

        return UI::container($wrapperName, $containerContext)
            ->layoutSourcePath($meta['resolvedPath'])
            ->layoutBaseDir(dirname($meta['resolvedPath']))
            ->layoutDefinition($definition, static::class, static::$autoTranslate);
    }

    private function callStartingUI(mixed ...$params): ?Container
    {
        if (method_exists($this, 'startingUI')) {
            $reflectionMethod = new \ReflectionMethod($this, 'startingUI');
            // Check the method return type to ensure it returns a ONLY a not null Container
            $returnType = $reflectionMethod->getReturnType();
            if ($returnType instanceof \ReflectionNamedType && $returnType->getName() !== Container::class) {
                throw new \LogicException(sprintf('Screen [%s] startingUI() method must return a Container.', static::class));
            }
            $unpackedParams = (count($params) === 1 && isset($params[0]) && is_array($params[0])) ? $params[0] : $params;

            /** @var MethodParameterResolver $resolver */
            $resolver = app(MethodParameterResolver::class);
            $arguments = $resolver->resolve(
                reflectionMethod: $reflectionMethod,
                screen: $this,
                parameters: $unpackedParams,
                queryParams: static::getCurrentQueryParams(),
                incomingStorage: static::getCurrentIncomingStorage(),
                provided: []
            );

            $result = $reflectionMethod->invokeArgs($this, $arguments);

            return $result instanceof Container ? $result : null;
        }

        return null;
    }

    /**
     * @param  array<string|int, mixed>  $params
     */
    public function callPostLoadUI(array $params = []): void
    {
        $methodsToCall = [];

        $hasUpdateUI = method_exists($this, 'updateUI');
        $hasPostLoadUI = method_exists($this, 'postLoadUI');

        if ($hasPostLoadUI && $hasUpdateUI) {
            $postLoadDeclaringClass = (new \ReflectionMethod($this, 'postLoadUI'))->getDeclaringClass()->getName();
            $updateUIDeclaringClass = (new \ReflectionMethod($this, 'updateUI'))->getDeclaringClass()->getName();

            if ($postLoadDeclaringClass !== $updateUIDeclaringClass) {
                // If one is declared in parent (e.g. AbstractLayout) and the other in child, run parent first, then child
                if (is_subclass_of($updateUIDeclaringClass, $postLoadDeclaringClass)) {
                    $methodsToCall = ['postLoadUI', 'updateUI'];
                } elseif (is_subclass_of($postLoadDeclaringClass, $updateUIDeclaringClass)) {
                    $methodsToCall = ['updateUI', 'postLoadUI'];
                } else {
                    $methodsToCall = ['updateUI'];
                }
            } else {
                // Both declared on the same class; prefer updateUI to avoid duplicate runs
                $methodsToCall = ['updateUI'];
            }
        } elseif ($hasUpdateUI) {
            $methodsToCall = ['updateUI'];
        } elseif ($hasPostLoadUI) {
            $methodsToCall = ['postLoadUI'];
        }

        foreach ($methodsToCall as $method) {
            $this->invokeLifecycleMethod($method, $params);
        }
    }

    /**
     * Alias for callPostLoadUI.
     *
     * @param  array<string|int, mixed>  $params
     */
    public function callUpdateUI(array $params = []): void
    {
        $this->callPostLoadUI($params);
    }

    /**
     * @param  array<string|int, mixed>  $params
     */
    private function invokeLifecycleMethod(string $method, array $params = []): void
    {
        $reflectionMethod = new \ReflectionMethod($this, $method);
        if ($reflectionMethod->getNumberOfParameters() === 0) {
            $reflectionMethod->invoke($this);

            return;
        }

        /** @var MethodParameterResolver $resolver */
        $resolver = app(MethodParameterResolver::class);
        $arguments = $resolver->resolve(
            reflectionMethod: $reflectionMethod,
            screen: $this,
            parameters: $params,
            queryParams: static::getCurrentQueryParams(),
            incomingStorage: static::getCurrentIncomingStorage(),
            provided: [
                Container::class => $this->container ?? null,
                'container' => $this->container ?? null,
            ]
        );

        $reflectionMethod->invokeArgs($this, $arguments);
    }

    /**
     * @return array<int|string, array<string, mixed>>
     */
    public function callBuildDiffResponse(bool $reload = false): array
    {
        return $this->buildDiffResponse($reload);
    }

    /**
     * Render the screen for an initial page view or full reload.
     *
     * @param  array<string, mixed>  $incomingStorage  Storage data from frontend
     * @param  array<string, mixed>  $queryParams  Query parameters from frontend
     * @param  int|string|null  $parent  Target parent container (default: 'main')
     * @param  bool  $shouldReset  Whether to reset screen cache before rendering
     * @param  array<int|string, mixed>  $buildParams  Parameters passed to buildBaseUI
     */
    public function render(
        array $incomingStorage = [],
        array $queryParams = [],
        int|string|null $parent = 'main',
        bool $shouldReset = false,
        array $buildParams = []
    ): void {
        static::getLifecycleOrchestrator()->render(
            screen: $this,
            incomingStorage: $incomingStorage,
            queryParams: $queryParams,
            parent: $parent,
            shouldReset: $shouldReset,
            buildParams: $buildParams
        );
    }

    /**
     * Execute an action handler within the managed Screen event lifecycle.
     *
     * @param  string  $method  name of the action handler method (e.g., 'onSave', 'onResetScreen')
     * @param  array<string, mixed>  $parameters  Parameters passed to the action handler
     * @param  array<string, mixed>  $incomingStorage  Storage data from frontend
     * @param  array<string, mixed>  $queryParams  Query parameters from frontend
     * @param  int|string|null  $parent  Target parent container
     * @param  int|null  $triggerComponentId  ID of the component that triggered the event
     */
    private ?int $currentTriggerComponentId = null;

    protected function getCurrentTriggerComponentId(): ?int
    {
        return $this->currentTriggerComponentId;
    }

    /**
     * Execute an action handler within the managed Screen event lifecycle.
     *
     * @param  string  $method  name of the action handler method (e.g., 'onSave', 'onResetScreen')
     * @param  array<string, mixed>  $parameters  Parameters passed to the action handler
     * @param  array<string, mixed>  $incomingStorage  Storage data from frontend
     * @param  array<string, mixed>  $queryParams  Query parameters from frontend
     * @param  int|string|null  $parent  Target parent container
     * @param  int|null  $triggerComponentId  ID of the component that triggered the event
     */
    public function handleAction(
        string $method,
        array $parameters = [],
        array $incomingStorage = [],
        array $queryParams = [],
        int|string|null $parent = null,
        ?int $triggerComponentId = null
    ): void {
        $previousTriggerId = $this->currentTriggerComponentId;
        $this->currentTriggerComponentId = $triggerComponentId;

        try {
            static::getLifecycleOrchestrator()->handleAction(
                screen: $this,
                method: $method,
                parameters: $parameters,
                incomingStorage: $incomingStorage,
                queryParams: $queryParams,
                parent: $parent,
                triggerComponentId: $triggerComponentId
            );
        } finally {
            $this->currentTriggerComponentId = $previousTriggerId;
        }
    }

    /**
     * Dispatch a query on the screen within the read-only lifecycle.
     *
     * @param  string  $method  Method name (typically starting with 'get')
     * @param  array<string, mixed>  $parameters  Parameters passed to the query handler
     * @param  array<string, mixed>  $incomingStorage  Storage data from frontend
     * @param  array<string, mixed>  $queryParams  Query parameters from frontend
     * @param  int|string|null  $parent  Target parent container
     * @param  int|null  $triggerComponentId  ID of the component that triggered the query
     */
    public function handleQuery(
        string $method,
        array $parameters = [],
        array $incomingStorage = [],
        array $queryParams = [],
        int|string|null $parent = null,
        ?int $triggerComponentId = null
    ): mixed {
        return static::getLifecycleOrchestrator()->handleQuery(
            screen: $this,
            method: $method,
            parameters: $parameters,
            incomingStorage: $incomingStorage,
            queryParams: $queryParams,
            parent: $parent,
            triggerComponentId: $triggerComponentId
        );
    }

    /**
     * Dispatch an action on the screen by action name (e.g. 'submit_login') or method name (e.g. 'onSubmitLogin').
     *
     * @param  string  $action  Action name in snake_case or method name in onPascalCase
     * @param  array<string, mixed>  $parameters  Parameters passed to the action handler
     * @param  array<string, mixed>  $incomingStorage  Storage data from frontend
     * @param  array<string, mixed>  $queryParams  Query parameters from frontend
     * @param  int|string|null  $parent  Target parent container
     * @param  int|null  $triggerComponentId  ID of the component that triggered the event
     */
    public function callAction(
        string $action,
        array $parameters = [],
        array $incomingStorage = [],
        array $queryParams = [],
        int|string|null $parent = null,
        ?int $triggerComponentId = null
    ): static {
        try {
            $method = $this->resolveActionMethod($action);
        } catch (\BadMethodCallException $exception) {
            if (! static::getLifecycleOrchestrator()->supportsComponentHandler($this, $triggerComponentId, $action)) {
                throw $exception;
            }

            $method = $action;
        }

        $this->handleAction(
            method: $method,
            parameters: $parameters,
            incomingStorage: $incomingStorage,
            queryParams: $queryParams,
            parent: $parent,
            triggerComponentId: $triggerComponentId
        );

        return $this;
    }

    /**
     * Convert an action name or event name to an onPascalCase method name.
     *
     * Handles:
     * - snake_case (e.g. 'submit_form' -> 'onSubmitForm')
     * - snake_case with 'on_' prefix (e.g. 'on_plain_saved' -> 'onPlainSaved')
     * - kebab-case (e.g. 'open-dialog' -> 'onOpenDialog')
     * - onPascalCase (e.g. 'onSubmitForm' -> 'onSubmitForm')
     * - camelCase (e.g. 'submitForm' -> 'onSubmitForm')
     */
    public static function actionToMethodName(string $action): string
    {
        if (str_starts_with($action, 'on_') || str_starts_with($action, 'on-')) {
            $action = substr($action, 3);
        }

        if (preg_match('/^on[A-Z]/', $action)) {
            return $action;
        }

        return 'on'.Str::studly($action);
    }

    /**
     * Resolve an action name (e.g. 'submit_login') or method name (e.g. 'onSubmitLogin') to a callable method on this screen.
     */
    public function resolveActionMethod(string $action): string
    {
        if (method_exists($this, $action)) {
            return $action;
        }

        $studlyAction = static::actionToMethodName($action);
        if (method_exists($this, $studlyAction)) {
            return $studlyAction;
        }

        $legacyAction = 'on'.Str::studly($action);
        if (method_exists($this, $legacyAction)) {
            return $legacyAction;
        }

        throw new \BadMethodCallException(
            "Action [{$action}] (or method [{$studlyAction}]) does not exist on screen [".static::class.'].'
        );
    }

    /**
     * Dynamically dispatch action handler methods on the screen.
     * E.g. $screen->submit_login($params) or $screen->onSave($params).
     *
     * @param  array<int, mixed>  $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        if ($name === 'postLoadUI') {
            if (method_exists($this, 'updateUI')) {
                $this->{'updateUI'}(...$arguments);
            }

            return null;
        }

        if ($name === 'updateUI') {
            if (method_exists($this, 'postLoadUI')) {
                $this->{'postLoadUI'}(...$arguments);
            }

            return null;
        }

        if (in_array($name, ['buildBaseUI', 'startingUI'], true)) {
            return null;
        }

        $candidateMethod = method_exists($this, $name) ? $name : static::actionToMethodName($name);
        if (! method_exists($this, $candidateMethod)) {
            $candidateMethod = 'on'.Str::studly($name);
        }

        if (method_exists($this, $candidateMethod)) {
            /** @var array<string, mixed> $parameters */
            $parameters = isset($arguments[0]) && is_array($arguments[0]) ? $arguments[0] : [];
            /** @var array<string, mixed> $incomingStorage */
            $incomingStorage = isset($arguments[1]) && is_array($arguments[1]) ? $arguments[1] : [];
            /** @var array<string, mixed> $queryParams */
            $queryParams = isset($arguments[2]) && is_array($arguments[2]) ? $arguments[2] : [];

            return $this->callAction(
                action: $candidateMethod,
                parameters: $parameters,
                incomingStorage: $incomingStorage,
                queryParams: $queryParams
            );
        }

        throw new \BadMethodCallException("Method [{$name}] does not exist on screen [".static::class.'].');
    }

    /**
     * Initialize event context
     *
     * Called by UIEventController before invoking event handler.
     *
     * @param  array<string, mixed>  $incomingStorage  Storage data from frontend (decrypted)
     * @param  array<string, mixed>  $queryParams  Query parameters from frontend
     * @param  int|string|null  $parent  The parent screen/container ID (used for nested screens)
     * @param  array<string, mixed>  $eventParameters  Parameters sent with the UI event
     * @param  int|null  $triggerComponentId  ID of the component that triggered the event
     * @param  array<int|string, mixed>  $buildParams  Parameters passed to buildBaseUI if regenerating cache
     */
    public function initializeEventContext(
        array $incomingStorage = [],
        array $queryParams = [],
        int|string|null $parent = null,
        array $eventParameters = [],
        ?int $triggerComponentId = null,
        array $buildParams = []
    ): void {
        static::getLifecycleOrchestrator()->initializeEventContext(
            screen: $this,
            incomingStorage: $incomingStorage,
            queryParams: $queryParams,
            parent: $parent,
            eventParameters: $eventParameters,
            triggerComponentId: $triggerComponentId,
            buildParams: $buildParams
        );
    }

    /**
     * Finalize event context
     *
     * Called by UIEventController after event handler completes.
     *
     * @param  array<int|string, mixed>  $params
     */
    public function finalizeEventContext(bool $reload = false, array $params = []): void
    {
        static::getLifecycleOrchestrator()->finalizeEventContext(
            screen: $this,
            reload: $reload,
            params: $params
        );
    }

    /**
     * Build and attach a nested screen inside a parent container.
     *
     * @param  class-string<Screen>  $class
     * @param  array<int|string, mixed>  $params
     * @param  int|string|null  $slot  Optional target layout slot name or 1-based position
     */
    public static function embedInto(
        string $class,
        Container $parent,
        array $params = [],
        int|string|null $slot = null
    ): void {
        static::getLifecycleOrchestrator()->embedInto($class, $parent, $params, $slot);
    }

    /**
     * Store UI state in cache.
     *
     * @param  Container  $container  UI container to store
     */
    protected function cacheScreenSnapshot(Container $container): void
    {
        static::getLifecycleOrchestrator()->cacheScreenSnapshot($this, $container);
    }

    /**
     * Get stored user Interface state, regenerate if missing.
     *
     * @param  mixed  ...$params  Optional parameters passed to buildBaseUI
     * @return array<int|string, array<string, mixed>> user Interface structure in JSON format
     */
    protected function getCachedScreenSnapshot(...$params): array
    {
        return static::getLifecycleOrchestrator()->getCachedScreenSnapshot($this, ...$params);
    }

    /**
     * Reconstruct the current screen component tree from cache.
     *
     * @param  mixed  ...$params  Optional parameters passed to buildBaseUI if regenerating cache
     */
    protected function reconstructScreenTreeFromCache(...$params): Container
    {
        return static::getLifecycleOrchestrator()->reconstructScreenTree($this, ...$params);
    }

    /**
     * Build diff response in indexed format.
     *
     * @return array<int|string, array<string, mixed>> Indexed diff response
     */
    protected function buildDiffResponse(bool $reload = false): array
    {
        return static::getLifecycleOrchestrator()->buildDiffResponse($this, $reload);
    }

    // Navigation and slot routing methods are provided by HandlesNavigation trait.

    /**
     * Clear the cached screen snapshot.
     */
    public function clearCachedScreenSnapshot(): bool
    {
        return static::getLifecycleOrchestrator()->clearCachedScreenSnapshot($this);
    }

    /**
     * Allow child classes to react when the screen is reset.
     */
    public function onResetScreen(): void
    {
        $this->clearCachedScreenSnapshot();
    }

    /**
     * Get the component ID of the current screen root container.
     *
     * Used for modal callbacks to route events back to this screen.
     *
     * @return int Screen component ID
     */
    protected function getScreenComponentId(): int
    {
        if (isset($this->container)) {
            return $this->container->getId();
        }

        $ui = $this->getCachedScreenSnapshot();

        // Find the first container (main container that represents the screen)
        foreach ($ui as $id => $component) {
            if ($component['type'] === 'container') {
                return (int) $id;
            }
        }

        // Fallback: generate deterministic ID from screen class name
        return UIIdGenerator::generateFromName(
            $this->getContextIdentifier(),
            'screen_root'
        );
    }

    /**
     * @deprecated Use cacheScreenSnapshot() instead.
     */
    protected function storeUI(Container $ui): void
    {
        $this->cacheScreenSnapshot($ui);
    }

    /**
     * @deprecated Use getScreenComponentId() instead.
     */
    protected function getServiceComponentId(): int
    {
        return $this->getScreenComponentId();
    }

    // Modal events, toasts, redirects, and client meta-actions are provided by HandlesModals and HandlesNavigation traits.

    /**
     * Find a component by ID and return it only if it matches the expected class.
     *
     * @template T of UIElement
     *
     * @param  class-string<T>  $expectedClass
     * @return T|null
     */
    protected function findComponentAs(Container $container, int|string|null $id, string $expectedClass): ?UIElement
    {
        if ($id === null || $id === '') {
            return null;
        }

        $component = $container->findById((int) $id);

        return $component instanceof $expectedClass ? $component : null;
    }

    /**
     * Find a component in the root service container and return it as the expected class.
     *
     * @template T of UIElement
     *
     * @param  class-string<T>  $expectedClass
     * @return T|null
     */
    protected function findRootComponentAs(int|string|null $id, string $expectedClass): ?UIElement
    {
        if (! isset($this->container)) {
            return null;
        }

        return $this->findComponentAs($this->container, $id, $expectedClass);
    }

    /**
     * Find a UIElement in this screen's container tree by its component name.
     */
    protected function ui(string $name): ?UIElement
    {
        $container = $this->getContainer();
        if ($container === null) {
            return null;
        }

        return $this->findElementByNameRecursive($container, $name);
    }

    /**
     * Find a Timer component in this screen's container tree by name (or the sole Timer if $name is null).
     */
    protected function timer(?string $name = null): ?Timer
    {
        $container = $this->getContainer();
        if ($container === null) {
            return null;
        }

        if ($name !== null) {
            $element = $this->findElementByNameRecursive($container, $name);

            return $element instanceof Timer ? $element : null;
        }

        $timers = $this->collectTimersRecursive($container);

        return count($timers) === 1 ? $timers[0] : null;
    }

    /**
     * Start a Timer component in this screen by name (or the sole Timer if $name is null).
     */
    protected function startTimer(?string $name = null): bool
    {
        $timer = $this->timer($name);
        if ($timer === null) {
            return false;
        }

        $timer->start();

        return true;
    }

    /**
     * Stop a Timer component in this screen by name (or the sole Timer if $name is null).
     */
    protected function stopTimer(?string $name = null): bool
    {
        $timer = $this->timer($name);
        if ($timer === null) {
            return false;
        }

        $timer->stop();

        return true;
    }

    /**
     * Determine whether rendered data has changed relative to the cached screen fingerprint.
     *
     * Updates the cached fingerprint and returns true when the value differs, or returns
     * false so handlers can exit early with zero UI diff.
     */
    protected function hasDataChanged(string $fingerprint): bool
    {
        if ($this->state_data_fingerprint === $fingerprint) {
            return false;
        }

        $this->state_data_fingerprint = $fingerprint;

        return true;
    }

    /**
     * Reset the cached data fingerprint so the next refresh treats data as changed.
     */
    protected function resetDataFingerprint(): void
    {
        $this->state_data_fingerprint = null;
    }

    /**
     * Derive a canonical dot-separated domain topic from a Service class name.
     *
     * Examples:
     * - `App\Services\Catalog\ProductService` -> `catalog.product`
     * - `Idei\Usim\Services\Admin\UserMasterDetailService` -> `admin.user_master_detail`
     */
    public static function resolveServiceTopic(string $serviceFqcn): string
    {
        $normalized = ltrim(trim($serviceFqcn), '\\');

        foreach (['App\\Services\\', 'Idei\\Usim\\Services\\'] as $prefix) {
            if (str_starts_with($normalized, $prefix)) {
                $normalized = substr($normalized, strlen($prefix));
                break;
            }
        }

        if (str_ends_with($normalized, 'Service') && strlen($normalized) > strlen('Service')) {
            $normalized = substr($normalized, 0, -strlen('Service'));
        }

        $segments = array_values(array_filter(explode('\\', $normalized), static fn (string $s): bool => trim($s) !== ''));
        $snakeSegments = array_values(array_filter(
            array_map(static fn (string $seg): string => Str::snake(trim($seg)), $segments),
            static fn (string $s): bool => $s !== '',
        ));

        return $snakeSegments !== [] ? implode('.', $snakeSegments) : 'default';
    }

    /**
     * Domain topics this screen subscribes to programmatically (in addition to `refresh.topics` in YAML).
     *
     * @return list<string>
     */
    protected function subscribedTopics(): array
    {
        return [];
    }

    /**
     * Collect all unique domain topics declared via `subscribedTopics()` and mounted `Timer` components.
     *
     * @return list<string>
     */
    public function getDeclaredTopics(): array
    {
        $candidates = $this->subscribedTopics();
        if (method_exists($this, 'trackedJobTopics')) {
            $jobTopics = $this->trackedJobTopics();
            if (is_array($jobTopics)) {
                foreach ($jobTopics as $topic) {
                    $candidates[] = $topic;
                }
            }
        }
        $container = $this->getContainer();

        if ($container !== null) {
            foreach ($this->collectTimersRecursive($container) as $timer) {
                $timerTopics = $timer->get('topics', []);
                if (is_array($timerTopics)) {
                    foreach ($timerTopics as $topic) {
                        $candidates[] = $topic;
                    }
                }
            }
        }

        $topics = [];
        foreach ($candidates as $candidate) {
            if (is_string($candidate)) {
                $trimmed = trim($candidate);
                if ($trimmed !== '' && ! in_array($trimmed, $topics, true)) {
                    $topics[] = $trimmed;
                }
            }
        }

        return $topics;
    }

    /**
     * Notify same-tab screens, sibling browser tabs, and (when enabled) remote broadcast listeners
     * that a domain topic has changed.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function notifyTopicChanged(string $topic, array $payload = []): void
    {
        $normalized = trim($topic);
        if ($normalized === '') {
            return;
        }

        event(new UsimEvent('topic_changed', array_merge($payload, [
            'topic' => $normalized,
            'source_screen' => $this->getContextIdentifier(),
        ])));

        $this->uiChanges()->addBroadcastTopic($normalized);

        if ((bool) config('usim.broadcasting.enabled', false)) {
            $rawVersion = $payload['version'] ?? null;
            $version = is_scalar($rawVersion) ? (string) $rawVersion : null;

            try {
                broadcast(new UsimTopicChanged($normalized, $version))->toOthers();
            } catch (Throwable $exception) {
                Log::warning('USIM topic broadcast failed; degrading gracefully to local/focus/polling refresh.', [
                    'topic' => $normalized,
                    'screen' => static::class,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }

    /**
     * React to an intra-client `topic_changed` UsimEvent if this screen subscribes to the topic.
     *
     * @param  array<string, mixed>  $params
     */
    public function onTopicChanged(array $params = []): void
    {
        if (($params['source_screen'] ?? null) === $this->getContextIdentifier()) {
            return;
        }

        $rawTopic = $params['topic'] ?? null;
        $topic = is_string($rawTopic) ? trim($rawTopic) : '';
        if ($topic === '' || ! in_array($topic, $this->getDeclaredTopics(), true)) {
            return;
        }

        $targetAction = $this->resolveTopicTargetAction($topic);

        try {
            $method = $this->resolveActionMethod($targetAction);
        } catch (\BadMethodCallException) {
            return;
        }

        $effectiveParams = array_merge($params, ['source' => 'event']);
        $reflectionMethod = new \ReflectionMethod($this, $method);
        if ($reflectionMethod->getNumberOfParameters() === 0) {
            $reflectionMethod->invoke($this);

            return;
        }

        /** @var MethodParameterResolver $resolver */
        $resolver = app(MethodParameterResolver::class);
        $arguments = $resolver->resolve(
            reflectionMethod: $reflectionMethod,
            screen: $this,
            parameters: $effectiveParams,
            queryParams: static::getCurrentQueryParams(),
            incomingStorage: static::getCurrentIncomingStorage(),
        );

        $reflectionMethod->invokeArgs($this, $arguments);
    }

    private function resolveTopicTargetAction(string $topic): string
    {
        $container = $this->getContainer();
        if ($container !== null) {
            foreach ($this->collectTimersRecursive($container) as $timer) {
                $timerTopics = $timer->get('topics', []);
                if (! is_array($timerTopics)) {
                    continue;
                }

                $normalizedTimerTopics = array_values(array_filter(
                    array_map(static fn (mixed $t): string => is_string($t) ? trim($t) : '', $timerTopics),
                    static fn (string $t): bool => $t !== '',
                ));

                if (in_array($topic, $normalizedTimerTopics, true)) {
                    $action = $timer->get('action');
                    if (is_string($action) && trim($action) !== '') {
                        return trim($action);
                    }
                }
            }
        }

        return 'refresh';
    }

    private function findElementByNameRecursive(Container $container, string $name): ?UIElement
    {
        if ($container->getName() === $name) {
            return $container;
        }

        foreach ($container->getChildren() as $child) {
            if ($child->getName() === $name) {
                return $child;
            }

            if ($child instanceof Container) {
                $found = $this->findElementByNameRecursive($child, $name);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * @return list<Timer>
     */
    private function collectTimersRecursive(Container $container): array
    {
        $timers = [];

        foreach ($container->getChildren() as $child) {
            if ($child instanceof Timer) {
                $timers[] = $child;
            } elseif ($child instanceof Container) {
                $timers = array_merge($timers, $this->collectTimersRecursive($child));
            }
        }

        return $timers;
    }

    /**
     * Get agent context for this screen.
     *
     * Optional method that can be overridden to provide metadata describing
     * what this screen does, what inputs it expects, and what outputs it may produce.
     *
     * Used by headless/AI clients to understand screen semantics without UI rendering.
     *
     * Default implementation returns an empty array (no agent context).
     * Override this method in child classes to provide semantic information.
     *
     * Example:
     * ```php
     * public function getAgentContext(): array
     * {
     *     return [
     *         'purpose' => 'User authentication',
     *         'inputs' => ['email', 'password'],
     *         'outputs' => ['redirect', 'toast', 'abort'],
     *         'constraints' => 'Email must be valid format. Password 8+ chars.'
     *     ];
     * }
     * ```
     *
     * @return array<string, mixed> Empty array by default. Override to provide agent context metadata.
     */
    public function getAgentContext(): array
    {
        return [];
    }
}
