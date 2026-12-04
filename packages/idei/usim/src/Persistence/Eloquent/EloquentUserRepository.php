<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Eloquent;

use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Models\UsimUser;
use Idei\Usim\Persistence\Support\ActorCollectionEvaluator;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Eloquent-backed UserRepositoryInterface with defensive schema awareness and declarative unit-role syncing.
 */
class EloquentUserRepository implements UserRepositoryInterface
{
    private const CORE_COLUMNS = [
        'id',
        'name',
        'email',
        'password',
        'remember_token',
        'profile_image',
        'email_verified_at',
        'terms_accepted_at',
        'created_at',
        'updated_at',
    ];

    public function all(string $search = '', string $sortBy = 'name', string $sortDirection = 'asc'): array
    {
        $query = $this->newQuery();
        $term = trim($search);

        if ($term !== '') {
            $this->applySearch($query, $term);
        }

        $direction = strtolower(trim($sortDirection)) === 'desc' ? 'desc' : 'asc';
        $column = in_array($sortBy, ['id', 'name', 'email', 'created_at', 'updated_at'], true) ? $sortBy : 'name';
        $query->orderBy($column, $direction);

        $records = [];
        /** @var Model $model */
        foreach ($query->get() as $model) {
            $records[] = $this->toRecord($model);
        }

        return $records;
    }

    public function find(int|string $id): ?UserRecord
    {
        $model = $this->findModel($id);

        return $model !== null ? $this->toRecord($model) : null;
    }

    public function findByEmail(string $email): ?UserRecord
    {
        $normalized = trim($email);
        if ($normalized === '') {
            return null;
        }

        /** @var Model|null $found */
        $found = $this->newQuery()->where('email', $normalized)->first();

        return $found !== null ? $this->toRecord($found) : null;
    }

    public function emailExists(string $email, int|string|null $ignoreId = null): bool
    {
        $normalized = trim($email);
        if ($normalized === '') {
            return false;
        }

        $query = $this->newModel()->newQuery()->where('email', $normalized);
        if ($ignoreId !== null && (is_int($ignoreId) || ctype_digit((string) $ignoreId))) {
            $query->whereKeyNot((int) $ignoreId);
        }

        return $query->exists();
    }

    public function upsert(UserRecord $user): UserRecord
    {
        $email = trim($user->email);
        if ($email === '') {
            throw new \InvalidArgumentException('User email cannot be empty.');
        }

        return DB::transaction(function () use ($user, $email): UserRecord {
            $model = ($user->id !== null ? $this->findModel($user->id) : null)
                ?? $this->newModel()->newQuery()->where('email', $email)->first();

            if (! ($model instanceof Model)) {
                $model = $this->newModel();
                if ($this->hasColumn($model, 'remember_token')) {
                    $model->setAttribute('remember_token', Str::random(10));
                }
            }

            $this->populateAttributes($model, $user, $email);
            $model->save();

            $this->syncMembershipsAndRoles($model, $user);

            $fresh = $model->fresh() ?? $model;

            return $this->toRecord($fresh);
        });
    }

    public function delete(int|string $id): bool
    {
        $model = $this->findModel($id);
        if ($model === null) {
            return false;
        }

        return DB::transaction(static function () use ($model): bool {
            if (method_exists($model, 'tokens')) {
                $model->tokens()->delete();
            }
            if (method_exists($model, 'usimUnits')) {
                $model->usimUnits()->detach();
            }

            return (bool) $model->delete();
        });
    }

    public function findAuthenticatable(int|string $id): ?Authenticatable
    {
        $model = $this->findModel($id);

        return $model instanceof Authenticatable ? $model : null;
    }

