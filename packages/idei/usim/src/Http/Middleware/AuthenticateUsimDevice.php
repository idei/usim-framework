<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Middleware;

use Closure;
use Idei\Usim\Contracts\AuthorizableActorInterface;
use Idei\Usim\Contracts\DelegatedDeviceActorInterface;
use Idei\Usim\Contracts\DeviceSecurityGuardInterface;
use Idei\Usim\Support\DeviceDelegatedContext;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware authenticating headless IoT / API-key and personal delegated devices.
 *
 * Usage: `->middleware('usim.device')` or `->middleware('usim.device:sensor')`
 */
final class AuthenticateUsimDevice
{
    public function __construct(
        private readonly DeviceSecurityGuardInterface $deviceSecurity,
    ) {}

    public function handle(Request $request, Closure $next, ?string $abilityOrRole = null): Response
    {
        DeviceDelegatedContext::clear();

        if (! UsimConfig::devicesEnabled()) {
            return response()->json([
                'error' => 'Devices module is disabled in the current application configuration.',
            ], 404);
        }

        $token = $this->extractToken($request);
        if ($token === null || $token === '') {
            return response()->json([
                'error' => 'Device credentials are required (X-API-Key or Bearer token).',
            ], 401);
        }

        $device = $this->deviceSecurity->resolveDeviceByToken($token);
        if ($device === null || ! $device->isPaired()) {
            return response()->json([
                'error' => 'Invalid, revoked, or expired device credentials.',
            ], 401);
        }

        $this->deviceSecurity->authenticateDevice($device, $request);

        if ($device instanceof DelegatedDeviceActorInterface && $device->isPersonalDevice()) {
            $owner = $this->deviceSecurity->resolveOwnerUser($device);
            if ($owner === null) {
                return response()->json([
                    'error' => 'Personal device owner account is no longer available.',
                ], 401);
            }

            DeviceDelegatedContext::set($device, $owner);
            Auth::guard('web')->setUser($owner);
            $request->setUserResolver(static fn () => $owner);
        }

        $required = $abilityOrRole !== null ? trim($abilityOrRole) : '';
        if ($required !== '' && ! $this->isAuthorized($device, $required)) {
            return response()->json([
                'error' => "Device lacks required role or scope [{$required}].",
            ], 403);
        }

        return $next($request);
    }

    private function extractToken(Request $request): ?string
    {
        foreach (['X-API-Key', 'X-USIM-API-Key'] as $header) {
            $value = $request->header($header);
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        $bearer = $request->bearerToken();
        if (is_string($bearer) && trim($bearer) !== '') {
            return trim($bearer);
        }

        return null;
    }

    private function isAuthorized(object $device, string $required): bool
    {
        if ($device instanceof DelegatedDeviceActorInterface && $device->isPersonalDevice()) {
            return $device->allowsDelegatedScope($required);
        }

        if ($device instanceof AuthorizableActorInterface) {
            if ($device->hasRole($required)) {
                return true;
            }

            // When Spatie Teams is enabled, a headless request may not carry an active team ID yet.
            if (method_exists($device, 'globalRoles')) {
                /** @var \Illuminate\Database\Eloquent\Relations\Relation<*, *, *> $globalRoles */
                $globalRoles = $device->globalRoles();
                if ($globalRoles->getQuery()->where('name', $required)->exists()) {
                    return true;
                }
            }

            try {
                if ($device->hasPermissionTo($required)) {
                    return true;
                }
            } catch (\Throwable) {
                // Check unit-scoped permissions below if available
            }

            if (method_exists($device, 'usimUnits') && function_exists('getPermissionsTeamId') && function_exists('setPermissionsTeamId')) {
                $previousTeamId = getPermissionsTeamId();
                try {
                    /** @var \Illuminate\Database\Eloquent\Relations\Relation<*, *, *> $unitsRel */
                    $unitsRel = $device->usimUnits();
                    $unitIds = $unitsRel->getQuery()->pluck('usim_units.id')->all();
                    foreach ($unitIds as $unitId) {
                        if (! is_int($unitId) && ! is_string($unitId)) {
                            continue;
                        }
                        setPermissionsTeamId($unitId);
                        if (method_exists($device, 'unsetRelation')) {
                            $device->unsetRelation('roles');
                            $device->unsetRelation('permissions');
                        }
                        try {
                            if ($device->hasPermissionTo($required)) {
                                return true;
                            }
                        } catch (\Throwable) {
                            continue;
                        }
                    }
                } finally {
                    setPermissionsTeamId($previousTeamId);
                }
            }
        }

        return false;
    }
}
