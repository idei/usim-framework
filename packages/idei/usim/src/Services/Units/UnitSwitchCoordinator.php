<?php

declare(strict_types=1);

namespace Idei\Usim\Services\Units;

use Idei\Usim\Contracts\UnitContextResolverInterface;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Screen;
use Idei\Usim\Support\UIStateManager;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;

/**
 * Shared DRY coordinator for unit-context dropdowns and smart navigation on unit switches.
 */
final class UnitSwitchCoordinator
{
    public static function shouldStayOnCurrentScreen(string $newUnitSlug): bool
    {
        $currentScreen = UIStateManager::getClientCurrentScreenClass();
        if (! is_string($currentScreen)
            || $currentScreen === ''
            || ! class_exists($currentScreen)
            || ! is_subclass_of($currentScreen, Screen::class)
        ) {
            return false;
        }

        if ($currentScreen::$visibility !== Visibility::AUTHENTICATED) {
            return false;
        }

        try {
            return (bool) $currentScreen::checkAccess()['allowed'];
        } catch (\Throwable) {
            return false;
        }
    }

    public static function resolveUnitIcon(UsimUnit|UnitRecord $unit, string $fallback = 'layout-grid'): string
    {
        return $unit->resolvedIcon($fallback);
    }

    public static function formatUserRolesForUnit(?Authenticatable $user, string $unitSlug): string
    {
        if ($user === null) {
            return '';
        }

        try {
            /** @var UnitContextResolverInterface $resolver */
            $resolver = app(UnitContextResolverInterface::class);
            $unitsWithRoles = $resolver->userUnitsWithRoles($user);
            $roles = $unitsWithRoles[$unitSlug] ?? [];
        } catch (\Throwable) {
            return '';
        }

        if ($roles === []) {
            return '';
        }

        $labels = [];
        foreach ($roles as $roleName) {
            $key = "role.{$roleName}.name";
            $translated = t($key);
            $labels[] = $translated !== '' && $translated !== $key ? $translated : ucfirst($roleName);
        }

        return implode(', ', $labels);
    }

    public static function countPendingInvitationsForAuthenticatedUser(): int
    {
        $authId = Auth::id();
        if (! is_int($authId) && ! is_string($authId)) {
            return 0;
        }

        try {
            /** @var UnitInvitationService $service */
            $service = app(UnitInvitationService::class);

            return $service->countIncomingForUser($authId);
        } catch (\Throwable) {
            return 0;
        }
    }
}
