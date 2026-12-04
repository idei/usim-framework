<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Eloquent;

use Idei\Usim\Contracts\PairableActorInterface;
use Idei\Usim\Contracts\Repositories\DeviceRepositoryInterface;
use Idei\Usim\DTOs\Persistence\DeviceRecord;
use Idei\Usim\Models\UsimDevice;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Persistence\Support\ActorCollectionEvaluator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\PermissionRegistrar;

/**
 * Eloquent-backed DeviceRepositoryInterface adapter wrapping UsimDevice (or custom configured Device model).
 */
class EloquentDeviceRepository implements DeviceRepositoryInterface
{
    public function all(string $search = '', string $sortBy = 'name', string $sortDirection = 'asc'): array
    {
        $query = $this->newQuery();
        $term = trim($search);

        if ($term !== '') {
            $this->applySearch($query, $term);
        }

        $direction = strtolower(trim($sortDirection)) === 'desc' ? 'desc' : 'asc';
        $column = in_array($sortBy, ['id', 'name', 'created_at', 'updated_at'], true) ? $sortBy : 'name';
        $query->orderBy($column, $direction);

        $records = [];
        /** @var UsimDevice $model */
        foreach ($query->get() as $model) {
            $records[] = $this->toRecord($model);
        }

        return $records;
    }

    public function find(int|string $id): ?DeviceRecord
    {
        $model = $this->findModel($id);

        return $model !== null ? $this->toRecord($model) : null;
    }

    public function findByName(string $name): ?DeviceRecord
    {
        $normalized = trim($name);
        if ($normalized === '') {
            return null;
        }

        /** @var UsimDevice|null $found */
        $found = $this->newQuery()->where('name', $normalized)->first();

        return $found !== null ? $this->toRecord($found) : null;
    }

    public function findByToken(string $token): ?DeviceRecord
    {
        $needle = trim($token);
        if ($needle === '') {
            return null;
        }

        if (class_exists(PersonalAccessToken::class)) {
            $tokenModel = PersonalAccessToken::findToken($needle);
            if ($tokenModel !== null && $tokenModel->tokenable instanceof UsimDevice) {
                return $this->toRecord($tokenModel->tokenable);
            }
        }

        /** @var UsimDevice|null $byColumn */
        $byColumn = $this->newQuery()->where('device_token', $needle)->first();

        return $byColumn !== null ? $this->toRecord($byColumn) : null;
    }

    public function first(): ?DeviceRecord
    {
        /** @var UsimDevice|null $first */
        $first = $this->newQuery()->orderBy('id')->first();

        return $first !== null ? $this->toRecord($first) : null;
    }

    public function upsert(DeviceRecord $device): DeviceRecord
    {
        $name = trim($device->name);
        if ($name === '') {
            throw new \InvalidArgumentException('Device name cannot be empty.');
        }

        return DB::transaction(function () use ($device, $name): DeviceRecord {
            $model = $device->id !== null ? $this->findModel($device->id) : null;

            if (! ($model instanceof UsimDevice)) {
                $model = $this->newModel();
            }

            $model->name = $name;
            if ($device->specs !== null || ! $model->exists) {
                $model->specs = $device->specs;
            }
            if ($device->pairingPin !== null) {
                $model->pairing_pin = $device->pairingPin;
            }
            if ($device->deviceToken !== null) {
                $model->device_token = $device->deviceToken;
            }
            $model->save();

            $unitIds = $this->resolveUnitIds($device);
            $model->usimUnits()->sync($unitIds);
            $this->syncDeviceRoles($model, ActorCollectionEvaluator::normalizeStringList($device->roles), $unitIds);

            $rawKey = $model->getKey();
            /** @var UsimDevice $fresh */
            $fresh = (is_int($rawKey) || is_string($rawKey))
                ? ($this->findModel($rawKey) ?? $model)
                : $model;

            return $this->toRecord($fresh);
        });
    }

    public function savePairingCredentials(int|string $id, string $pin, string $deviceToken): ?DeviceRecord
    {
        $model = $this->findModel($id);
        if ($model === null) {
            return null;
        }

        $model->pairing_pin = trim($pin);
        if (trim($deviceToken) !== '') {
            $model->device_token = trim($deviceToken);
        }
        $model->save();

        $rawKey = $model->getKey();
        /** @var UsimDevice $fresh */
        $fresh = (is_int($rawKey) || is_string($rawKey))
            ? ($this->findModel($rawKey) ?? $model)
            : $model;

        return $this->toRecord($fresh);
    }

    public function clearPairingCredentials(int|string $id): bool
    {
        $model = $this->findModel($id);
        if ($model === null) {
            return false;
        }

        $model->tokens()->delete();
        $model->device_token = null;
        $model->pairing_pin = null;
        $model->save();

        return true;
    }

    public function delete(int|string $id): bool
    {
        $model = $this->findModel($id);
        if ($model === null) {
            return false;
        }

        return DB::transaction(static function () use ($model): bool {
            $model->tokens()->delete();
            $model->usimUnits()->detach();

            return (bool) $model->delete();
        });
    }

    public function findAuthenticatable(int|string $id): ?PairableActorInterface
    {
        return $this->findModel($id);
    }

