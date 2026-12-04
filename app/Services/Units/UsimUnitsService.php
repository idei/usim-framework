<?php

// @usim: feature="admin", type="service"

namespace App\Services\Units;

use App\Models\User;
use Idei\Usim\Models\UsimUnit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UsimUnitsService
{
    /**
     * Determines whether there are any operational units (departments, institutes, etc.)
     * defined in the system beyond the standard system units ('main' and 'lobby').
     */
    public function hasOperationalUnits(): bool
    {
        return UsimUnit::query()
            ->where(function ($q) {
                $q->where('type', '!=', 'system')->orWhereNull('type');
            })
            ->whereNotIn('slug', ['main', 'lobby'])
            ->exists();
    }

    /**
     * Get the available units for the given user.
     * If the user is a root user, return all units; otherwise,
     *  return only the units associated with the user.
     *
     * @return Collection<int, UsimUnit>
     */
    public function getAvailableUnits(): Collection
    {
        if (! Auth::check()) {
            return collect();
        }

        /** @var User $user */
        $user = Auth::user();
        if ($user->isRoot()) {
            return UsimUnit::query()->where(function ($q) {
                $q->where('type', '!=', 'system')->orWhereNull('type');
            })->get();
        }

        return $user->usimUnits()->where(function ($q) {
            $q->where('type', '!=', 'system')->orWhereNull('type');
        })->get();
    }

    /**
     * Return the first operational unit ordered deterministically by ID.
     */
    public function firstOperationalUnit(): ?UsimUnit
    {
        return UsimUnit::query()
            ->where(function ($q) {
                $q->where('type', '!=', 'system')->orWhereNull('type');
            })
            ->whereNotIn('slug', ['main', 'lobby'])
            ->orderBy('id')
            ->first();
    }

    /**
     * Find the institutional 'main' system unit if present.
     */
    public function findMainUnit(): ?UsimUnit
    {
        return UsimUnit::where('slug', 'main')->first();
    }

    /**
     * Fetch units indexed by slug for a list of unit slugs.
     *
     * @param  list<string>  $slugs
     * @return Collection<string, UsimUnit>
     */
    public function findUnitsBySlugs(array $slugs): Collection
    {
        if ($slugs === []) {
            /** @var Collection<string, UsimUnit> $empty */
            $empty = collect();

            return $empty;
        }

        /** @var Collection<string, UsimUnit> $units */
        $units = UsimUnit::whereIn('slug', $slugs)->get()->keyBy('slug');

        return $units;
    }

    /**
     * Given a user, returns the units they have access to, and for each unit, the roles that the user has.
     * As a result:
     * [
     *   'unit_slug' => ['role1', 'role2'],
     *   'unit_slug2' => ['role3'],
     * ]
     *
     * @return array<string, list<string>>
     */
    public function getUserUnitsWithRoles(User $user): array
    {
        /** @var array<string, list<string>> $unitsWithRoles */
        $unitsWithRoles = [];

        $units = $user->usimUnits;
        foreach ($units as $unit) {
            $unitsWithRoles[(string) $unit->slug] = [];
        }

        if (! config('permission.teams', false)) {
            /** @var list<string> $roles */
            $roles = array_values(array_filter(
                $user->getRoleNames()->all(),
                static fn (mixed $role): bool => is_string($role) && $role !== ''
            ));
            foreach (array_keys($unitsWithRoles) as $slug) {
                $unitsWithRoles[(string) $slug] = $roles;
            }

            return $unitsWithRoles;
        }

        /** @var string $teamForeignKey */
        $teamForeignKey = config('permission.column_names.team_foreign_key') ?? 'usim_unit_id';
        /** @var class-string $modelHasRolesTable */
        $modelHasRolesTable = config('permission.table_names.model_has_roles') ?? 'model_has_roles';
        /** @var class-string $rolesTable */
        $rolesTable = config('permission.table_names.roles') ?? 'roles';
        /** @var string $modelMorphKey */
        $modelMorphKey = config('permission.column_names.model_morph_key') ?? 'model_id';

        $assignedRoles = DB::table($modelHasRolesTable)
            ->join($rolesTable, "{$rolesTable}.id", '=', "{$modelHasRolesTable}.role_id")
            ->join('usim_units', 'usim_units.id', '=', "{$modelHasRolesTable}.{$teamForeignKey}")
            ->where("{$modelHasRolesTable}.model_type", $user->getMorphClass())
            ->where("{$modelHasRolesTable}.{$modelMorphKey}", $user->getKey())
            ->select('usim_units.slug', "{$rolesTable}.name as role_name")
            ->get();

        foreach ($assignedRoles as $row) {
            $slug = (string) $row->slug;
            $roleName = (string) $row->role_name;
            if (! isset($unitsWithRoles[$slug])) {
                $unitsWithRoles[$slug] = [];
            }

            if ($roleName !== '' && ! in_array($roleName, $unitsWithRoles[$slug], true)) {
                $unitsWithRoles[$slug][] = $roleName;
            }
        }

        return $unitsWithRoles;
    }
}
