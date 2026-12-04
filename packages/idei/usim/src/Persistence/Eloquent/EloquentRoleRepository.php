<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Eloquent;

use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Persistence\Support\AccessControlCollectionEvaluator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Eloquent-backed RoleRepositoryInterface adapter unifying UsimRole, UsimRoleSetting, and Spatie permissions.
 */
class EloquentRoleRepository implements RoleRepositoryInterface
{
    public function all(?string $guardName = null): array
    {
        $query = UsimRole::query()->with(['usimSetting', 'permissions']);
        if ($guardName !== null && trim($guardName) !== '') {
            $query->where('guard_name', trim($guardName));
        }

        $records = [];
        /** @var UsimRole $model */
        foreach ($query->get() as $model) {
            $records[] = $this->toRecord($model);
        }

        return AccessControlCollectionEvaluator::sortRoles($records, $guardName);
    }

    public function find(int|string $idOrName, ?string $guardName = null): ?RoleRecord
    {
        $model = $this->findModel($idOrName, $guardName);

        return $model !== null ? $this->toRecord($model) : null;
    }

    public function findByName(string $name, string $guardName = 'web'): ?RoleRecord
    {
        $normalizedName = trim($name);
        if ($normalizedName === '') {
            return null;
        }

        $normalizedGuard = trim($guardName) !== '' ? trim($guardName) : 'web';

        /** @var UsimRole|null $found */
        $found = UsimRole::query()
            ->with(['usimSetting', 'permissions'])
            ->where('name', $normalizedName)
            ->where('guard_name', $normalizedGuard)
            ->first();

        return $found !== null ? $this->toRecord($found) : null;
    }

    public function upsert(RoleRecord $role): RoleRecord
    {
        $name = trim($role->name);
        if ($name === '') {
            throw new \InvalidArgumentException('Role name cannot be empty.');
        }

        $guard = trim($role->guardName) !== '' ? trim($role->guardName) : 'web';
        $homeScreen = trim($role->homeScreen) !== '' ? trim($role->homeScreen) : 'home';

        /** @var UsimRole|null $existing */
        $existing = UsimRole::query()
            ->where('name', $name)
            ->where('guard_name', $guard)
            ->first();

        if ($existing === null) {
            $model = UsimRole::createWithHome($name, $homeScreen, $role->priority, $guard);
            $initialCandidates = array_merge($role->permissionNames, $role->permissionIds);
            if ($initialCandidates !== []) {
                $permissions = $this->resolvePermissionsForGuard($initialCandidates, $guard);
                $model->syncPermissions($permissions);
            }
        } else {
            $existing->usimSetting()->updateOrCreate([], [
                'home_screen' => $homeScreen,
                'priority' => $role->priority,
            ]);
            $existing->unsetRelation('usimSetting');
            $model = $existing;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $model->load(['usimSetting', 'permissions']);

        return $this->toRecord($model);
    }

    public function syncPermissions(int|string $roleIdOrName, array $permissionIdsOrNames, ?string $guardName = null): ?RoleRecord
    {
        $model = $this->findModel($roleIdOrName, $guardName);
        if ($model === null) {
            return null;
        }

        $permissions = $this->resolvePermissionsForGuard($permissionIdsOrNames, (string) $model->guard_name);
        $model->syncPermissions($permissions);
        $model->unsetRelation('permissions');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $model->load(['usimSetting', 'permissions']);

        return $this->toRecord($model);
    }

    public function delete(int|string $idOrName, ?string $guardName = null): bool
    {
        $model = $this->findModel($idOrName, $guardName);
        if ($model === null) {
            return false;
        }

        $model->syncPermissions([]);
        $model->usimSetting()->delete();
        $model->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return true;
    }

    private function findModel(int|string $idOrName, ?string $guardName = null): ?UsimRole
    {
        $targetGuard = $guardName !== null && trim($guardName) !== '' ? trim($guardName) : null;

        if (is_int($idOrName) || ctype_digit($idOrName)) {
            $query = UsimRole::query()->with(['usimSetting', 'permissions'])->whereKey((int) $idOrName);
            if ($targetGuard !== null) {
                $query->where('guard_name', $targetGuard);
            }

            /** @var UsimRole|null $byId */
            $byId = $query->first();
            if ($byId !== null) {
                return $byId;
            }
        }

        $parsed = AccessControlCollectionEvaluator::parseCompositeKey($idOrName, $targetGuard);
        if ($parsed['name'] === '') {
            return null;
        }

        $query = UsimRole::query()
            ->with(['usimSetting', 'permissions'])
            ->where('name', $parsed['name']);

        if ($parsed['guard'] !== null) {
            $query->where('guard_name', $parsed['guard']);
        }

        /** @var UsimRole|null $found */
        $found = $query->first();

        return $found;
    }

    /**
     * @param  array<int, int|string>  $candidates
     * @return EloquentCollection<int, Permission>
     */
    private function resolvePermissionsForGuard(array $candidates, string $guardName): EloquentCollection
    {
        $numericIds = [];
        $names = [];

        foreach ($candidates as $candidate) {
            if (is_int($candidate) || ctype_digit($candidate)) {
                $id = (int) $candidate;
                if ($id > 0) {
                    $numericIds[] = $id;
                }

                continue;
            }

            $parsed = AccessControlCollectionEvaluator::parseCompositeKey($candidate);
            if ($parsed['name'] !== '' && ($parsed['guard'] === null || $parsed['guard'] === $guardName)) {
                $names[] = $parsed['name'];
            }
        }

        if ($numericIds === [] && $names === []) {
            /** @var EloquentCollection<int, Permission> $empty */
            $empty = new EloquentCollection;

            return $empty;
        }

        return Permission::query()
            ->where('guard_name', $guardName)
            ->where(static function (Builder $nested) use ($numericIds, $names): void {
                if ($numericIds !== []) {
                    $nested->whereIn('id', array_values(array_unique($numericIds)));
                }
                if ($names !== []) {
                    $nested->orWhereIn('name', array_values(array_unique($names)));
                }
            })
            ->get();
    }

    private function toRecord(UsimRole $model): RoleRecord
    {
        $model->loadMissing(['usimSetting', 'permissions']);

        /** @var array<int, array{name: string, id: int}> $pairs */
        $pairs = [];
        /** @var Permission $perm */
        foreach ($model->permissions as $perm) {
            $permKey = $perm->getKey();
            $pairs[] = [
                'name' => (string) $perm->name,
                'id' => is_numeric($permKey) ? (int) $permKey : 0,
            ];
        }

        usort($pairs, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
        $roleKey = $model->getKey();

        return new RoleRecord(
            name: (string) $model->name,
            guardName: (string) $model->guard_name,
            homeScreen: (string) $model->home_screen,
            priority: (int) $model->priority,
            permissionNames: array_column($pairs, 'name'),
            permissionIds: array_column($pairs, 'id'),
            id: is_numeric($roleKey) ? (int) $roleKey : 0,
        );
    }
}