    /**
     * @return list<int>
     */
    private function resolveUnitIds(DeviceRecord $device): array
    {
        $numericIds = [];
        $slugs = $device->unitSlugs;

        foreach ($device->unitIds as $candidate) {
            if (is_int($candidate) || ctype_digit($candidate)) {
                $id = (int) $candidate;
                if ($id > 0) {
                    $numericIds[] = $id;
                }
            } elseif (trim($candidate) !== '') {
                $slugs[] = trim($candidate);
            }
        }

        if ($slugs !== []) {
            $slugIds = UsimUnit::query()
                ->whereIn('slug', array_values(array_unique($slugs)))
                ->pluck('id')
                ->all();

            foreach ($slugIds as $rawId) {
                if (is_numeric($rawId)) {
                    $numericIds[] = (int) $rawId;
                }
            }
        }

        return array_values(array_unique($numericIds));
    }

    /**
     * @param  list<string>  $roles
     * @param  list<int>  $unitIds
     */
    private function syncDeviceRoles(UsimDevice $model, array $roles, array $unitIds): void
    {
        $rawTable = config('permission.table_names.model_has_roles', 'model_has_roles');
        $pivotTable = is_string($rawTable) && $rawTable !== '' ? $rawTable : 'model_has_roles';
        $rawMorphKey = config('permission.column_names.model_morph_key', 'model_id');
        $morphKey = is_string($rawMorphKey) && $rawMorphKey !== '' ? $rawMorphKey : 'model_id';

        DB::table($pivotTable)
            ->where('model_type', $model->getMorphClass())
            ->where($morphKey, $model->getKey())
            ->delete();

        if ($roles === []) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return;
        }

        foreach ($roles as $roleName) {
            UsimRole::findOrCreate($roleName, 'device');
        }

        $targets = ((bool) config('permission.teams', false) && $unitIds !== []) ? $unitIds : [null];
        $previousTeamId = function_exists('getPermissionsTeamId') ? getPermissionsTeamId() : null;

        try {
            foreach ($targets as $targetUnitId) {
                if ($targetUnitId !== null && function_exists('setPermissionsTeamId')) {
                    setPermissionsTeamId($targetUnitId);
                }
                $model->unsetRelation('roles');
                $model->syncRoles($roles);
            }
        } finally {
            if (function_exists('setPermissionsTeamId')) {
                setPermissionsTeamId($previousTeamId);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    private function toRecord(UsimDevice $model): DeviceRecord
    {
        $model->loadMissing(['tokens', 'roles', 'globalRoles', 'usimUnits']);

        $unitIds = [];
        $unitSlugs = [];
        foreach ($model->usimUnits as $unit) {
            $rawId = $unit->getKey();
            if (is_numeric($rawId)) {
                $unitIds[] = (int) $rawId;
            }
            $unitSlugs[] = (string) $unit->slug;
        }

        $roleSource = $model->roles->isNotEmpty() ? $model->roles : $model->globalRoles;
        $roles = ActorCollectionEvaluator::normalizeStringList($roleSource->pluck('name')->all());
        $rawId = $model->getKey();

        return new DeviceRecord(
            name: (string) $model->name,
            unitIds: $unitIds,
            unitSlugs: $unitSlugs,
            roles: $roles,
            pairingPin: is_string($model->pairing_pin) && $model->pairing_pin !== '' ? $model->pairing_pin : null,
            deviceToken: is_string($model->device_token) && $model->device_token !== '' ? $model->device_token : null,
            hasSanctumTokens: $model->tokens->isNotEmpty(),
            specs: is_array($model->specs) ? $model->specs : null,
            id: is_numeric($rawId) ? (int) $rawId : (is_string($rawId) ? $rawId : null),
        );
    }

    /**
     * @param  Builder<UsimDevice>  $query
     */
    private function applySearch(Builder $query, string $term): void
    {
        $table = $query->getModel()->getTable();

        $query->where(static function (Builder $nested) use ($table, $term): void {
            $nested->where("{$table}.name", 'like', "%{$term}%")
                ->orWhereHas('usimUnits', static function (Builder $unitQuery) use ($term): void {
                    $unitQuery->where('slug', 'like', "%{$term}%");
                })
                ->orWhereHas('globalRoles', static function (Builder $roleQuery) use ($term): void {
                    $roleQuery->where('name', 'like', "%{$term}%");
                });
        });
    }

    private function findModel(int|string $id): ?UsimDevice
    {
        if (is_int($id) || ctype_digit($id)) {
            /** @var UsimDevice|null $byId */
            $byId = $this->newQuery()->whereKey((int) $id)->first();
            if ($byId !== null) {
                return $byId;
            }
        }

        $trimmed = trim((string) $id);
        if ($trimmed === '') {
            return null;
        }

        /** @var UsimDevice|null $byName */
        $byName = $this->newQuery()->where('name', $trimmed)->first();

        return $byName;
    }

    /**
     * @return Builder<UsimDevice>
     */
    private function newQuery(): Builder
    {
        return $this->newModel()->newQuery()->with(['tokens', 'roles', 'globalRoles', 'usimUnits']);
    }

    private function newModel(): UsimDevice
    {
        $configured = config('usim.models.device', UsimDevice::class);
        if (is_string($configured) && class_exists($configured) && is_subclass_of($configured, UsimDevice::class)) {
            /** @var UsimDevice $instance */
            $instance = new $configured;

            return $instance;
        }

        return new UsimDevice;
    }
}
