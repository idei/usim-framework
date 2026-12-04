<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $teams = (bool) config('permission.teams', false);
        $rawTableNames = config('permission.table_names', []);
        $tableNames = is_array($rawTableNames) ? $rawTableNames : [];
        $rawColumnNames = config('permission.column_names', []);
        $columnNames = is_array($rawColumnNames) ? $rawColumnNames : [];

        $str = static fn (mixed $v, string $fallback): string => is_string($v) && $v !== '' ? $v : $fallback;

        $permissionsTable = $str($tableNames['permissions'] ?? null, 'permissions');
        $rolesTable = $str($tableNames['roles'] ?? null, 'roles');
        $modelHasPermissionsTable = $str($tableNames['model_has_permissions'] ?? null, 'model_has_permissions');
        $modelHasRolesTable = $str($tableNames['model_has_roles'] ?? null, 'model_has_roles');
        $roleHasPermissionsTable = $str($tableNames['role_has_permissions'] ?? null, 'role_has_permissions');

        $pivotRole = $str($columnNames['role_pivot_key'] ?? null, 'role_id');
        $pivotPermission = $str($columnNames['permission_pivot_key'] ?? null, 'permission_id');
        $modelMorphKey = $str($columnNames['model_morph_key'] ?? null, 'model_id');
        $teamForeignKey = $str($columnNames['team_foreign_key'] ?? null, 'usim_unit_id');

        if (! Schema::hasTable($permissionsTable)) {
            Schema::create($permissionsTable, static function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('guard_name');
                $table->timestamps();
                $table->unique(['name', 'guard_name']);
            });
        }

        if (! Schema::hasTable($rolesTable)) {
            Schema::create($rolesTable, static function (Blueprint $table) use ($teams, $teamForeignKey): void {
                $table->id();
                if ($teams || config('permission.testing')) {
                    $table->unsignedBigInteger($teamForeignKey)->nullable();
                    $table->index($teamForeignKey, 'roles_team_foreign_key_index');
                }
                $table->string('name');
                $table->string('guard_name');
                $table->timestamps();

                if ($teams || config('permission.testing')) {
                    $table->unique([$teamForeignKey, 'name', 'guard_name']);
                } else {
                    $table->unique(['name', 'guard_name']);
                }
            });
        }

        if (! Schema::hasTable($modelHasPermissionsTable)) {
            Schema::create($modelHasPermissionsTable, static function (Blueprint $table) use (
                $permissionsTable,
                $pivotPermission,
                $modelMorphKey,
                $teamForeignKey,
                $teams
            ): void {
                $table->unsignedBigInteger($pivotPermission);
                $table->string('model_type');
                $table->unsignedBigInteger($modelMorphKey);
                $table->index([$modelMorphKey, 'model_type'], 'model_has_permissions_model_id_model_type_index');

                $table->foreign($pivotPermission)
                    ->references('id')
                    ->on($permissionsTable)
                    ->cascadeOnDelete();

                if ($teams) {
                    $table->unsignedBigInteger($teamForeignKey);
                    $table->index($teamForeignKey, 'model_has_permissions_team_foreign_key_index');
                    $table->primary([$teamForeignKey, $pivotPermission, $modelMorphKey, 'model_type'], 'model_has_permissions_permission_model_type_primary');
                } else {
                    $table->primary([$pivotPermission, $modelMorphKey, 'model_type'], 'model_has_permissions_permission_model_type_primary');
                }
            });
        }

        if (! Schema::hasTable($modelHasRolesTable)) {
            Schema::create($modelHasRolesTable, static function (Blueprint $table) use (
                $rolesTable,
                $pivotRole,
                $modelMorphKey,
                $teamForeignKey,
                $teams
            ): void {
                $table->unsignedBigInteger($pivotRole);
                $table->string('model_type');
                $table->unsignedBigInteger($modelMorphKey);
                $table->index([$modelMorphKey, 'model_type'], 'model_has_roles_model_id_model_type_index');

                $table->foreign($pivotRole)
                    ->references('id')
                    ->on($rolesTable)
                    ->cascadeOnDelete();

                if ($teams) {
                    $table->unsignedBigInteger($teamForeignKey);
                    $table->index($teamForeignKey, 'model_has_roles_team_foreign_key_index');
                    $table->primary([$teamForeignKey, $pivotRole, $modelMorphKey, 'model_type'], 'model_has_roles_role_model_type_primary');
                } else {
                    $table->primary([$pivotRole, $modelMorphKey, 'model_type'], 'model_has_roles_role_model_type_primary');
                }
            });
        }

        if (! Schema::hasTable($roleHasPermissionsTable)) {
            Schema::create($roleHasPermissionsTable, static function (Blueprint $table) use (
                $permissionsTable,
                $rolesTable,
                $pivotRole,
                $pivotPermission
            ): void {
                $table->unsignedBigInteger($pivotPermission);
                $table->unsignedBigInteger($pivotRole);

                $table->foreign($pivotPermission)
                    ->references('id')
                    ->on($permissionsTable)
                    ->cascadeOnDelete();

                $table->foreign($pivotRole)
                    ->references('id')
                    ->on($rolesTable)
                    ->cascadeOnDelete();

                $table->primary([$pivotPermission, $pivotRole], 'role_has_permissions_permission_id_role_id_primary');
            });
        }

        if (! Schema::hasTable('usim_role_settings')) {
            Schema::create('usim_role_settings', static function (Blueprint $table) use ($rolesTable): void {
                $table->id();
                $table->foreignId('role_id')->constrained($rolesTable)->cascadeOnDelete();
                $table->string('home_screen')->nullable();
                $table->integer('priority')->default(100);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        $rawTableNames = config('permission.table_names', []);
        $tableNames = is_array($rawTableNames) ? $rawTableNames : [];
        $str = static fn (mixed $v, string $fallback): string => is_string($v) && $v !== '' ? $v : $fallback;

        Schema::dropIfExists('usim_role_settings');
        Schema::dropIfExists($str($tableNames['role_has_permissions'] ?? null, 'role_has_permissions'));
        Schema::dropIfExists($str($tableNames['model_has_roles'] ?? null, 'model_has_roles'));
        Schema::dropIfExists($str($tableNames['model_has_permissions'] ?? null, 'model_has_permissions'));
        Schema::dropIfExists($str($tableNames['roles'] ?? null, 'roles'));
        Schema::dropIfExists($str($tableNames['permissions'] ?? null, 'permissions'));
    }
};
