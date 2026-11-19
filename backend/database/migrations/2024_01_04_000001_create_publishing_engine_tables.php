<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Eksekusi Antrean Per-Platform
        Schema::create('publishing_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('post_id');
            $table->uuid('social_account_id');
            $table->string('queue_name', 64); // queue:publish-instagram, queue:publish-tiktok, etc.
            $table->string('idempotency_key', 128)->unique();
            $table->integer('attempt_count')->default(0);
            $table->timestamp('scheduled_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('status', 32)->default('queued'); // queued, processing, success, failed, cancelled
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('post_id')->references('id')->on('content_posts')->onDelete('cascade');
            $table->foreign('social_account_id')->references('id')->on('social_accounts')->onDelete('cascade');

            $table->index(['company_id', 'status'], 'idx_pub_jobs_co_status');
            $table->index(['post_id', 'status'], 'idx_pub_jobs_post_status');
            $table->index('scheduled_at', 'idx_pub_jobs_scheduled');
        });

        // 2. Log Interaksi dan Audit Publishing
        Schema::create('publishing_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('publishing_job_id');
            $table->string('level', 16)->default('info'); // info, warning, error
            $table->text('message');
            $table->jsonb('raw_request_payload')->nullable();
            $table->jsonb('raw_response_payload')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('publishing_job_id')->references('id')->on('publishing_jobs')->onDelete('cascade');
            $table->index(['publishing_job_id', 'created_at'], 'idx_pub_logs_job');
        });

        // 3. Hasil Resmi Publikasi Platform (Per-Job)
        Schema::create('publishing_results', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('publishing_job_id')->unique();
            $table->string('platform_post_id', 255);
            $table->string('external_post_url', 1024)->nullable();
            $table->jsonb('performance_metrics')->default('{}');
            $table->timestamp('published_at')->useCurrent();

            $table->foreign('publishing_job_id')->references('id')->on('publishing_jobs')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publishing_results');
        Schema::dropIfExists('publishing_logs');
        Schema::dropIfExists('publishing_jobs');
    }
};
