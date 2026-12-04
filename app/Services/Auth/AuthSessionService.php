<?php

// @usim: feature="admin", type="service"

namespace App\Services\Auth;

use App\Models\User;
use App\UI\Screens\Home;
use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Screen;
use Idei\Usim\Support\UIStateManager;
use Illuminate\Support\Facades\Auth;

class AuthSessionService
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

    public function issueToken(User $user, bool $remember = false): string
    {
        $tokenName = $remember ? 'auth_token_remember' : 'auth_token';

        return $remember
            ? $user->createToken($tokenName, ['*'], now()->addDays(30))->plainTextToken
            : $user->createToken($tokenName, ['*'], now()->addDay())->plainTextToken;
    }

    public function establishSession(
        User $user,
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
    public function logout(?User $user = null): string
    {
        /** @var User|null $currentUser */
        $currentUser = $user ?? (Auth::user() instanceof User ? Auth::user() : null);

        if ($currentUser instanceof User) {
            $currentUser->tokens()->where('name', 'like', 'auth_token%')->delete();
        }

        Auth::guard('web')->logout();
        UIStateManager::setAuthToken(null);
        UIStateManager::setActiveUnit(null);
        UIStateManager::clearClientSnapshots();

        if (function_exists('setPermissionsTeamId') && config('permission.teams')) {
            setPermissionsTeamId(null);
        }

        /** @var class-string<Screen> $homeScreen */
        $homeScreen = Home::class;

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
        User $user,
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
    public function resolveHomeScreen(User $user, ?string $unit = null): string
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
                $user->unsetRelation('roles');
            }
        }

        $roleNames = $user->getRoleNames()->values()->toArray();

        if ($user->isRoot() && ! in_array('root', $roleNames, true)) {
            $roleNames[] = 'root';
        }

        if (empty($roleNames)) {
            $roleNames = $user->globalRoles()->pluck('name')->toArray();
        }

        $roleNames = array_values(array_unique(array_filter($roleNames, 'is_string')));
        if ($roleNames === []) {
            return Home::class;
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

        return Home::class;
    }

    public function resolvePostLoginRedirect(User $user, ?string $unit = null): string
    {
        return $this->resolveHomeScreen($user, $unit)::getRoutePath();
    }
}
