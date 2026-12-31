<?php

declare(strict_types=1);

namespace Idei\Usim\Persistence\Eloquent;

use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\UnitMemberRecord;
use Idei\Usim\DTOs\Persistence\UserDirectoryEntry;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Models\UsimUser;
use Idei\Usim\Persistence\Support\ActorCollectionEvaluator;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Idei\Usim\Support\UsimConfig;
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
        'username',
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
        $allowedSort = ['id', 'name', 'email', 'created_at', 'updated_at'];
        if ($this->hasColumn($query->getModel(), 'username')) {
            $allowedSort[] = 'username';
        }
        $column = in_array($sortBy, $allowedSort, true) ? $sortBy : 'name';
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

    public function findByUsername(string $username): ?UserRecord
    {
        $normalized = UsernameNormalizer::normalize($username);
        if ($normalized === null) {
            return null;
        }

        $model = $this->newModel();
        if (! $this->hasColumn($model, 'username')) {
            return null;
        }

        /** @var Model|null $found */
        $found = $this->newQuery()->where('username', $normalized)->first();

        return $found !== null ? $this->toRecord($found) : null;
    }

    public function findByIdentifier(string $identifier): ?UserRecord
    {
        $trimmed = trim($identifier);
        if ($trimmed === '') {
            return null;
        }

        $byEmail = $this->findByEmail($trimmed);
        if ($byEmail !== null) {
            return $byEmail;
        }

        return $this->findByUsername($trimmed);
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

    public function usernameExists(string $username, int|string|null $ignoreId = null): bool
    {
        $normalized = UsernameNormalizer::normalize($username);
        if ($normalized === null) {
            return false;
        }

        $model = $this->newModel();
        if (! $this->hasColumn($model, 'username')) {
            return false;
        }

        $query = $model->newQuery()->where('username', $normalized);
        if ($ignoreId !== null && (is_int($ignoreId) || ctype_digit((string) $ignoreId))) {
            $query->whereKeyNot((int) $ignoreId);
        }

        return $query->exists();
    }

    /**
     * @param  list<int|string>  $excludeIds
     * @return list<UserDirectoryEntry>
     */
    public function searchDirectory(string $query, int $limit = 10, array $excludeIds = []): array
    {
        $rawTerm = trim($query);
        $handleTerm = ltrim($rawTerm, '@');
        if ($handleTerm === '' || $limit <= 0) {
            return [];
        }

        $model = $this->newModel();
        $table = $model->getTable();
        $hasUsernameCol = $this->hasColumn($model, 'username');
        $usernameEnabled = UsimConfig::identity()->username->enabled;

        $numericExcludes = [];
        foreach ($excludeIds as $excludeId) {
            if (is_int($excludeId) || ctype_digit((string) $excludeId)) {
                $numericExcludes[] = (int) $excludeId;
            }
        }

        $builder = $this->newQuery();
        if ($numericExcludes !== []) {
            $builder->whereNotIn("{$table}.id", $numericExcludes);
        }

        $builder->where(static function (Builder $nested) use ($table, $rawTerm, $handleTerm, $hasUsernameCol, $usernameEnabled): void {
            if ($usernameEnabled && $hasUsernameCol) {
                $nested->where("{$table}.username", 'like', "%{$handleTerm}%");

                return;
            }

            if (! str_starts_with($rawTerm, '@')) {
                $nested->where("{$table}.name", 'like', "%{$handleTerm}%")
                    ->orWhere("{$table}.email", 'like', "%{$handleTerm}%");
            }
        });

        $records = [];
        /** @var Model $candidate */
        foreach ($builder->limit($limit * 3)->get() as $candidate) {
            $records[] = $this->toRecord($candidate);
        }

        return ActorCollectionEvaluator::searchDirectory($records, $query, $limit, $excludeIds);
    }

    /**
     * @return list<UnitMemberRecord>
     */
    public function membersOfUnit(string $unitSlug, string $search = ''): array
    {
        $slug = trim($unitSlug);
        if ($slug === '' || ! Schema::hasTable('usim_units') || ! Schema::hasTable('usim_unit_actors')) {
            return [];
        }

        /** @var UsimUnit|null $unit */
        $unit = UsimUnit::query()->where('slug', $slug)->first();
        if ($unit === null) {
            return [];
        }

        $model = $this->newModel();
        $pivotRows = DB::table('usim_unit_actors')
            ->where('usim_unit_id', $unit->getKey())
            ->where('actor_type', $model->getMorphClass())
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->get(['actor_id', 'created_at']);

        if ($pivotRows->isEmpty()) {
            return [];
        }

        $actorIds = [];
        $joinedByActor = [];
        foreach ($pivotRows as $row) {
            if (is_numeric($row->actor_id ?? null)) {
                $id = (int) $row->actor_id;
                $actorIds[] = $id;
                $joinedByActor[$id] = is_string($row->created_at ?? null) ? $row->created_at : null;
            }
        }

        if ($actorIds === []) {
            return [];
        }

        $modelsById = [];
        /** @var Model $memberModel */
        foreach ($this->newQuery()->whereIn($model->getTable().'.id', $actorIds)->get() as $memberModel) {
            $rawKey = $memberModel->getKey();
            if (is_numeric($rawKey)) {
                $modelsById[(int) $rawKey] = $memberModel;
            }
        }

        $term = mb_strtolower(ltrim(trim($search), '@'));
        $members = [];
        $orderIndex = 0;

        foreach ($actorIds as $actorId) {
            $memberModel = $modelsById[$actorId] ?? null;
            if ($memberModel === null) {
                continue;
            }

            $record = $this->toRecord($memberModel);
            $roles = $record->unitRoles[$slug] ?? [];
            if ($term !== '' && ! $this->matchesUnitMemberSearch($record, $roles, $term)) {
                continue;
            }

            $members[] = new UnitMemberRecord(
                user: $record,
                roles: $roles,
                joinedAt: $joinedByActor[$actorId] ?? ($record->unitJoinedAt[$slug] ?? null),
                orderIndex: $orderIndex++,
            );
        }

        return $members;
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
        if ($model === null || $this->toRecord($model)->isRoot()) {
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

    /**
     * @param  list<string>  $roles
     */
    private function matchesUnitMemberSearch(UserRecord $user, array $roles, string $term): bool
    {
        $haystack = mb_strtolower(implode(' ', [
            $user->name,
            $user->username ?? '',
            implode(' ', $roles),
        ]));

        return str_contains($haystack, $term);
    }

    private function populateAttributes(Model $model, UserRecord $user, string $email): void
    {
        $model->setAttribute('name', trim($user->name));
        $model->setAttribute('email', $email);

        if ($this->hasColumn($model, 'username')) {
            if ($user->username !== null) {
                $model->setAttribute('username', UsernameNormalizer::normalize($user->username));
            }
        }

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
                $numericUnitId = is_numeric($unitId) ? (int) $unitId : null;
                if ($numericUnitId !== null) {
                    $unitIds[] = $numericUnitId;
                }

                if ($roles !== [] && method_exists($model, 'syncRoles')) {
                    if (function_exists('setPermissionsTeamId') && (is_int($unitId) || is_string($unitId))) {
                        setPermissionsTeamId($unitId);
                    }
                    $resolvedRoleModels = $this->resolveTeamWebRoles($roles, $numericUnitId);
                    $model->unsetRelation('roles');
                    $model->syncRoles($resolvedRoleModels);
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
            $roleModels = $this->resolveTeamWebRoles($mergedRoles, null);
            $model->syncRoles($roleModels);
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
     * Resolve roles preferring unit-scoped (`usim_unit_id = $unitId`) over global (`usim_unit_id IS NULL`),
     * creating a global role only when neither exists.
     *
     * @param  list<string>  $roles
     * @return list<UsimRole>
     */
    private function resolveTeamWebRoles(array $roles, ?int $unitId): array
    {
        $teamKey = $this->configString('permission.column_names.team_foreign_key', 'usim_unit_id');
        $hasTeamCol = (bool) config('permission.teams', false) && Schema::hasColumn('roles', $teamKey);
        $models = [];

        foreach ($roles as $roleName) {
            if ($hasTeamCol && $unitId !== null) {
                /** @var UsimRole|null $unitScoped */
                $unitScoped = UsimRole::query()
                    ->where('name', $roleName)
                    ->where('guard_name', 'web')
                    ->where($teamKey, $unitId)
                    ->first();
                if ($unitScoped !== null) {
                    $models[] = $unitScoped;

                    continue;
                }
            }

            $globalQuery = UsimRole::query()
                ->where('name', $roleName)
                ->where('guard_name', 'web');
            if ($hasTeamCol) {
                $globalQuery->whereNull($teamKey);
            }

            /** @var UsimRole|null $globalRole */
            $globalRole = $globalQuery->first();
            if ($globalRole !== null) {
                $models[] = $globalRole;

                continue;
            }

            $previousTeam = function_exists('getPermissionsTeamId') ? getPermissionsTeamId() : null;
            try {
                if (function_exists('setPermissionsTeamId')) {
                    setPermissionsTeamId(null);
                }
                /** @var UsimRole $created */
                $created = UsimRole::create([
                    'name' => $roleName,
                    'guard_name' => 'web',
                ]);
                $models[] = $created;
            } finally {
                if (function_exists('setPermissionsTeamId')) {
                    setPermissionsTeamId($previousTeam);
                }
            }
        }

        return $models;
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
        [$unitRoles, $unitJoinedAt] = $this->readUnitRolesAndJoinDates($model);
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
            username: $this->hasColumn($model, 'username')
                ? UsernameNormalizer::normalize($this->optionalStringAttr($model, 'username'))
                : null,
            unitJoinedAt: $unitJoinedAt,
        );
    }

    /**
     * @return array{0: array<string, list<string>>, 1: array<string, string>}
     */
    private function readUnitRolesAndJoinDates(Model $model): array
    {
        $map = [];
        $joinedAt = [];

        if (method_exists($model, 'usimUnits')) {
            /** @var iterable<UsimUnit> $units */
            $units = $model->relationLoaded('usimUnits') ? $model->getRelation('usimUnits') : $model->usimUnits()->get();
            foreach ($units as $unit) {
                $slug = (string) $unit->slug;
                $map[$slug] = [];
                $pivot = $unit->getAttribute('pivot');
                $rawCreated = is_object($pivot) ? ($pivot->created_at ?? null) : null;
                if ($rawCreated instanceof \DateTimeInterface) {
                    $joinedAt[$slug] = $rawCreated->format(DATE_ATOM);
                } elseif (is_string($rawCreated) && trim($rawCreated) !== '') {
                    $joinedAt[$slug] = trim($rawCreated);
                }
            }
        }

        if (! (bool) config('permission.teams', false)) {
            $roles = $this->readGlobalRoles($model);
            foreach (array_keys($map) as $slug) {
                $map[$slug] = $roles;
            }

            return [$map, $joinedAt];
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

        return [$map, $joinedAt];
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
        $model = $query->getModel();
        $table = $model->getTable();
        $hasUsername = $this->hasColumn($model, 'username');
        $cleanTerm = ltrim($term, '@');

        $query->where(static function (Builder $nested) use ($table, $term, $cleanTerm, $hasUsername): void {
            $nested->where("{$table}.name", 'like', "%{$term}%")
                ->orWhere("{$table}.email", 'like', "%{$term}%");

            if ($hasUsername && $cleanTerm !== '') {
                $nested->orWhere("{$table}.username", 'like', "%{$cleanTerm}%");
            }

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
