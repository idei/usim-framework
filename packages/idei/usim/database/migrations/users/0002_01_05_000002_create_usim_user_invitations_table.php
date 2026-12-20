<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('usim_user_invitations')) {
            return;
        }

        Schema::create('usim_user_invitations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('label', 150)->nullable();
            $table->json('roles');
            $table->string('unit_slug', 100)->default('main');
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->timestamp('expires_at')->index();
            $table->timestamp('used_at')->nullable()->index();
            $table->unsignedBigInteger('used_by')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usim_user_invitations');
    }
};
