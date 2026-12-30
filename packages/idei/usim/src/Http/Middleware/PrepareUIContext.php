<?php

namespace Idei\Usim\Http\Middleware;

use Closure;
use Idei\Usim\Contracts\DelegatedDeviceActorInterface;
use Idei\Usim\Contracts\DeviceSecurityGuardInterface;
use Idei\Usim\Contracts\PairableActorInterface;
use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\DTOs\ClientContext;
use Idei\Usim\Layout\AbstractLayout;
use Idei\Usim\Screen;
use Idei\Usim\Support\ClientContextHolder;
use Idei\Usim\Support\DeviceDelegatedContext;
use Idei\Usim\Support\Translation\TranslationResolver;
use Idei\Usim\Support\UIStateManager;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware PrepareUIContext
 *
 * Prepara el contexto del request para el framework UI:
 * 1. Desencripta el contenido del header X-USIM-Storage
 * 2. Inyecta route params desde query params con prefijo "route_"
 * 3. Configura autenticación Bearer si existe token
 */
class PrepareUIContext
{
    public function handle(Request $request, Closure $next): Response
    {
        // 0. Resetear estado request-scoped para evitar fugas entre requests (Octane-safe)
        DeviceDelegatedContext::clear();
        ClientContextHolder::clear();
        Screen::resetRequestContext();
        TranslationResolver::clearContext();
        if (class_exists(AbstractLayout::class)) {
            AbstractLayout::resetRequestState();
        }

        // 0.5. Parsear ClientContext desde X-USIM-Client-Context
        $this->hydrateClientContext($request);

        // 1. Desencriptar USIM Storage (store_* y local_*)
        $this->decryptUsimStorage($request);

        // 2. Inyectar route params desde query
        $this->injectRouteParamsFromQuery($request);

        // 3. Renovar TTL de la sesión de UI del cliente (sliding expiration)
        UIStateManager::touchClientSession();

        return $next($request);
    }

    /**
     * Parsear y registrar el ClientContext semántico del request actual.
     */
    private function hydrateClientContext(Request $request): void
    {
        $rawHeader = $request->header(ClientContext::HEADER_NAME);
        $context = ClientContext::fromHeader(\is_string($rawHeader) ? $rawHeader : null);
        ClientContextHolder::set($context);
        app()->instance(ClientContext::class, $context);
    }

