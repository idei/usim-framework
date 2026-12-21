<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('usim_username_reservations')) {
            return;
        }

        Schema::create('usim_username_reservations', static function (Blueprint $table): void {
            $table->id();
            $table->string('username', 64)->unique();
            $table->string('owner_key', 160)->index();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usim_username_reservations');
    }
};
