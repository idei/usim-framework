<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('devices')) {
            return;
        }

        Schema::table('devices', static function (Blueprint $table): void {
            if (! Schema::hasColumn('devices', 'provisioning_mode')) {
                $table->string('provisioning_mode', 24)->default('pairing');
            }
            if (! Schema::hasColumn('devices', 'scope')) {
                $table->string('scope', 24)->default('institutional');
            }
            if (! Schema::hasColumn('devices', 'owner_user_id')) {
                $table->unsignedBigInteger('owner_user_id')->nullable()->index();
            }
            if (! Schema::hasColumn('devices', 'api_key_prefix')) {
                $table->string('api_key_prefix', 32)->nullable()->index();
            }
            if (! Schema::hasColumn('devices', 'api_key_hash')) {
                $table->string('api_key_hash', 64)->nullable()->unique();
            }
            if (! Schema::hasColumn('devices', 'api_key_expires_at')) {
                $table->timestamp('api_key_expires_at')->nullable();
            }
            if (! Schema::hasColumn('devices', 'api_key_last_used_at')) {
                $table->timestamp('api_key_last_used_at')->nullable();
            }
            if (! Schema::hasColumn('devices', 'delegated_scopes')) {
                $table->json('delegated_scopes')->nullable();
            }
            if (! Schema::hasColumn('devices', 'paired_by_user_id')) {
                $table->unsignedBigInteger('paired_by_user_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('devices')) {
            return;
        }

        Schema::table('devices', static function (Blueprint $table): void {
            $columns = [
                'provisioning_mode',
                'scope',
                'owner_user_id',
                'api_key_prefix',
                'api_key_hash',
                'api_key_expires_at',
                'api_key_last_used_at',
                'delegated_scopes',
                'paired_by_user_id',
            ];

            $existing = array_values(array_filter(
                $columns,
                static fn (string $col): bool => Schema::hasColumn('devices', $col)
            ));

            if ($existing !== []) {
                $table->dropColumn($existing);
            }
        });
    }
};