    /**
     * Desencripta el contenido del header X-USIM-Storage
     * y lo inyecta como $request->storage
     */
    private function decryptUsimStorage(Request $request): void
    {
        /** @var array<string, mixed> $storage */
        $storage = [];
        $encrypted = null;

        // 1. Intentar obtener desde Header (y verificar que no esté vacío)
        if ($request->hasHeader('X-USIM-Storage')) {
            $headerValue = $request->header('X-USIM-Storage');
            if (! empty($headerValue) && $headerValue !== 'null' && $headerValue !== 'undefined') {
                if (str_starts_with($headerValue, 'b64:')) {
                    $decodedHeader = base64_decode(substr($headerValue, 4), true);
                    if ($decodedHeader !== false) {
                        $headerValue = $decodedHeader;
                    }
                }
                $encrypted = $headerValue;
            }
        }

        $storageKeyConfig = config('usim.front_store_key');
        $storageKey = \is_string($storageKeyConfig) ? $storageKeyConfig : '';

        // 2. Si no hay header válido, intentar desde Input storage_key
        if (empty($encrypted) && $request->has($storageKey)) {
            $encrypted = $request->input($storageKey);
        }

        if (\is_string($encrypted) && $encrypted !== '') {
            $decodedStorage = json_decode($encrypted, true);
            $storage = \is_array($decodedStorage) ? $decodedStorage : [];
        }

        $request->merge(['storage' => $storage]);

        // Apply locale from local_lang (preferred) or store_lang (legacy fallback) so all t() calls use user's language
        $storageLang = $storage['local_lang'] ?? $storage['store_lang'] ?? null;
        if (\is_scalar($storageLang) && trim((string) $storageLang) !== '') {
            app()->setLocale(trim((string) $storageLang));
        } else {
            $clientLocale = ClientContextHolder::current()->locale;
            if ($clientLocale !== null && $this->isConfiguredActiveLocale($clientLocale)) {
                app()->setLocale($this->normalizeMatchingLocale($clientLocale));
            }
        }

        $storeTokenValue = $storage['store_token'] ?? null;
        if (empty($storeTokenValue) && ! empty($storage['store_token_crypt']) && \is_string($storage['store_token_crypt'])) {
            try {
                $storeTokenValue = decrypt($storage['store_token_crypt']);
            } catch (\Throwable) {
                // Ignore decrypt failure
            }
        }
        if (empty($storeTokenValue)) {
            foreach (['X-API-Key', 'X-USIM-API-Key'] as $apiKeyHeader) {
                $headerApiKey = $request->header($apiKeyHeader);
                if (\is_string($headerApiKey) && trim($headerApiKey) !== '') {
                    $storeTokenValue = trim($headerApiKey);
                    break;
                }
            }
        }
        if (empty($storeTokenValue) && $request->bearerToken()) {
            $storeTokenValue = $request->bearerToken();
        }

        $storeToken = \is_scalar($storeTokenValue) ? (string) $storeTokenValue : null;

        $request->headers->set('Authorization', 'Bearer '.($storeToken ?? ''));
        UIStateManager::setAuthToken($storeToken);

        $hasTabClientId = $request->hasHeader(UIStateManager::CLIENT_ID_HEADER);

        /** @var DeviceSecurityGuardInterface $deviceSecurity */
        $deviceSecurity = app(DeviceSecurityGuardInterface::class);

        if (! empty($storeToken)) {
            $device = $deviceSecurity->resolveDeviceByToken($storeToken);
            if ($device !== null) {
                if ($device->isPaired()) {
                    $deviceSecurity->authenticateDevice($device, $request);

                    if ($device instanceof DelegatedDeviceActorInterface && $device->isPersonalDevice()) {
                        $owner = $deviceSecurity->resolveOwnerUser($device);
                        if ($owner !== null) {
                            DeviceDelegatedContext::set($device, $owner);
                            $this->setWebGuardUser($owner);
                            $request->setUserResolver(static fn () => $owner);
                        } else {
                            $this->clearWebGuardUser();
                            $request->setUserResolver(fn () => null);
                        }
                    }
                } else {
                    $this->clearWebGuardUser();
                    $request->setUserResolver(fn () => null);
                }
            } else {
                if (class_exists(PersonalAccessToken::class)) {
                    $tokenModel = PersonalAccessToken::findToken($storeToken);
                    if ($tokenModel && $tokenModel->tokenable instanceof Authenticatable) {
                        $this->setWebGuardUser($tokenModel->tokenable);
                        $request->setUserResolver(fn () => $tokenModel->tokenable);
                    } else {
                        $this->clearWebGuardUser();
                        $request->setUserResolver(fn () => null);
                    }
                }
            }
        } elseif ($hasTabClientId) {
            // Per-tab isolation: when request explicitly sends tab client ID,
            // but no store_token is present for this tab, treat this tab as GUEST
            // and prevent leaking user session from the shared browser cookie!
            $this->clearWebGuardUser();
            $request->setUserResolver(fn () => null);
        }

        $effectiveUser = $request->user() ?? Auth::guard('device')->user();
        if ($effectiveUser instanceof PairableActorInterface && ! $effectiveUser->isPaired()) {
            $this->clearWebGuardUser();
            $request->setUserResolver(fn () => null);
            $effectiveUser = null;
        }

        $unitSlug = UIStateManager::getActiveUnit();
        if (app()->bound(UnitContextResolverInterface::class)) {
            app(UnitContextResolverInterface::class)->applyUserUnit($effectiveUser, $unitSlug);
        }
    }

