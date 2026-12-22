<?php

namespace Idei\Usim\Concerns;

use Idei\Usim\Contracts\DeviceSecurityGuardInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\ScreenAuthorizerInterface;
use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Screen;
use Idei\Usim\Support\UIStateManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Authorization and access control logic for Screen.
 *
 * @mixin Screen
 */
trait HandlesAuthorization
{
    /**
     * Screen visibility level. Used by the framework to determine access and menu display.
     */
    public static Visibility $visibility = Visibility::AUTHENTICATED;

    /**
     * Authentication guard required for this screen ('web', 'device', etc.).
     * If null, it is automatically resolved by getAuthGuard().
     */
    public static ?string $guard = null;

    /**
     * Whether the feature/module owning this screen is enabled in `config('usim')`.
     *
     * Returning `false` hides the screen from menus AND blocks direct URL/API access
     * with HTTP 404 (even for root users).
     */
    public static function isFeatureEnabled(): bool
    {
        return true;
    }

    /**
     * Check if current user has access to this screen and handle unauthorized actions.
     *
     * @return array{allowed: bool, action: ?string, params: array<string, mixed>}
     */
    public static function checkAccess(): array
    {
        // 0. Enforce module/feature flag before any authentication or root bypass
        if (! static::isFeatureEnabled()) {
            return [
                'allowed' => false,
                'action' => 'abort',
                'params' => [
                    'code' => 404,
                    'message' => 'This feature is disabled in the current application configuration.',
                ],
            ];
        }

        // 1. Check authorization logic
        if (static::authorize()) {
            return ['allowed' => true, 'action' => null, 'params' => []];
        }

        $guard = static::getAuthGuard();

        if ($guard === 'device' && Auth::guard('device')->check()) {
            if (app()->bound(DeviceSecurityGuardInterface::class)) {
                /** @var DeviceSecurityGuardInterface $deviceSecurity */
                $deviceSecurity = app(DeviceSecurityGuardInterface::class);
                if (! $deviceSecurity->isDevicePaired()) {
                    $deviceSecurity->logoutDevice();
                }
            }
        }

        // 2. Handle failure based on authentication state
        if (! Auth::guard($guard)->check()) {
            if ($guard === 'device') {
                $redirectUrl = url('/device/device-pairing-screen');
            } else {
                $loginUrl = url('/auth/login');
                $intendedUrl = static::resolveIntendedUrl();
                if ($intendedUrl !== null && $intendedUrl !== '' && ! static::isNonIntendedAuthRoute($intendedUrl)) {
                    if (session()->isStarted()) {
                        session()->put('url.intended', $intendedUrl);
                    }
                }
                $redirectUrl = $loginUrl;
            }

            return [
                'allowed' => false,
                'action' => 'redirect',
                'params' => [
                    'url' => $redirectUrl,
                    'message' => 'Please authenticate to access this page.',
                ],
            ];
        }

        // 3. Authenticated but unauthorized
        return [
            'allowed' => false,
            'action' => 'abort',
            'params' => [
                'code' => 403,
                'message' => 'Unauthorized: Insufficient permissions.',
            ],
        ];
    }

    /**
     * Resolve the intended destination URL for unauthenticated redirects.
     */
    protected static function resolveIntendedUrl(): ?string
    {
        $request = request();

        if ($request->query('parent') === 'menu') {
            return null;
        }

        $uri = $request->getRequestUri();
        if (str_starts_with($uri, '/api/ui/')) {
            $uri = '/'.substr($uri, strlen('/api/ui/'));
        } elseif (str_starts_with($uri, '/api/ui-event') || str_starts_with($uri, '/api/ui-data')) {
            $referer = $request->header('referer');
            if (is_string($referer) && $referer !== '') {
                $parsed = parse_url($referer);
                $uri = ($parsed['path'] ?? '/').(isset($parsed['query']) ? '?'.$parsed['query'] : '');
            } else {
                $routePath = static::getRoutePath();
                $queryString = $request->getQueryString();
                $uri = $routePath.($queryString ? '?'.$queryString : '');
            }
        }

        if (str_starts_with($uri, '/menu') || str_contains($uri, 'parent=menu')) {
            return null;
        }

        // Clean internal framework query parameters (reset, parent)
        $parsed = parse_url($uri);
        $path = $parsed['path'] ?? '/';
        if (isset($parsed['query'])) {
            parse_str($parsed['query'], $queryParams);
            unset($queryParams['reset'], $queryParams['parent']);
            $queryString = http_build_query($queryParams);
            $uri = $path.($queryString !== '' ? '?'.$queryString : '');
        } else {
            $uri = $path;
        }

        return $uri;
    }

