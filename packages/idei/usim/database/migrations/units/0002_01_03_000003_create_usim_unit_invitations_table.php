<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('usim_unit_invitations')) {
            return;
        }

        Schema::create('usim_unit_invitations', static function (Blueprint $table): void {
            $table->id();
            $table->string('unit_slug', 100)->index();
            $table->unsignedBigInteger('invitee_user_id')->index();
            $table->unsignedBigInteger('inviter_user_id')->nullable()->index();
            $table->json('roles');
            $table->string('status', 20)->default('pending')->index();
            $table->timestamp('expires_at')->index();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->index(['unit_slug', 'invitee_user_id', 'status'], 'usim_unit_inv_unit_invitee_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usim_unit_invitations');
    }
};
