<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Eloquent;

use Idei\Usim\Contracts\Repositories\PermissionRepositoryInterface;
use Idei\Usim\DTOs\Persistence\PermissionRecord;
use Idei\Usim\Persistence\Support\AccessControlCollectionEvaluator;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Eloquent-backed PermissionRepositoryInterface adapter wrapping Spatie Permission.
 */
class EloquentPermissionRepository implements PermissionRepositoryInterface
{
    public function all(?string $guardName = null): array
    {
        $query = Permission::query()->orderBy('name')->orderBy('guard_name');
        if ($guardName !== null && trim($guardName) !== '') {
            $query->where('guard_name', trim($guardName));
        }

        $records = [];
        /** @var Permission $model */
        foreach ($query->get() as $model) {
            $records[] = $this->toRecord($model);
        }

        return $records;
    }

    public function find(int|string $idOrName, ?string $guardName = null): ?PermissionRecord
    {
        $model = $this->findModel($idOrName, $guardName);

        return $model !== null ? $this->toRecord($model) : null;
    }

    public function findByName(string $name, string $guardName = 'web'): ?PermissionRecord
    {
        $normalizedName = trim($name);
        if ($normalizedName === '') {
            return null;
        }

        $normalizedGuard = trim($guardName) !== '' ? trim($guardName) : 'web';

        /** @var Permission|null $found */
        $found = Permission::query()
            ->where('name', $normalizedName)
            ->where('guard_name', $normalizedGuard)
            ->first();

        return $found !== null ? $this->toRecord($found) : null;
    }

    public function ensure(string $name, string $guardName = 'web'): array
    {
        $normalizedName = trim($name);
        if ($normalizedName === '') {
            throw new \InvalidArgumentException('Permission name cannot be empty.');
        }

        $normalizedGuard = trim($guardName) !== '' ? trim($guardName) : 'web';

        /** @var Permission $model */
        $model = Permission::query()->firstOrCreate([
            'name' => $normalizedName,
            'guard_name' => $normalizedGuard,
        ]);

        $created = $model->wasRecentlyCreated;
        if ($created) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        return [
            'record' => $this->toRecord($model),
            'created' => $created,
        ];
    }

    public function upsert(PermissionRecord $permission): PermissionRecord
    {
        return $this->ensure($permission->name, $permission->guardName)['record'];
    }

    public function delete(int|string $idOrName, ?string $guardName = null): bool
    {
        $model = $this->findModel($idOrName, $guardName);
        if ($model === null) {
            return false;
        }

        $pivotTable = config('permission.table_names.role_has_permissions', 'role_has_permissions');
        $resolvedPivot = is_string($pivotTable) && trim($pivotTable) !== '' ? $pivotTable : 'role_has_permissions';

        DB::transaction(static function () use ($model, $resolvedPivot): void {
            DB::table($resolvedPivot)->where('permission_id', $model->getKey())->delete();
            $model->delete();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return true;
    }

    private function findModel(int|string $idOrName, ?string $guardName = null): ?Permission
    {
        $targetGuard = $guardName !== null && trim($guardName) !== '' ? trim($guardName) : null;

        if (is_int($idOrName) || ctype_digit($idOrName)) {
            $query = Permission::query()->whereKey((int) $idOrName);
            if ($targetGuard !== null) {
                $query->where('guard_name', $targetGuard);
            }

            /** @var Permission|null $byId */
            $byId = $query->first();
            if ($byId !== null) {
                return $byId;
            }
        }

        $parsed = AccessControlCollectionEvaluator::parseCompositeKey($idOrName, $targetGuard);
        if ($parsed['name'] === '') {
            return null;
        }

        $query = Permission::query()
            ->where('name', $parsed['name'])
            ->orderBy('name')
            ->orderBy('guard_name');

        if ($parsed['guard'] !== null) {
            $query->where('guard_name', $parsed['guard']);
        }

        /** @var Permission|null $found */
        $found = $query->first();

        return $found;
    }

    private function toRecord(Permission $model): PermissionRecord
    {
        $rawKey = $model->getKey();

        return new PermissionRecord(
            name: (string) $model->name,
            guardName: (string) $model->guard_name,
            id: is_numeric($rawKey) ? (int) $rawKey : 0,
        );
    }
}
