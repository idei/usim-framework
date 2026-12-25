<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Auth;

use Idei\Usim\Contracts\AuthSessionServiceInterface;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Screen;
use Idei\Usim\Support\ScreenRootRegistry;
use Idei\Usim\Support\UIStateManager;
use Idei\Usim\UIChangesCollector;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;

class AuthSessionService implements AuthSessionServiceInterface
{
    private readonly UnitContextResolverInterface $unitContextResolver;

    private readonly UnitRepositoryInterface $unitRepository;

    private readonly RoleRepositoryInterface $roleRepository;

    public function __construct(
        ?UnitContextResolverInterface $unitContextResolver = null,
        ?UnitRepositoryInterface $unitRepository = null,
        ?RoleRepositoryInterface $roleRepository = null,
    ) {
        $this->unitContextResolver = $unitContextResolver ?? app(UnitContextResolverInterface::class);
        $this->unitRepository = $unitRepository ?? app(UnitRepositoryInterface::class);
        $this->roleRepository = $roleRepository ?? app(RoleRepositoryInterface::class);
    }

    public function issueToken(Authenticatable $user, bool $remember = false): string
    {
        if (! method_exists($user, 'createToken')) {
            return '';
        }

        $tokenName = $remember ? 'auth_token_remember' : 'auth_token';
        $expiration = $remember ? now()->addDays(30) : now()->addDay();
        $newToken = $user->createToken($tokenName, ['*'], $expiration);

        if (is_object($newToken) && isset($newToken->plainTextToken) && is_string($newToken->plainTextToken)) {
            return $newToken->plainTextToken;
        }

        return '';
    }

    public function establishSession(
        Authenticatable $user,
        ?string $unit = null,
        ?string $token = null,
        ?string $homeScreen = null
    ): string {
        // Support legacy callers passing ($user, $token) where $unit contains the auth token
        if ($token === null && \is_string($unit)) {
            if (str_contains($unit, '|') || str_contains($unit, '.') || strlen($unit) > 30) {
                $token = $unit;
                $unit = null;
            }
        }

        if (\is_string($token) && $token !== '') {
            UIStateManager::setAuthToken($token);
        }

        UIStateManager::clearClientSnapshots();

        Auth::login($user);

        $activeUnitSlug = $unit;

        if (config('permission.teams', false)) {
            $resolvedUnit = $this->unitContextResolver->applyUserUnit($user, $unit);
            if ($resolvedUnit !== null) {
                $activeUnitSlug = $resolvedUnit->slug;
            } elseif (\is_string($unit) && $unit !== '') {
                $fallbackUnit = $this->unitRepository->findBySlug($unit);
                if ($fallbackUnit !== null) {
                    setPermissionsTeamId($fallbackUnit->id ?? $fallbackUnit->slug);
                    $activeUnitSlug = $fallbackUnit->slug;
                }
            }

            if (getPermissionsTeamId() === null) {
                $defaultUnit = $this->unitRepository->findBySlug('main');
                if ($defaultUnit !== null) {
                    setPermissionsTeamId($defaultUnit->id ?? $defaultUnit->slug);
                    $activeUnitSlug = $activeUnitSlug ?? 'main';
                }
            }
        }

        /** @var class-string<Screen> $resolvedHomeScreen */
        $resolvedHomeScreen = $homeScreen && class_exists($homeScreen) && is_subclass_of($homeScreen, Screen::class)
            ? $homeScreen
            : $this->resolveHomeScreen($user, $activeUnitSlug);

        event(new UsimEvent('logged_user', [
            'user' => $user,
            'timestamp' => now(),
            'unit' => $activeUnitSlug ?? 'main',
            'home_screen' => $resolvedHomeScreen,
            'token' => $token,
            'message' => t('service.auth.login.success'),
        ]));

        return $resolvedHomeScreen::getRoutePath();
    }

