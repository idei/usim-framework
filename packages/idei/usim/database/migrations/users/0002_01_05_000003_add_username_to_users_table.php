<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $usersTable = $this->resolveUsersTable();
        if (! Schema::hasTable($usersTable)) {
            return;
        }

        if (! Schema::hasColumn($usersTable, 'username')) {
            Schema::table($usersTable, static function (Blueprint $table): void {
                $table->string('username', 50)->nullable()->unique()->after('name');
            });
        }
    }

    public function down(): void
    {
        $usersTable = $this->resolveUsersTable();
        if (! Schema::hasTable($usersTable)) {
            return;
        }

        if (Schema::hasColumn($usersTable, 'username')) {
            Schema::table($usersTable, static function (Blueprint $table): void {
                $table->dropUnique(['username']);
                $table->dropColumn('username');
            });
        }
    }

    private function resolveUsersTable(): string
    {
        $configured = config('usim.models.user', config('auth.providers.users.model', 'App\\Models\\User'));
        if (is_string($configured) && class_exists($configured) && is_subclass_of($configured, Model::class)) {
            /** @var Model $instance */
            $instance = new $configured;

            return $instance->getTable();
        }

        return 'users';
    }
};
