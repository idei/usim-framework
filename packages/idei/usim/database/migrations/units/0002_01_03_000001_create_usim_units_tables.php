<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('usim_units')) {
            Schema::create('usim_units', function (Blueprint $table): void {
                $table->id();
                $table->string('slug')->unique();
                $table->string('type')->nullable();
                $table->foreignId('parent_id')
                    ->nullable()
                    ->constrained('usim_units')
                    ->cascadeOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('usim_unit_actors')) {
            Schema::create('usim_unit_actors', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('usim_unit_id')->constrained('usim_units')->cascadeOnDelete();
                $table->morphs('actor');
                $table->timestamps();

                $table->unique(['usim_unit_id', 'actor_type', 'actor_id'], 'unit_actor_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('usim_unit_actors');
        Schema::dropIfExists('usim_units');
    }
};