    /**
     * Auth entry/recovery routes must never be stored as post-login intended destinations.
     */
    protected static function isNonIntendedAuthRoute(string $url): bool
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            return false;
        }

        $normalized = '/'.trim($path, '/');

        return in_array($normalized, [
            '/auth/login',
            '/auth/register',
            '/auth/forgot-password',
            '/auth/reset-password',
        ], true);
    }

    /**
     * Resolve the authentication guard for this screen.
     */
    public static function getAuthGuard(): string
    {
        if (isset(static::$guard)) {
            return static::$guard;
        }

        // Screens under the Device namespace default to the 'device' guard
        if (str_contains(static::class, 'Screens\\Device\\')) {
            return 'device';
        }

        return 'web';
    }

    /**
     * Determine if the user is authorized to access this screen.
     *
     * Override this method in child classes to customize authorization logic.
     */
    public static function authorize(): bool
    {
        if (static::$visibility === Visibility::PUBLIC) {
            return true;
        }
        if (static::$visibility === Visibility::GUEST) {
            return ! self::requireAuth();
        }
        $screenAccessPermission = self::getScreenSlug().'.access';

        return self::requirePermission($screenAccessPermission);
    }

    /**
     * Determine if the current user can access this screen.
     */
    public static function canAccess(): bool
    {
        return static::checkAccess()['allowed'];
    }

    /**
     * Helper to require authentication.
     * Use this inside your authorize() method.
     *
     * @param  string|null  $guard  Optional guard to check. Defaults to getAuthGuard().
     */
    protected static function requireAuth(?string $guard = null): bool
    {
        $effectiveGuard = $guard ?? static::getAuthGuard();

        return Auth::guard($effectiveGuard)->check();
    }

    /**
     * Safely call a boolean-like method on a possibly unknown auth user object.
     */
    private static function callUserBoolMethod(mixed $user, string $method, mixed ...$args): bool
    {
        if (! \is_object($user)) {
            return false;
        }

        $callback = [$user, $method];
        if (! \is_callable($callback)) {
            return false;
        }

        return (bool) $callback(...$args);
    }

    /**
     * Resolve a unit identifier from an instance, integer ID, or slug via UnitRepositoryInterface.
     */
    protected static function resolveUnitId(mixed $unit): int|string|null
    {
        if ($unit instanceof UnitRecord) {
            return $unit->id ?? $unit->slug;
        }

        if ($unit instanceof UsimUnit) {
            return (int) $unit->id;
        }

        if (is_numeric($unit) && (int) $unit > 0) {
            return (int) $unit;
        }

        if (is_string($unit) && $unit !== '') {
            if (app()->bound(UnitRepositoryInterface::class)) {
                return app(UnitRepositoryInterface::class)->findBySlug($unit)?->id;
            }

            $id = UsimUnit::where('slug', $unit)->value('id');

            return is_numeric($id) ? (int) $id : null;
        }

        return null;
    }

    /**
     * Get the active organizational unit for the current user and context.
     */
    public function getActiveUnit(): UsimUnit|UnitRecord|null
    {
        $user = Auth::user();
        $slug = UIStateManager::getActiveUnit();

        if (app()->bound(UnitContextResolverInterface::class)) {
            return app(UnitContextResolverInterface::class)->resolveUserUnit($user, $slug);
        }

        $fallbackResolver = 'App\\Services\\Units\\UnitContextResolver';
        if (class_exists($fallbackResolver)) {
            return $fallbackResolver::resolve($user, $slug);
        }

        if ($slug !== null && app()->bound(UnitRepositoryInterface::class)) {
            return app(UnitRepositoryInterface::class)->findBySlug($slug);
        }

        return null;
    }

    /**
     * Helper to require a role (implies authentication).
     * Use this inside your authorize() method.
     *
     * @param  string|list<string>  $roles
     * @param  UsimUnit|int|string|null  $unit  Optional unit context
     */
    protected static function requireRole(string|array $roles, ?string $guard = null, mixed $unit = null): bool
    {
        $effectiveGuard = $guard ?? static::getAuthGuard();

        // Implicitly require authentication first
        if (! self::requireAuth($effectiveGuard)) {
            return false;
        }

        $user = Auth::guard($effectiveGuard)->user();
        if ($user === null) {
            return false;
        }

        if (method_exists($user, 'isRoot') && $user->isRoot()) {
            return true;
        }

        if (app()->bound(ScreenAuthorizerInterface::class)) {
            return app(ScreenAuthorizerInterface::class)->hasRole($user, $roles, $unit);
        }

        $targetUnitId = self::resolveUnitId($unit);

        if ($targetUnitId !== null && function_exists('getPermissionsTeamId') && function_exists('setPermissionsTeamId')) {
            $previousTeamId = getPermissionsTeamId();
            try {
                setPermissionsTeamId($targetUnitId);

                return self::callUserBoolMethod($user, 'hasAnyRole', $roles);
            } finally {
                setPermissionsTeamId($previousTeamId);
            }
        }

        if (! self::callUserBoolMethod($user, 'hasAnyRole', $roles)) {
            return false;
        }

        return true;
    }

    /**
     * Helper to require a permission (implies authentication).
     * Use this inside your authorize() method.
     *
     * @param  string|list<string>  $permissions
     * @param  UsimUnit|int|string|null  $unit  Optional unit context
     */
    protected static function requirePermission(string|array $permissions, ?string $guard = null, mixed $unit = null): bool
    {
        $effectiveGuard = $guard ?? static::getAuthGuard();

        // Implicitly require authentication first
        if (! self::requireAuth($effectiveGuard)) {
            return false;
        }

        $user = Auth::guard($effectiveGuard)->user();
        if ($user === null) {
            return false;
        }

        if (method_exists($user, 'isRoot') && $user->isRoot()) {
            return true;
        }

        if (app()->bound(ScreenAuthorizerInterface::class)) {
            /** @var ScreenAuthorizerInterface $authorizer */
            $authorizer = app(ScreenAuthorizerInterface::class);
            $candidates = is_array($permissions) ? $permissions : [$permissions];
            foreach ($candidates as $perm) {
                if (is_string($perm) && $perm !== '' && $authorizer->can($user, $perm, $unit)) {
                    return true;
                }
            }

            return false;
        }

        $targetUnitId = self::resolveUnitId($unit);

        if ($targetUnitId !== null && function_exists('getPermissionsTeamId') && function_exists('setPermissionsTeamId')) {
            $previousTeamId = getPermissionsTeamId();
            try {
                setPermissionsTeamId($targetUnitId);

                return self::callUserBoolMethod($user, 'hasAnyPermission', $permissions);
            } finally {
                setPermissionsTeamId($previousTeamId);
            }
        }

        if (! self::callUserBoolMethod($user, 'hasAnyPermission', $permissions)) {
            return false;
        }

        return true;
    }

    /**
     * Gets a unique identifier for the screen based on its Namespace and Class.
     */
    protected static function getScreenSlug(): string
    {
        $className = static::class;
        $cleanPath = Str::after($className, 'Screens\\');
        $segments = explode('\\', $cleanPath);

        return collect($segments)
            ->map(fn ($segment) => Str::snake(Str::replaceLast('Screen', '', $segment)))
            ->implode('.');
    }

    /**
     * The required permissions to access this screen.
     * Override this in child classes to customize.
     *
     * @return array<string>
     */
    public static function requiredPermissions(): array
    {
        return ['access'];
    }

    /**
     * Extra screen's permissions can be defined overriding this.
     *
     * @return string[]
     */
    public static function permissions(): array
    {
        return [];
    }

    /**
     * Dynamically generates "[slug].access" permission based on screen namespace and class name.
     *
     * @return array<string, string>
     */
    final public static function resolvedPermissions(): array
    {
        $ret = [];

        if (static::$visibility !== Visibility::AUTHENTICATED) {
            return $ret;
        }

        $allPermissions = array_unique(['access', ...static::permissions()]);
        $screenContextPart = static::getScreenSlug();

        foreach ($allPermissions as $permission) {
            $permission = "$screenContextPart.$permission";
            $translationKey = "permission.$permission";
            $ret[$permission] = $translationKey;
        }

        return $ret;
    }

    /**
     * Determines if the currently authenticated user has a specific permission within the context of this screen.
     *
     * @param  UsimUnit|int|string|null  $unit
     */
    public function userCan(string $permission, mixed $unit = null): bool
    {
        if (static::$visibility === Visibility::PUBLIC) {
            return true;
        }

        if (! Auth::check()) {
            return false;
        }

        $user = Auth::user();
        if ($user === null) {
            return false;
        }

        if (method_exists($user, 'isRoot') && $user->isRoot()) {
            return true;
        }

        if (! str_contains($permission, '.')) {
            $permission = static::getScreenSlug().'.'.$permission;
        }

        if (app()->bound(ScreenAuthorizerInterface::class)) {
            return app(ScreenAuthorizerInterface::class)->can($user, $permission, $unit);
        }

        $targetUnitId = self::resolveUnitId($unit);
        if ($targetUnitId === null) {
            $activeUnitSlug = UIStateManager::getActiveUnit();
            if ($activeUnitSlug !== null) {
                $targetUnitId = self::resolveUnitId($activeUnitSlug);
            }
        }

        if ($targetUnitId !== null && function_exists('getPermissionsTeamId') && function_exists('setPermissionsTeamId')) {
            $previousTeamId = getPermissionsTeamId();
            try {
                setPermissionsTeamId($targetUnitId);

                return self::callUserBoolMethod($user, 'hasPermissionTo', $permission);
            } finally {
                setPermissionsTeamId($previousTeamId);
            }
        }

        return self::callUserBoolMethod($user, 'hasPermissionTo', $permission);
    }

    /**
     * Determines if the currently authenticated user has any of the given roles within the context of this screen.
     *
     * @param  string|list<string>  $roles
     * @param  UsimUnit|int|string|null  $unit
     */
    public function userHasRole(string|array $roles, mixed $unit = null): bool
    {
        if (static::$visibility === Visibility::PUBLIC) {
            return true;
        }

        if (! Auth::check()) {
            return false;
        }

        $user = Auth::user();
        if ($user === null) {
            return false;
        }

        if (method_exists($user, 'isRoot') && $user->isRoot()) {
            return true;
        }

        if (app()->bound(ScreenAuthorizerInterface::class)) {
            return app(ScreenAuthorizerInterface::class)->hasRole($user, $roles, $unit);
        }

        $targetUnitId = self::resolveUnitId($unit);
        if ($targetUnitId === null) {
            $activeUnitSlug = UIStateManager::getActiveUnit();
            if ($activeUnitSlug !== null) {
                $targetUnitId = self::resolveUnitId($activeUnitSlug);
            }
        }

        if ($targetUnitId !== null && function_exists('getPermissionsTeamId') && function_exists('setPermissionsTeamId')) {
            $previousTeamId = getPermissionsTeamId();
            try {
                setPermissionsTeamId($targetUnitId);

                return self::callUserBoolMethod($user, 'hasAnyRole', $roles);
            } finally {
                setPermissionsTeamId($previousTeamId);
            }
        }

        return self::callUserBoolMethod($user, 'hasAnyRole', $roles);
    }
}
