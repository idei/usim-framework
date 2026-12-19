<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('usim_jobs')) {
            return;
        }

        Schema::create('usim_jobs', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('job_class');
            $table->string('queue')->nullable();
            $table->string('topic')->index();
            $table->string('status', 32)->default('queued')->index();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('stage_label')->nullable();
            $table->string('subject_type')->nullable();
            $table->string('subject_id')->nullable();
            $table->string('correlation_id')->nullable()->index();
            $table->string('actor_id')->nullable();
            $table->boolean('notify_email')->default(false);
            $table->string('notify_email_address')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->json('payload')->nullable();
            $table->json('result')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id', 'status'], 'usim_jobs_subject_status_idx');
            $table->index(['actor_id', 'status'], 'usim_jobs_actor_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usim_jobs');
    }
};
