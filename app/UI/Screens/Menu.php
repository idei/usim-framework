<?php

namespace App\UI\Screens;

use App\Models\User;
use App\UI\Navigation\Menus\MainMenu;
use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\MenuDropdown;
use Idei\Usim\Contracts\AuthSessionServiceInterface;
use Idei\Usim\Contracts\Repositories\LanguageRepositoryInterface;
use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\Enums\AlignItems;
use Idei\Usim\Enums\DialogType;
use Idei\Usim\Enums\JustifyContent;
use Idei\Usim\Enums\LayoutType;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Modals\ConfirmDialog;
use Idei\Usim\Navigation\MenuBuilder;
use Idei\Usim\Screen;
use Idei\Usim\Screens\Auth\Login;
use Idei\Usim\Screens\Auth\Profile;
use Idei\Usim\Screens\Auth\Register;
use Idei\Usim\Services\Units\UnitSwitchCoordinator;
use Idei\Usim\Support\ScreenRootRegistry;
use Idei\Usim\Support\UIStateManager;
use Idei\Usim\Support\UsimConfig;
use Idei\Usim\UI;
use Idei\Usim\Upload\UploadService;
use Idei\Usim\ValueObjects\Size;
use Idei\Usim\ValueObjects\Spacing;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * Menu Service
 *
 * Builds the top navigation bar for USIM application screens.
 */
class Menu extends Screen
{
    public static Visibility $visibility = Visibility::PUBLIC;

    public static ?string $layout = null;

    public function __construct(
        protected AuthSessionServiceInterface $authSessionService,
        protected UnitContextResolverInterface $unitContextResolver
    ) {}

    protected MenuDropdown $main_menu;

    protected MenuDropdown $user_menu;

    protected MenuDropdown $lang_menu;

    protected ?MenuDropdown $unit_menu = null;

    protected Button $theme_toggle;

    protected Button $btn_login;

    protected Button $btn_register;

    protected ?Button $btn_reset = null;

    // The first value is the default aspect ratio, the other values are the available options for the user to choose from.
    /** @var array<int, string> */
    protected array $store_aspect_ratio = ['16_9', '9_16'];

    protected string $store_theme = 'dark';

    protected string $store_lang = '';

    protected string $store_token = '';

    protected function buildBaseUI(Container $container, ...$params): void
    {
        if ($this->parent === null || $this->parent === 'main') {
            $container->parent('menu');
        }

        $container
            ->card()
            ->layout(LayoutType::HORIZONTAL)
            ->justifyContent(JustifyContent::SPACE_BETWEEN)
            ->alignItems(AlignItems::CENTER)
            ->padding(Spacing::px(5))
            ->marginBottom(Spacing::px(0));

        $this->main_menu = $this->buildLeftMenu();
        $this->user_menu = $this->buildUserMenu();

        if (empty($this->store_lang)) {
            $this->store_lang = $this->normalizeLocale(app()->getLocale() ?: config('usim.i18n.fallback_locale', 'en'));
        }
        $this->lang_menu = $this->buildLangMenu();

        $this->theme_toggle = UI::button('theme_toggle')
            ->action('toggleTheme')
            ->plain();

        $this->btn_login = UI::button('btn_login')
            ->style('secondary')
            ->size('small');

        $this->btn_register = UI::button('btn_register')
            ->style('primary')
            ->size('small');

        $units = $this->availableUnitsCollection();
        $this->unit_menu = $this->buildUnitMenu($units);

        $rightSection = UI::container('menu_right_section')
            ->plain()
            ->layout(LayoutType::HORIZONTAL)
            ->justifyContent(JustifyContent::END)
            ->alignItems(AlignItems::CENTER)
            ->gap(Spacing::px(12))
            ->padding(Spacing::px(0))
            ->marginBottom(Spacing::px(0))
            ->marginLeft(Spacing::auto());

        $rightSection->add($this->theme_toggle);
        $rightSection->add($this->unit_menu);
        $rightSection->add($this->lang_menu);
        $rightSection->add($this->btn_login);
        $rightSection->add($this->btn_register);
        $rightSection->add($this->user_menu);

        if (UsimConfig::shouldShowResetButton()) {
            $resetBtn = UI::button('btn_reset')
                ->label('R')
                ->style('danger')
                ->size('xs')
                ->tooltip('Reset UI state')
                ->customClass('usim-statusbar-reset-btn')
                ->action('reset_app');
            $this->btn_reset = $resetBtn;
            $rightSection->add($resetBtn);
        }

        $container->add($this->main_menu);
        $container->add($rightSection);
        $this->updateThemeButton();
        $this->syncAuthControls();
    }

