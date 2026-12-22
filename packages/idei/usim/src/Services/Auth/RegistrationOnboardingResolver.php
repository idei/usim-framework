<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Auth;

use Idei\Usim\DTOs\Persistence\UserInvitationRecord;
use Idei\Usim\Support\Config\RegistrationMode;
use Idei\Usim\Support\UsimConfig;

/**
 * Resolves the target unit and initial roles for self-registering users according
 * to `config('usim.units')` policy and optional pre-registration invitations.
 */
final class RegistrationOnboardingResolver
{
    /**
     * Resolve `[unitSlug, roles]` for a self-registration submission from the Register screen.
     *
     * @return array{unit: string, roles: list<string>}
     */
    public static function resolveForSelfRegistration(?UserInvitationRecord $invitation = null): array
    {
        $policy = UsimConfig::unitsPolicy();

        if ($invitation instanceof UserInvitationRecord) {
            $invitedUnit = trim($invitation->unitSlug) !== '' ? trim($invitation->unitSlug) : 'main';

            return [
                'unit' => $policy->enabled ? $invitedUnit : 'main',
                'roles' => self::cleanRoles($invitation->roles, self::defaultRegisteringRole()),
            ];
        }

        if (! $policy->enabled) {
            return [
                'unit' => 'main',
                'roles' => [self::defaultRegisteringRole()],
            ];
        }

        if ($policy->registrationMode === RegistrationMode::DIRECT) {
            return [
                'unit' => $policy->defaultUnit,
                'roles' => [$policy->defaultDirectRole],
            ];
        }

        return [
            'unit' => 'lobby',
            'roles' => [self::defaultRegisteringRole()],
        ];
    }

    /**
     * Resolve effective `[unitSlug, roles]` for `RegisterActionInterface` callers when
     * explicit `$unit` or `$roles` may or may not have been passed.
     *
     * @param  array<int, string>  $requestedRoles
     * @return array{unit: string, roles: list<string>}
     */
    public static function resolveTargetAssignment(?string $requestedUnit, array $requestedRoles): array
    {
        $defaultRegisteringRole = self::defaultRegisteringRole();
        $policy = UsimConfig::unitsPolicy();
        $cleanRoles = self::cleanRoles($requestedRoles, '');
        $explicitUnit = $requestedUnit !== null && trim($requestedUnit) !== '' ? trim($requestedUnit) : null;

        if (! $policy->enabled) {
            return [
                'unit' => $explicitUnit ?? 'main',
                'roles' => $cleanRoles !== [] ? $cleanRoles : [$defaultRegisteringRole],
            ];
        }

        $isDefaultSelfRegRoles = $cleanRoles === [] || $cleanRoles === [$defaultRegisteringRole];

        if ($explicitUnit !== null) {
            $roles = $cleanRoles !== []
                ? $cleanRoles
                : ($explicitUnit === 'lobby' ? [$defaultRegisteringRole] : [$policy->defaultDirectRole]);

            return [
                'unit' => $explicitUnit,
                'roles' => $roles,
            ];
        }

        if ($isDefaultSelfRegRoles) {
            if ($policy->registrationMode === RegistrationMode::DIRECT) {
                return [
                    'unit' => $policy->defaultUnit,
                    'roles' => [$policy->defaultDirectRole],
                ];
            }

            return [
                'unit' => 'lobby',
                'roles' => [$defaultRegisteringRole],
            ];
        }

        return [
            'unit' => $policy->registrationMode === RegistrationMode::DIRECT ? $policy->defaultUnit : 'main',
            'roles' => $cleanRoles,
        ];
    }

    public static function defaultRegisteringRole(): string
    {
        $configured = config('usim.default_registering_role', 'registered');

        return is_string($configured) && trim($configured) !== '' ? trim($configured) : 'registered';
    }

    /**
     * @param  array<int, string>  $roles
     * @return list<string>
     */
    private static function cleanRoles(array $roles, string $fallback): array
    {
        $unique = [];
        foreach ($roles as $role) {
            if (is_string($role) && trim($role) !== '') {
                $unique[trim($role)] = true;
            }
        }

        if ($unique !== []) {
            return array_keys($unique);
        }

        return $fallback !== '' ? [$fallback] : [];
    }
}