    /**
     * Set the authenticated user for the web guard in the current request.
     */
    private function setWebGuardUser(Authenticatable $user): void
    {
        $guard = Auth::guard('web');
        $guard->setUser($user);

        if ($guard instanceof SessionGuard) {
            try {
                $loggedOutProp = new \ReflectionProperty($guard, 'loggedOut');
                $loggedOutProp->setValue($guard, false);
            } catch (\ReflectionException) {
                // Ignore reflection errors
            }
        }
    }

    /**
     * Clear authenticated user for web guard for the current request without destroying disk session.
     */
    private function clearWebGuardUser(): void
    {
        $guard = Auth::guard('web');

        if ($guard instanceof SessionGuard) {
            $guard->forgetUser();
            try {
                $loggedOutProp = new \ReflectionProperty($guard, 'loggedOut');
                $loggedOutProp->setValue($guard, true);
            } catch (\ReflectionException) {
                // Ignore reflection errors
            }
        } elseif (method_exists($guard, 'forgetUser')) {
            $guard->forgetUser();
        }

        /** @var DeviceSecurityGuardInterface $deviceSecurity */
        $deviceSecurity = app(DeviceSecurityGuardInterface::class);
        $deviceSecurity->logoutDevice();
    }

    /**
     * Inyecta query params con prefijo "route_" como route parameters
     *
     * Ejemplo: ?route_id=123&route_hash=abc
     * Resultado: request()->route('id') = "123", request()->route('hash') = "abc"
     */
    private function injectRouteParamsFromQuery(Request $request): void
    {
        $route = $request->route();

        if (! $route) {
            return; // No hay ruta, salir
        }

        $queryParams = $request->query();

        foreach ($queryParams as $key => $value) {
            // Solo procesar params que empiecen con "route_"
            if (strpos($key, 'route_') === 0) {
                // Extraer el nombre real del parámetro (sin el prefijo)
                $paramName = substr($key, 6); // Quitar "route_"

                // Solo inyectar si NO existe ya un route param real con ese nombre
                // (los route params reales tienen precedencia)
                if (! $route->hasParameter($paramName)) {
                    $route->setParameter($paramName, $value);
                }

                // Opcional: Remover del query string para limpiar
                $request->query->remove($key);
            }
        }
    }

    /**
     * Check whether a BCP-47 client locale matches an active configured USIM language.
     */
    private function isConfiguredActiveLocale(string $clientLocale): bool
    {
        $base = explode('-', strtolower($clientLocale))[0];
        $languages = config('usim.i18n.languages', []);
        if (! \is_array($languages)) {
            return false;
        }

        foreach ($languages as $lang) {
            if (! \is_array($lang) || ! ($lang['active'] ?? true)) {
                continue;
            }
            $code = isset($lang['code']) && \is_string($lang['code']) ? strtolower($lang['code']) : '';
            if ($code !== '' && ($code === strtolower($clientLocale) || $code === $base)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve exact configured language code matching a client BCP-47 locale.
     */
    private function normalizeMatchingLocale(string $clientLocale): string
    {
        $lower = strtolower($clientLocale);
        $base = explode('-', $lower)[0];
        $languages = config('usim.i18n.languages', []);
        if (\is_array($languages)) {
            foreach ($languages as $lang) {
                if (! \is_array($lang) || ! ($lang['active'] ?? true)) {
                    continue;
                }
                $code = isset($lang['code']) && \is_string($lang['code']) ? strtolower($lang['code']) : '';
                if ($code === $lower) {
                    return $code;
                }
            }
            foreach ($languages as $lang) {
                if (! \is_array($lang) || ! ($lang['active'] ?? true)) {
                    continue;
                }
                $code = isset($lang['code']) && \is_string($lang['code']) ? strtolower($lang['code']) : '';
                if ($code === $base) {
                    return $code;
                }
            }
        }

        return $base;
    }
}
