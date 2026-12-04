<?php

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

        if (! Schema::hasColumn($usersTable, 'profile_image')) {
            Schema::table($usersTable, static function (Blueprint $table): void {
                $table->string('profile_image')->nullable()->after('email_verified_at');
            });
        }

        if (! Schema::hasColumn($usersTable, 'terms_accepted_at')) {
            Schema::table($usersTable, static function (Blueprint $table): void {
                $table->timestamp('terms_accepted_at')->nullable()->after('email_verified_at');
            });
        }
    }

    public function down(): void
    {
        $usersTable = $this->resolveUsersTable();
        if (! Schema::hasTable($usersTable)) {
            return;
        }

        foreach (['terms_accepted_at', 'profile_image'] as $column) {
            if (Schema::hasColumn($usersTable, $column)) {
                Schema::table($usersTable, static function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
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