    private function updateThemeButton(): void
    {
        $icon = $this->store_theme === 'light' ? 'theme-icon-light' : 'theme-icon-dark';
        $this->theme_toggle->icon("/vendor/idei/usim/images/$icon.svg");
        $this->theme_toggle->size('large');
        $this->theme_toggle->tooltip(t('screens.menu.theme_switch_to', ['theme' => $this->store_theme === 'light' ? 'dark' : 'light']));
    }

    /**
     * Toggles the application theme between light and dark modes.
     *
     * @param  array<string, mixed>  $params
     */
    public function onToggleTheme(array $params): void
    {
        $this->store_theme = $this->store_theme === 'light' ? 'dark' : 'light';
        $this->updateThemeButton();
        event(new UsimEvent('theme_changed', ['theme' => $this->store_theme]));
        $this->changeTheme($this->store_theme);
    }

    /**
     * Changes the application language.
     *
     * @param  array<string, mixed>  $params
     */
    public function onChangeLang(array $params): void
    {
        $lang = $this->stringParamOrDefault($params, 'lang', '');
        if (empty($this->store_lang)) {
            $this->store_lang = $this->normalizeLocale(app()->getLocale() ?: config('usim.i18n.fallback_locale', 'en'));
        }
        if (empty($lang) || $lang === $this->store_lang) {
            return;
        }

        $this->store_lang = $lang;
        $this->changeLanguage($lang);
        $this->updateLangMenu();

        $this->redirect($this->buildCurrentRedirectUrl());
    }

    private function buildLangMenu(): MenuDropdown
    {
        $lang_menu = UI::menuDropdown('lang_menu')
            ->trigger(strtoupper($this->store_lang))
            ->position('bottom-right')
            ->width(Size::px(160));

        $this->populateLangMenu($lang_menu);

        return $lang_menu;
    }

    private function populateLangMenu(MenuDropdown $menu): void
    {
        $menu->clearItems();
        /** @var LanguageRepositoryInterface $repository */
        $repository = app(LanguageRepositoryInterface::class);
        $languages = $repository->all(activeOnly: true);

        foreach ($languages as $lang) {
            $label = $lang->displayLabel();
            if ($lang->code === $this->store_lang) {
                $label = "✓ {$label}";
            }
            $menu->item($label, 'changeLang', ['lang' => $lang->code]);
        }
    }

    private function updateLangMenu(): void
    {
        if (empty($this->store_lang)) {
            $this->store_lang = $this->normalizeLocale(app()->getLocale() ?: config('usim.i18n.fallback_locale', 'en'));
        }

        $this->lang_menu->trigger(strtoupper($this->store_lang));
        $this->populateLangMenu($this->lang_menu);
    }

    /**
     * Changes the application unit.
     *
     * @param  array<string, mixed>  $params
     */
    public function onChangeUnit(array $params): void
    {
        $unitSlug = $this->stringParamOrDefault($params, 'unit', '');
        $unitId = is_numeric($params['unit_id'] ?? null) ? (int) $params['unit_id'] : 0;

        if (empty($unitSlug) && $unitId <= 0) {
            return;
        }

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user instanceof User) {
            return;
        }

        $units = $this->availableUnitsCollection();
        /** @var UnitRecord|null $unit */
        $unit = $unitId > 0
            ? $units->firstWhere('id', $unitId)
            : $units->firstWhere('slug', $unitSlug);

        $currentSlug = UIStateManager::getActiveUnit();
        if ($unit === null || $unit->slug === $currentSlug) {
            return;
        }

        UIStateManager::setActiveUnit($unit->slug);

        setPermissionsTeamId($unit->id ?? $unit->slug);

        event(new UsimEvent('unit_changed', [
            'unit_id' => $unit->id,
            'unit_slug' => $unit->slug,
            'user_id' => $user->id,
        ]));

        $this->updateUnitMenu();

        $this->toast(t(
            'screens.menu.unit_changed',
            ['unit' => $this->getUnitDisplayName($unit)]
        ), 'success');

        if (UnitSwitchCoordinator::shouldStayOnCurrentScreen($unit->slug)) {
            return;
        }