    private function populateAttributes(Model $model, UserRecord $user, string $email): void
    {
        $model->setAttribute('name', trim($user->name));
        $model->setAttribute('email', $email);

        if ($user->passwordHash !== null && $user->passwordHash !== '') {
            $model->forceFill(['password' => $user->passwordHash]);
        }

        if ($this->hasColumn($model, 'email_verified_at')) {
            $model->setAttribute(
                'email_verified_at',
                $user->emailVerifiedAt !== null && trim($user->emailVerifiedAt) !== ''
                    ? Carbon::parse($user->emailVerifiedAt)
                    : null
            );
        }

        if ($this->hasColumn($model, 'profile_image')) {
            $img = $user->profileImage !== null && trim($user->profileImage) !== '' ? trim($user->profileImage) : null;
            $model->setAttribute('profile_image', $img);
        }

        if ($user->termsAcceptedAt !== null && $this->hasColumn($model, 'terms_accepted_at')) {
            $model->setAttribute('terms_accepted_at', Carbon::parse($user->termsAcceptedAt));
        }

        foreach ($user->attributes as $column => $value) {
            if (! in_array($column, self::CORE_COLUMNS, true) && $this->hasColumn($model, $column)) {
                $model->setAttribute($column, $value);
            }
        }
    }

    private function syncMembershipsAndRoles(Model $model, UserRecord $user): void
    {
        $unitRoles = ActorCollectionEvaluator::normalizeUnitRoles($user->unitRoles);
        $globalRoles = ActorCollectionEvaluator::normalizeStringList($user->globalRoles);

        if ((bool) config('permission.teams', false)) {
            $this->syncTeamScopedRoles($model, $unitRoles, $globalRoles);

            return;
        }

        $this->syncGlobalScopedRoles($model, $unitRoles, $globalRoles);
    }

