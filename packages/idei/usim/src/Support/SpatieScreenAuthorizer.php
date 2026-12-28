<?php

namespace Idei\Usim\Support;

use Idei\Usim\Contracts\AuthorizableActorInterface;
use Idei\Usim\Contracts\Repositories\UnitRepositoryInterface;
use Idei\Usim\Contracts\ScreenAuthorizerInterface;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\Models\UsimUnit;

class SpatieScreenAuthorizer implements ScreenAuthorizerInterface
{
    public function __construct(
        private readonly ?UnitRepositoryInterface $units = null,
    ) {}

    public function can(?object $actor, string $permission, mixed $unit = null): bool
    {
        if ($actor === null) {
            return false;
        }

        if (DeviceDelegatedContext::isDelegatedPersonalRequest()) {
            $delegatedDevice = DeviceDelegatedContext::activeDevice();
            if ($delegatedDevice === null || ! $delegatedDevice->allowsDelegatedScope($permission)) {
                return false;
            }
        }

        if ($this->isActorRoot($actor)) {
            return true;
        }

        if ($unit === null) {
            $unit = UIStateManager::getActiveUnit();
        }

        $targetUnitId = $this->resolveUnitId($unit);

        if ($targetUnitId !== null && function_exists('getPermissionsTeamId') && function_exists('setPermissionsTeamId')) {
            $previousTeamId = getPermissionsTeamId();
            $teamChanged = $previousTeamId !== $targetUnitId;
            try {
                setPermissionsTeamId($targetUnitId);
                if ($teamChanged) {
                    $this->clearActorPermissionRelations($actor);
                }

                return $this->checkActorPermission($actor, $permission);
            } finally {
                setPermissionsTeamId($previousTeamId);
                if ($teamChanged) {
                    $this->clearActorPermissionRelations($actor);
                }
            }
        }

        return $this->checkActorPermission($actor, $permission);
    }

    public function hasRole(?object $actor, string|array $roles, mixed $unit = null): bool
    {
        if ($actor === null) {
            return false;
        }

        if ($this->isActorRoot($actor)) {
            return true;
        }

        if ($unit === null) {
            $unit = UIStateManager::getActiveUnit();
        }

        $targetUnitId = $this->resolveUnitId($unit);

        if ($targetUnitId !== null && function_exists('getPermissionsTeamId') && function_exists('setPermissionsTeamId')) {
            $previousTeamId = getPermissionsTeamId();
            $teamChanged = $previousTeamId !== $targetUnitId;
            try {
                setPermissionsTeamId($targetUnitId);
                if ($teamChanged) {
                    $this->clearActorPermissionRelations($actor);
                }

                return $this->checkActorRole($actor, $roles);
            } finally {
                setPermissionsTeamId($previousTeamId);
                if ($teamChanged) {
                    $this->clearActorPermissionRelations($actor);
                }
            }
        }

        return $this->checkActorRole($actor, $roles);
    }

    protected function clearActorPermissionRelations(object $actor): void
    {
        if (method_exists($actor, 'unsetRelation')) {
            /** @var callable $unset */
            $unset = [$actor, 'unsetRelation'];
            $unset('roles');
            $unset('permissions');
        }
    }

    protected function isActorRoot(object $actor): bool
    {
        if ($actor instanceof AuthorizableActorInterface) {
            return $actor->isRoot();
        }

        if (method_exists($actor, 'isRoot')) {
            /** @var callable $callable */
            $callable = [$actor, 'isRoot'];

            return (bool) $callable();
        }

        return false;
    }

    protected function checkActorPermission(object $actor, string $permission): bool
    {
        try {
            if ($actor instanceof AuthorizableActorInterface) {
                return $actor->hasPermissionTo($permission);
            }

            if (method_exists($actor, 'hasPermissionTo')) {
                /** @var callable $callable */
                $callable = [$actor, 'hasPermissionTo'];

                return (bool) $callable($permission);
            }
        } catch (\Throwable) {
            return false;
        }

        return false;
    }

    /**
     * @param  string|array<int, string>  $roles
     */
    protected function checkActorRole(object $actor, string|array $roles): bool
    {
        if ($actor instanceof AuthorizableActorInterface) {
            return $actor->hasAnyRole($roles);
        }

        if (method_exists($actor, 'hasAnyRole')) {
            /** @var callable $callable */
            $callable = [$actor, 'hasAnyRole'];

            return (bool) $callable($roles);
        }

        if (method_exists($actor, 'hasRole')) {
            /** @var callable $callable */
            $callable = [$actor, 'hasRole'];

            return (bool) $callable($roles);
        }

        return false;
    }

    protected function resolveUnitId(mixed $unit): int|string|null
    {
        if ($unit instanceof UnitRecord) {
            return $unit->id ?? $unit->slug;
        }

        if ($unit instanceof UsimUnit) {
            return $unit->id;
        }

        if (is_int($unit)) {
            return $unit;
        }

        if (is_string($unit) && $unit !== '') {
            $repository = $this->units ?? app(UnitRepositoryInterface::class);
            $found = $repository->findBySlug($unit);

            return $found?->id;
        }

        return null;
    }
}
