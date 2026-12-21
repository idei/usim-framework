<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Eloquent;

use Idei\Usim\Contracts\Repositories\RoleRepositoryInterface;
use Idei\Usim\DTOs\Persistence\RoleRecord;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Persistence\Support\AccessControlCollectionEvaluator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Eloquent-backed RoleRepositoryInterface adapter unifying UsimRole, UsimRoleSetting, unit scopes, and Spatie permissions.
 */
class EloquentRoleRepository implements RoleRepositoryInterface
{
    public function all(?string $guardName = null): array
    {
        $query = UsimRole::query()->with(['usimSetting', 'permissions']);
        $this->applyGlobalScope($query);

        if ($guardName !== null && trim($guardName) !== '') {
            $query->where('guard_name', trim($guardName));
        }

        $records = [];
        /** @var UsimRole $model */
        foreach ($query->get() as $model) {
            $records[] = $this->toRecord($model, null);
        }

        return AccessControlCollectionEvaluator::sortRoles($records, $guardName);
    }

    public function allForUnit(int|string $unitIdOrSlug, ?string $guardName = 'web', bool $includeGlobal = true): array
    {
        [$unitId, $unitSlug] = $this->resolveUnitPair($unitIdOrSlug);
        if ($unitId === null) {
            return $includeGlobal ? $this->all($guardName) : [];
        }

        $teamKey = $this->teamForeignKey();
        if (! $this->hasTeamColumn()) {
            return $includeGlobal ? $this->all($guardName) : [];
        }

        $query = UsimRole::query()->with(['usimSetting', 'permissions']);
        if ($guardName !== null && trim($guardName) !== '') {
            $query->where('guard_name', trim($guardName));
        }

        if ($includeGlobal) {
            $query->where(static function (Builder $nested) use ($teamKey, $unitId): void {
                $nested->where($teamKey, $unitId)->orWhereNull($teamKey);
            });
        } else {
            $query->where($teamKey, $unitId);
        }

        $records = [];
        /** @var UsimRole $model */
        foreach ($query->get() as $model) {
            $rawUnit = $model->getAttribute($teamKey);
            $records[] = $this->toRecord($model, is_numeric($rawUnit) ? $unitSlug : null);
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
        $query = UsimRole::query()
            ->with(['usimSetting', 'permissions'])
            ->where('name', $normalizedName)
            ->where('guard_name', $normalizedGuard);

        $this->applyGlobalScope($query);

        /** @var UsimRole|null $found */
        $found = $query->first();

        return $found !== null ? $this->toRecord($found, null) : null;
    }

    public function findByNameForUnit(
        string $name,
        int|string $unitIdOrSlug,
        string $guardName = 'web',
        bool $fallbackToGlobal = false,
    ): ?RoleRecord {
        $normalizedName = trim($name);
        if ($normalizedName === '') {
            return null;
        }

        $normalizedGuard = trim($guardName) !== '' ? trim($guardName) : 'web';
        [$unitId, $unitSlug] = $this->resolveUnitPair($unitIdOrSlug);

        if ($unitId !== null && $this->hasTeamColumn()) {
            $teamKey = $this->teamForeignKey();
            /** @var UsimRole|null $unitFound */
            $unitFound = UsimRole::query()
                ->with(['usimSetting', 'permissions'])
                ->where('name', $normalizedName)
                ->where('guard_name', $normalizedGuard)
                ->where($teamKey, $unitId)
                ->first();

            if ($unitFound !== null) {
                return $this->toRecord($unitFound, $unitSlug);
            }
        }

        return $fallbackToGlobal ? $this->findByName($normalizedName, $normalizedGuard) : null;
    }

    public function upsert(RoleRecord $role): RoleRecord
    {
        $name = trim($role->name);
        if ($name === '') {
            throw new \InvalidArgumentException('Role name cannot be empty.');
        }

        $guard = trim($role->guardName) !== '' ? trim($role->guardName) : 'web';
        $homeScreen = trim($role->homeScreen) !== '' ? trim($role->homeScreen) : 'home';
        [$unitId, $unitSlug] = $this->resolveRoleUnitTarget($role);

        $query = UsimRole::query()
            ->where('name', $name)
            ->where('guard_name', $guard);

        if ($this->hasTeamColumn()) {
            $teamKey = $this->teamForeignKey();
            if ($unitId !== null) {
                $query->where($teamKey, $unitId);
            } else {
                $query->whereNull($teamKey);
            }
        }

        /** @var UsimRole|null $existing */
        $existing = $query->first();

        if ($existing === null) {
            $model = UsimRole::createWithHome($name, $homeScreen, $role->priority, $guard, $unitId);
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

        return $this->toRecord($model, $unitId !== null ? $unitSlug : null);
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

        if ($this->hasTeamColumn()) {
            $teamKey = $this->teamForeignKey();
            if ($parsed['unit'] !== null) {
                [$unitId] = $this->resolveUnitPair($parsed['unit']);
                if ($unitId === null) {
                    return null;
                }
                $query->where($teamKey, $unitId);
            } else {
                $query->whereNull($teamKey);
            }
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

    private function toRecord(UsimRole $model, ?string $knownUnitSlug = null): RoleRecord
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

        $unitId = null;
        $unitSlug = null;
        if ($this->hasTeamColumn()) {
            $rawUnit = $model->getAttribute($this->teamForeignKey());
            if (is_numeric($rawUnit)) {
                $unitId = (int) $rawUnit;
                if ($knownUnitSlug !== null) {
                    $unitSlug = $knownUnitSlug;
                } elseif (Schema::hasTable('usim_units')) {
                    $foundSlug = UsimUnit::query()->whereKey($unitId)->value('slug');
                    $unitSlug = is_string($foundSlug) && $foundSlug !== '' ? $foundSlug : null;
                }
            }
        }

        return new RoleRecord(
            name: (string) $model->name,
            guardName: (string) $model->guard_name,
            homeScreen: (string) $model->home_screen,
            priority: (int) $model->priority,
            permissionNames: array_column($pairs, 'name'),
            permissionIds: array_column($pairs, 'id'),
            id: is_numeric($roleKey) ? (int) $roleKey : 0,
            unitId: $unitId,
            unitSlug: $unitSlug,
        );
    }

    /**
     * @param  Builder<UsimRole>  $query
     */
    private function applyGlobalScope(Builder $query): void
    {
        if ($this->hasTeamColumn()) {
            $query->whereNull($this->teamForeignKey());
        }
    }

    /**
     * @return array{0: ?int, 1: ?string}
     */
    private function resolveRoleUnitTarget(RoleRecord $role): array
    {
        if ($role->isGlobal()) {
            return [null, null];
        }

        if ($role->unitId !== null) {
            return $this->resolveUnitPair($role->unitId);
        }

        return $role->unitSlug !== null ? $this->resolveUnitPair($role->unitSlug) : [null, null];
    }

    /**
     * @return array{0: ?int, 1: ?string}
     */
    private function resolveUnitPair(int|string $unitIdOrSlug): array
    {
        if (! Schema::hasTable('usim_units')) {
            if (is_int($unitIdOrSlug) || ctype_digit((string) $unitIdOrSlug)) {
                return [(int) $unitIdOrSlug, null];
            }

            return [null, trim((string) $unitIdOrSlug)];
        }

        if (is_int($unitIdOrSlug) || ctype_digit((string) $unitIdOrSlug)) {
            /** @var UsimUnit|null $byId */
            $byId = UsimUnit::query()->find((int) $unitIdOrSlug);
            if ($byId !== null) {
                $key = $byId->getKey();

                return [is_int($key) || is_numeric($key) ? (int) $key : null, (string) $byId->slug];
            }
        }

        $slug = trim((string) $unitIdOrSlug);
        if ($slug === '') {
            return [null, null];
        }

        /** @var UsimUnit|null $bySlug */
        $bySlug = UsimUnit::query()->where('slug', $slug)->first();
        if ($bySlug === null) {
            return [null, null];
        }

        $key = $bySlug->getKey();

        return [is_int($key) || is_numeric($key) ? (int) $key : null, (string) $bySlug->slug];
    }

    private function hasTeamColumn(): bool
    {
        return (bool) config('permission.teams', false) && Schema::hasColumn('roles', $this->teamForeignKey());
    }

    private function teamForeignKey(): string
    {
        $raw = config('permission.column_names.team_foreign_key', 'usim_unit_id');

        return is_string($raw) && $raw !== '' ? $raw : 'usim_unit_id';
    }
}