        $homeScreen = $this->authSessionService->resolveHomeScreen($user, $unit->slug);
        if ($homeScreen) {
            $this->showInto($homeScreen);
        }
    }

    /**
     * @return Collection<int, UnitRecord>
     */
    private function availableUnitsCollection(): Collection
    {
        if (! Auth::check()) {
            return collect();
        }

        return collect($this->unitContextResolver->availableOperationalUnits(Auth::user()));
    }

    /**
     * @param  Collection<int, UnitRecord>  $units
     */
    private function buildUnitMenu(Collection $units): MenuDropdown
    {
        $unit_menu = UI::menuDropdown('unit_menu')
            ->position('bottom-right')
            ->width(Size::px(200));

        $this->populateUnitMenu($unit_menu, $units);

        return $unit_menu;
    }

    /**
     * @param  Collection<int, UnitRecord>  $units
     */
    private function populateUnitMenu(MenuDropdown $menu, Collection $units): void
    {
        $menu->clearItems();

        if ($units->isEmpty()) {
            $menu->visible(false);

            return;
        }

        $this->initStoreUnit($units);
        $menu->visible(true);

        $activeSlug = UIStateManager::getActiveUnit();
        $activeUnit = ($activeSlug !== null ? $units->firstWhere('slug', $activeSlug) : null) ?? $units->first();
        if ($activeUnit instanceof UnitRecord) {
            $menu->trigger('🏢 '.$this->getUnitDisplayName($activeUnit));
        }

        foreach ($units as $unit) {
            $label = $this->getUnitDisplayName($unit);
            if ($activeSlug !== null && $unit->slug === $activeSlug) {
                $label = "✓ $label";
            }
            $menu->item($label, 'changeUnit', ['unit' => $unit->slug, 'unit_id' => $unit->id]);
        }
    }

    /**
     * @param  Collection<int, UnitRecord>  $units
     */
    private function initStoreUnit(Collection $units): void
    {
        if ($units->isEmpty()) {
            UIStateManager::setActiveUnit(null);

            return;
        }

        $cachedUnit = UIStateManager::getActiveUnit();
        if ($cachedUnit !== null && $units->contains('slug', $cachedUnit)) {
            $unit = $units->firstWhere('slug', $cachedUnit);
            if ($unit instanceof UnitRecord) {
                setPermissionsTeamId($unit->id ?? $unit->slug);
            }

            return;
        }

        if (function_exists('getPermissionsTeamId')) {
            $teamId = getPermissionsTeamId();
            if ($teamId && $units->contains('id', (int) $teamId)) {
                $unit = $units->firstWhere('id', (int) $teamId);
                if ($unit instanceof UnitRecord) {
                    UIStateManager::setActiveUnit($unit->slug);

                    return;
                }
            }
        }

        $first = $units->first();
        UIStateManager::setActiveUnit($first->slug);
        setPermissionsTeamId($first->id ?? $first->slug);
    }

    private function updateUnitMenu(): void
    {
        if ($this->unit_menu === null) {
            return;
        }

        if (! Auth::check()) {
            $this->unit_menu->clearItems();
            $this->unit_menu->visible(false);

            return;
        }

        $this->populateUnitMenu($this->unit_menu, $this->availableUnitsCollection());
    }

    private function getUnitDisplayName(UnitRecord $unit): string
    {
        return $unit->resolvedDisplayName();
    }

    protected function postLoadUI(): void
    {
        $this->updateThemeButton();
        $this->updateLangMenu();

        if (Auth::check()) {
            $user = Auth::user();
            if ($user instanceof User) {
                $this->updateUserMenuTrigger($user);
            } else {
                $this->user_menu->trigger('⚙️');
            }
        } else {
            $this->user_menu->trigger('⚙️');
        }
        $this->updateUnitMenu();
        $this->populateMainMenu($this->main_menu);
        $this->populateUserMenu($this->user_menu);
        $this->syncAuthControls();
    }

    private function syncAuthControls(?bool $isAuthenticated = null): void
    {
        $authenticated = $isAuthenticated ?? Auth::check();
        $loginClass = ScreenRootRegistry::resolveScreenClass('auth/login') ?? Login::class;
        $registerClass = ScreenRootRegistry::resolveScreenClass('auth/register') ?? Register::class;

        $this->btn_login
            ->label($loginClass::getMenuLabel())
            ->action('showScreen', ['screen' => $loginClass, 'modal' => true])
            ->visible(! $authenticated);

        $this->btn_register
            ->label($registerClass::getMenuLabel())
            ->action('showScreen', ['screen' => $registerClass, 'modal' => true])
            ->visible(! $authenticated);

        $this->user_menu->visible($authenticated);
    }

    private function updateUserMenuTrigger(User $user): void
    {
        if ($user->profile_image) {
            $imageUrl = UploadService::fileUrl("uploads/images/$user->profile_image");
            $this->user_menu->triggerImage(
                imageUrl: $imageUrl,
                alt: $user->name,
                label: $user->name
            );
        } else {
            $this->user_menu->trigger("👤 $user->name");
        }
    }

    private function buildLeftMenu(): MenuDropdown
    {
        $builder = MenuBuilder::make('main_menu')
            ->trigger()
            ->position('bottom-left')
            ->width(Size::px(200))
            ->provider(MainMenu::class);

        return $builder->render('main_menu');
    }

    private function populateMainMenu(MenuDropdown $menu): void
    {
        $builder = MenuBuilder::make('main_menu')
            ->trigger()
            ->position('bottom-left')
            ->width(Size::px(200))
            ->provider(MainMenu::class);

        $builder->populate($menu);
    }

    private function buildUserMenu(): MenuDropdown
    {
        $builder = $this->getUserMenuBuilder();
        $menu = $builder->render('user_menu');
        $menu->trigger('⚙️');

        return $menu;
    }

    private function populateUserMenu(MenuDropdown $menu): void
    {
        $builder = $this->getUserMenuBuilder();
        $builder->populate($menu);
    }

    private function getUserMenuBuilder(): MenuBuilder
    {
        $builder = MenuBuilder::make('user_menu')
            ->position('bottom-right')
            ->width(Size::px(180));

        $profileClass = ScreenRootRegistry::resolveScreenClass('auth/profile') ?? Profile::class;
        $builder->screenShow($profileClass, modal: true, when: Auth::check());

        $builder->action(
            t('screens.menu.items.logout'),
            'confirm_logout',
            [],
            '🚪',
            when: Auth::check()
        );

        return $builder;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onShowScreen(array $params): void
    {
        /** @var class-string<Screen>|string|null $screen */
        $screen = $params['screen'] ?? null;
        $modal = $params['modal'] ?? false;

        if ($screen !== null && is_subclass_of($screen, Screen::class)) {
            /** @var string|null $slot */
            $slot = isset($params['slot']) && \is_string($params['slot']) ? $params['slot'] : null;

            if ($modal) {
                $this->openModal($screen);

                return;
            }

            $this->showInto($screen, slot: $slot, updateBrowserUrl: true);
        }
    }

    /**
     * Handles the event when a user logs in, updating the menu accordingly.
     *
     * @param  array<string, mixed>  $params
     */
    public function onLoggedUser(array $params): void
    {
        /** @var User|null $user */
        $user = $params['user'] ?? null;
        $unitValue = $params['unit'] ?? '';
        $homeScreen = $params['home_screen'] ?? null;
        $token = $params['token'] ?? null;

        if (\is_string($token) && $token !== '') {
            $this->store_token = $token;
        }

        if (\is_string($unitValue) && $unitValue !== '') {
            UIStateManager::setActiveUnit($unitValue);
        }

        if ($user instanceof User) {
            $this->updateUserMenuTrigger($user);
        }

        $this->populateUserMenu($this->user_menu);
        $this->syncAuthControls(isAuthenticated: true);
        $this->populateMainMenu($this->main_menu);
        $this->updateUnitMenu();

        if (\is_string($homeScreen) && $homeScreen !== '') {
            $this->showInto($homeScreen, force: true, updateBrowserUrl: true);
        }
    }

    /**
     * Handles the event when a user updates their profile, refreshing the menu to reflect any changes.
     *
     * @param  array<string, mixed>  $params
     */
    public function onUpdatedProfile(array $params): void
    {
        $user = $params['user'] ?? null;
        if ($user instanceof User) {
            $this->updateUserMenuTrigger($user);
        }
    }

    /**
     * Handles the event when a user logs out, resetting the menu to its default state.
     *
     * @param  array<string, mixed>  $params
     */
    public function onConfirmLogout(array $params): void
    {
        if (UIStateManager::getClientActiveModal() !== null) {
            $this->closeModal();
        }

        $homeScreen = $this->authSessionService->logout();

        $this->toast(t('screens.menu.logout_success'), 'success');
        $this->resetToGuestState($homeScreen);
    }

    /**
     * Handles domain event when a user logs out.
     *
     * @param  array<string, mixed>  $params
     */
    public function onUserLoggedOut(array $params): void
    {
        if ($this->store_token === '' && ! Auth::check()) {
            return;
        }

        /** @var class-string<Screen>|string|null $homeScreen */
        $homeScreen = $params['home_screen'] ?? Home::class;
        $targetClass = \is_string($homeScreen) && class_exists($homeScreen) && is_subclass_of($homeScreen, Screen::class)
            ? $homeScreen
            : Home::class;

        $this->resetToGuestState($targetClass);
    }

    private function resetToGuestState(string $homeScreen): void
    {
        $this->store_token = '';
        if ($this->unit_menu !== null) {
            $this->unit_menu->trigger('🏢');
            $this->unit_menu->clearItems();
            $this->unit_menu->visible(false);
        }

        $this->user_menu->trigger('⚙️');
        $this->populateUserMenu($this->user_menu);
        $this->syncAuthControls(isAuthenticated: false);
        $this->populateMainMenu($this->main_menu);

        $this->showInto($homeScreen, force: true, updateBrowserUrl: true);
    }

    /**
     * Handles the event when a user cancels the logout process, closing any open modals.
     *
     * @param  array<string, mixed>  $params
     */
    public function onShowAboutInfo(array $params): void
    {
        $version = '1.0.0';
        $aboutMessage = t('screens.menu.about.message', [
            'version' => $version,
        ]);

        ConfirmDialog::open(
            caller: $this,
            type: DialogType::INFO,
            title: t('screens.menu.about.title'),
            message: $aboutMessage,
        );
    }

    /**
     * Handles the event when an error occurs, aborting the process and displaying an error message.
     *
     * @param  array<string, mixed>  $params
     */
    public function onShowErrorInfo(array $params): void
    {
        $this->abort(500, t('screens.menu.abort_demo_error'));
    }

    /**
     * Handles the event when a user closes the profile dialog, closing any open modals.
     *
     * @param  array<string, mixed>  $params
     */
    public function onCloseProfileDialog(array $params): void
    {
        $this->closeModal();
    }

    /**
     * Handles the event when a user requests to log out, showing a confirmation dialog.
     *
     * @param  array<string, mixed>  $params
     */
    public function onLogoutUser(array $params): void
    {
        ConfirmDialog::open(
            caller: $this,
            type: DialogType::CONFIRM,
            title: t('screens.menu.logout_confirm.title'),
            message: t('screens.menu.logout_confirm.message'),
            confirmAction: 'confirm_logout',
            cancelAction: 'cancel_logout',
        );
    }

    /**
     * Handles the event when a user cancels the logout process, closing any open modals.
     *
     * @param  array<string, mixed>  $params
     */
    public function onCancelLogout(array $params): void
    {
        $this->closeModal();
    }

    /**
     * Resets the current UI state when the reset button is enabled for the active environment.
     *
     * @param  array<string, mixed>  $params
     */
    public function onResetApp(array $params): void
    {
        if (! UsimConfig::shouldShowResetButton()) {
            return;
        }

        event(new UsimEvent('reset_screen'));
        $this->redirect($this->buildResetRedirectUrl());
    }

    /**
     * Retrieves a string parameter from the provided array, returning a default value if the parameter is not set or is not a string.
     *
     * @param  array<string, mixed>  $params
     */
    private function stringParamOrDefault(array $params, string $key, string $default): string
    {
        $value = $params[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    private function buildCurrentRedirectUrl(): string
    {
        $referer = request()->headers->get('referer');
        if (empty($referer) || str_contains($referer, '/api/ui-event')) {
            $currentRoute = UIStateManager::getClientCurrentScreenRoute();
            $referer = ! empty($currentRoute) ? url($currentRoute) : url('/');
        }

        $parts = parse_url($referer);
        $path = $parts['path'] ?? '/';
        $query = [];
        $queryString = $parts['query'] ?? '';
        if (! empty($queryString)) {
            parse_str((string) $queryString, $query);
        }
        unset($query['reset']);

        return empty($query) ? $path : $path.'?'.http_build_query($query);
    }

    private function buildResetRedirectUrl(): string
    {
        $referer = request()->headers->get('referer');
        if (empty($referer) || str_contains($referer, '/api/ui-event')) {
            $currentRoute = UIStateManager::getClientCurrentScreenRoute();
            $referer = ! empty($currentRoute) ? url($currentRoute) : url('/');
        }

        $parts = parse_url($referer);
        $path = $parts['path'] ?? '/';
        $query = [];
        $queryString = $parts['query'] ?? '';
        if (! empty($queryString)) {
            parse_str((string) $queryString, $query);
        }
        $query['reset'] = 'true';

        return $path.'?'.http_build_query($query);
    }

    /**
     * Normalizes the locale by ensuring it is a non-empty string.
     */
    private function normalizeLocale(mixed $locale): string
    {
        if (is_string($locale) && $locale !== '') {
            return $locale;
        }

        throw new InvalidArgumentException('Fallback locale must be a non-empty string.');
    }
}