    /**
     * @param  array<string, list<string>>  $unitRoles
     * @param  list<string>  $globalRoles
     */
    private function syncTeamScopedRoles(Model $model, array $unitRoles, array $globalRoles): void
    {
        $effectiveMap = $unitRoles;
        if ($effectiveMap === [] && $globalRoles !== []) {
            $effectiveMap = ['main' => $globalRoles];
        }

        $this->clearModelRolePivot($model);
        $unitIds = [];
        $previousTeamId = function_exists('getPermissionsTeamId') ? getPermissionsTeamId() : null;

        try {
            foreach ($effectiveMap as $unitSlug => $roles) {
                $unit = UsimUnit::query()->firstOrCreate(['slug' => $unitSlug]);
                $unitId = $unit->getKey();
                if (is_numeric($unitId)) {
                    $unitIds[] = (int) $unitId;
                }

                if ($roles !== [] && method_exists($model, 'syncRoles')) {
                    $this->ensureWebRolesExist($roles);
                    if (function_exists('setPermissionsTeamId') && (is_int($unitId) || is_string($unitId))) {
                        setPermissionsTeamId($unitId);
                    }
                    $model->unsetRelation('roles');
                    $model->syncRoles($roles);
                }
            }
        } finally {
            if (function_exists('setPermissionsTeamId')) {
                setPermissionsTeamId($previousTeamId);
            }
        }

        if (method_exists($model, 'usimUnits')) {
            $model->usimUnits()->sync(array_values(array_unique($unitIds)));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  array<string, list<string>>  $unitRoles
     * @param  list<string>  $globalRoles
     */
    private function syncGlobalScopedRoles(Model $model, array $unitRoles, array $globalRoles): void
    {
        [$unitIds, $mergedRoles] = $this->collectUnitIdsAndRoles($unitRoles, $globalRoles);

        if (method_exists($model, 'usimUnits')) {
            $model->usimUnits()->sync($unitIds);
        }

        if (method_exists($model, 'syncRoles')) {
            $this->ensureWebRolesExist($mergedRoles);
            $model->syncRoles($mergedRoles);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  array<string, list<string>>  $unitRoles
     * @param  list<string>  $globalRoles
     * @return array{0: list<int>, 1: list<string>}
     */
    private function collectUnitIdsAndRoles(array $unitRoles, array $globalRoles): array
    {
        $unitIds = [];
        $mergedRoles = $globalRoles;

        foreach ($unitRoles as $unitSlug => $roles) {
            $rawId = UsimUnit::query()->firstOrCreate(['slug' => $unitSlug])->getKey();
            if (is_numeric($rawId)) {
                $unitIds[] = (int) $rawId;
            }
            $mergedRoles = [...$mergedRoles, ...$roles];
        }

        return [array_values(array_unique($unitIds)), array_values(array_unique($mergedRoles))];
    }

    /**
     * @param  list<string>  $roles
     */
    private function ensureWebRolesExist(array $roles): void
    {
        foreach ($roles as $roleName) {
            UsimRole::findOrCreate($roleName, 'web');
        }
    }

    private function clearModelRolePivot(Model $model): void
    {
        $rawTable = config('permission.table_names.model_has_roles', 'model_has_roles');
        $table = is_string($rawTable) && $rawTable !== '' ? $rawTable : 'model_has_roles';
        $rawMorphKey = config('permission.column_names.model_morph_key', 'model_id');
        $morphKey = is_string($rawMorphKey) && $rawMorphKey !== '' ? $rawMorphKey : 'model_id';

        DB::table($table)
            ->where('model_type', $model->getMorphClass())
            ->where($morphKey, $model->getKey())
            ->delete();
    }

    private function toRecord(Model $model): UserRecord
    {
        $unitRoles = $this->readUnitRoles($model);
        $globalRoles = $this->readGlobalRoles($model);
        $rawKey = $model->getKey();

        return new UserRecord(
            name: $this->stringAttr($model, 'name'),
            email: $this->stringAttr($model, 'email'),
            passwordHash: $this->optionalStringAttr($model, 'password'),
            profileImage: $this->optionalStringAttr($model, 'profile_image'),
            emailVerifiedAt: $this->dateStringAttr($model, 'email_verified_at'),
            termsAcceptedAt: $this->dateStringAttr($model, 'terms_accepted_at'),
            unitRoles: $unitRoles,
            globalRoles: $globalRoles,
            attributes: $this->readExtraAttributes($model),
            id: is_numeric($rawKey) ? (int) $rawKey : (is_string($rawKey) ? $rawKey : null),
        );
    }

    /**
     * @return array<string, list<string>>
     */
    private function readUnitRoles(Model $model): array
    {
        $map = [];
        if (method_exists($model, 'usimUnits')) {
            /** @var iterable<UsimUnit> $units */
            $units = $model->relationLoaded('usimUnits') ? $model->getRelation('usimUnits') : $model->usimUnits()->get();
            foreach ($units as $unit) {
                $map[(string) $unit->slug] = [];
            }
        }

        if (! (bool) config('permission.teams', false)) {
            $roles = $this->readGlobalRoles($model);
            foreach (array_keys($map) as $slug) {
                $map[$slug] = $roles;
            }

            return $map;
        }

        $teamKey = $this->configString('permission.column_names.team_foreign_key', 'usim_unit_id');
        $pivotTable = $this->configString('permission.table_names.model_has_roles', 'model_has_roles');
        $rolesTable = $this->configString('permission.table_names.roles', 'roles');
        $morphKey = $this->configString('permission.column_names.model_morph_key', 'model_id');

        $rows = DB::table($pivotTable)
            ->join($rolesTable, "{$rolesTable}.id", '=', "{$pivotTable}.role_id")
            ->join('usim_units', 'usim_units.id', '=', "{$pivotTable}.{$teamKey}")
            ->where("{$pivotTable}.model_type", $model->getMorphClass())
            ->where("{$pivotTable}.{$morphKey}", $model->getKey())
            ->select('usim_units.slug as unit_slug', "{$rolesTable}.name as role_name")
            ->get();

        foreach ($rows as $row) {
            $slug = is_string($row->unit_slug ?? null) ? $row->unit_slug : '';
            $role = is_string($row->role_name ?? null) ? $row->role_name : '';
            if ($slug !== '' && $role !== '') {
                $map[$slug] ??= [];
                if (! in_array($role, $map[$slug], true)) {
                    $map[$slug][] = $role;
                }
            }
        }

        return $map;
    }

    /**
     * @return list<string>
     */
    private function readGlobalRoles(Model $model): array
    {
        $rolesTable = $this->configString('permission.table_names.roles', 'roles');
        $pivotTable = $this->configString('permission.table_names.model_has_roles', 'model_has_roles');
        $morphKey = $this->configString('permission.column_names.model_morph_key', 'model_id');

        $names = DB::table($pivotTable)
            ->join($rolesTable, "{$rolesTable}.id", '=', "{$pivotTable}.role_id")
            ->where("{$pivotTable}.model_type", $model->getMorphClass())
            ->where("{$pivotTable}.{$morphKey}", $model->getKey())
            ->pluck("{$rolesTable}.name")
            ->all();

        return ActorCollectionEvaluator::normalizeStringList($names);
    }

    /**
     * @return array<string, mixed>
     */
    private function readExtraAttributes(Model $model): array
    {
        $extra = [];
        foreach ($model->getAttributes() as $key => $value) {
            if (! in_array($key, self::CORE_COLUMNS, true)) {
                $extra[$key] = $value;
            }
        }

        return $extra;
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function applySearch(Builder $query, string $term): void
    {
        $table = $query->getModel()->getTable();

        $query->where(static function (Builder $nested) use ($table, $term): void {
            $nested->where("{$table}.name", 'like', "%{$term}%")
                ->orWhere("{$table}.email", 'like', "%{$term}%");

            if (method_exists($nested->getModel(), 'globalRoles')) {
                $nested->orWhereHas('globalRoles', static function (Builder $roleQuery) use ($term): void {
                    $roleQuery->where('name', 'like', "%{$term}%");
                });
            }
        });
    }

    private function findModel(int|string $id): ?Model
    {
        if (is_int($id) || ctype_digit($id)) {
            /** @var Model|null $byId */
            $byId = $this->newQuery()->whereKey((int) $id)->first();
            if ($byId !== null) {
                return $byId;
            }
        }

        $trimmed = trim((string) $id);
        if ($trimmed === '') {
            return null;
        }

        /** @var Model|null $byEmail */
        $byEmail = $this->newQuery()->where('email', $trimmed)->first();

        return $byEmail;
    }

    /**
     * @return Builder<Model>
     */
    private function newQuery(): Builder
    {
        $model = $this->newModel();
        $relations = [];

        foreach (['usimUnits', 'roles', 'globalRoles'] as $rel) {
            if (method_exists($model, $rel)) {
                $relations[] = $rel;
            }
        }

        return $relations !== [] ? $model->newQuery()->with($relations) : $model->newQuery();
    }

    private function newModel(): Model
    {
        $configured = config('usim.models.user', config('auth.providers.users.model', UsimUser::class));
        if (is_string($configured) && class_exists($configured) && is_subclass_of($configured, Model::class)) {
            /** @var Model $instance */
            $instance = new $configured;

            return $instance;
        }

        return new UsimUser;
    }

    private function hasColumn(Model $model, string $column): bool
    {
        return Schema::hasColumn($model->getTable(), $column);
    }

    private function stringAttr(Model $model, string $key): string
    {
        $raw = $model->getAttribute($key);

        return is_string($raw) ? $raw : '';
    }

    private function optionalStringAttr(Model $model, string $key): ?string
    {
        $raw = $model->getAttribute($key);

        return is_string($raw) && trim($raw) !== '' ? trim($raw) : null;
    }

    private function dateStringAttr(Model $model, string $key): ?string
    {
        $raw = $model->getAttribute($key);
        if ($raw instanceof \DateTimeInterface) {
            return $raw->format(DATE_ATOM);
        }

        return is_string($raw) && trim($raw) !== '' ? trim($raw) : null;
    }

    private function configString(string $key, string $fallback): string
    {
        $raw = config($key);

        return is_string($raw) && $raw !== '' ? $raw : $fallback;
    }
}
