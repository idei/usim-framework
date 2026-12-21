<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('usim_units')) {
            return;
        }

        if (! Schema::hasColumn('usim_units', 'name')) {
            Schema::table('usim_units', static function (Blueprint $table): void {
                $table->string('name', 120)->nullable()->after('slug');
            });
        }

        if (! Schema::hasColumn('usim_units', 'description')) {
            Schema::table('usim_units', static function (Blueprint $table): void {
                $table->string('description', 255)->nullable()->after('name');
            });
        }

        if (! Schema::hasColumn('usim_units', 'icon')) {
            Schema::table('usim_units', static function (Blueprint $table): void {
                $table->string('icon', 64)->nullable()->after('description');
            });
        }

        if (! Schema::hasColumn('usim_units', 'created_by')) {
            Schema::table('usim_units', static function (Blueprint $table): void {
                $table->unsignedBigInteger('created_by')->nullable()->index()->after('parent_id');
            });
        }

        if (! Schema::hasColumn('usim_units', 'is_predefined')) {
            Schema::table('usim_units', static function (Blueprint $table): void {
                $table->boolean('is_predefined')->default(true)->after('created_by');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('usim_units')) {
            return;
        }

        foreach (['is_predefined', 'created_by', 'icon', 'description', 'name'] as $column) {
            if (Schema::hasColumn('usim_units', $column)) {
                Schema::table('usim_units', static function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