    /**
     * Terminate the user session, revoke auth tokens, and dispatch domain logout event.
     *
     * @return class-string<Screen>
     */
    public function logout(?Authenticatable $user = null): string
    {
        $currentUser = $user ?? Auth::user();

        if ($currentUser instanceof Authenticatable && method_exists($currentUser, 'tokens')) {
            $relation = $currentUser->tokens();
            if ($relation instanceof Relation) {
                $relation->getQuery()->where('name', 'like', 'auth_token%')->delete();
            }
        }

        Auth::guard('web')->logout();
        UIStateManager::setAuthToken(null);
        UIStateManager::setActiveUnit(null);
        UIStateManager::clearClientSnapshots();

        if (app()->bound(UIChangesCollector::class)) {
            app(UIChangesCollector::class)->add(['clear_auth' => true]);
        }

        if (function_exists('setPermissionsTeamId') && config('permission.teams')) {
            setPermissionsTeamId(null);
        }

        $homeScreen = $this->defaultHomeScreen();

        event(new UsimEvent('user_logged_out', [
            'user' => $currentUser,
            'home_screen' => $homeScreen,
        ]));

        return $homeScreen;
    }

    /**
     * Alias for establishSession to maintain backwards compatibility.
     *
     * @deprecated Use establishSession instead.
     */
    public function start(
        Authenticatable $user,
        ?string $unit = null,
        ?string $token = null,
        ?string $homeScreen = null
    ): string {
        return $this->establishSession($user, $unit, $token, $homeScreen);
    }

    /**
     * Resolve the home screen for a user based on their roles and unit context.
     *
     * @return class-string<Screen>
     */
    public function resolveHomeScreen(Authenticatable $user, ?string $unit = null): string
    {
        if (config('permission.teams', false)) {
            if ($unit !== null || getPermissionsTeamId() === null) {
                $resolvedUnit = $this->unitContextResolver->applyUserUnit($user, $unit);
                if ($resolvedUnit === null && \is_string($unit) && $unit !== '') {
                    $fallbackUnit = $this->unitRepository->findBySlug($unit);
                    if ($fallbackUnit !== null) {
                        setPermissionsTeamId($fallbackUnit->id ?? $fallbackUnit->slug);
                    }
                }
                if (method_exists($user, 'unsetRelation')) {
                    $user->unsetRelation('roles');
                }
            }
        }

        /** @var list<string> $roleNames */
        $roleNames = [];
        if (method_exists($user, 'getRoleNames')) {
            $rawRoles = $user->getRoleNames();
            /** @var array<int, mixed> $arr */
            $arr = $rawRoles->values()->toArray();
            $roleNames = array_values(array_filter($arr, 'is_string'));
        }

        if (method_exists($user, 'isRoot') && $user->isRoot() && ! in_array('root', $roleNames, true)) {
            $roleNames[] = 'root';
        }

        if ($roleNames === [] && method_exists($user, 'globalRoles')) {
            $globalRel = $user->globalRoles();
            /** @var array<int, mixed> $arr */
            $arr = $globalRel->getQuery()->pluck('name')->toArray();
            $roleNames = array_values(array_filter($arr, 'is_string'));
        }

        $roleNames = array_values(array_unique($roleNames));
        if ($roleNames === []) {
            return $this->defaultHomeScreen();
        }

        $allowedRoleMap = array_fill_keys($roleNames, true);
        foreach ($this->roleRepository->all('web') as $role) {
            if (! isset($allowedRoleMap[$role->name])) {
                continue;
            }

            $screenClass = $role->homeScreen;
            if (\is_string($screenClass) && $screenClass !== '' && class_exists($screenClass) && is_subclass_of($screenClass, Screen::class)) {
                return $screenClass;
            }
        }

        return $this->defaultHomeScreen();
    }

    public function resolvePostLoginRedirect(Authenticatable $user, ?string $unit = null): string
    {
        return $this->resolveHomeScreen($user, $unit)::getRoutePath();
    }

    /**
     * @return class-string<Screen>
     */
    protected function defaultHomeScreen(): string
    {
        $resolved = ScreenRootRegistry::resolveScreenClass('home');
        if ($resolved !== null) {
            return $resolved;
        }

        $configured = config('usim.default_home_screen');
        if (is_string($configured) && $configured !== '' && class_exists($configured) && is_subclass_of($configured, Screen::class)) {
            return $configured;
        }

        return Screen::class;
    }
}
