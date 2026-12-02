<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_clip_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('user_id');
            $table->uuid('brand_id')->nullable();
            $table->uuid('source_media_id')->nullable();
            $table->string('source_type', 32); // upload, media_library, authorized_url
            $table->string('source_url', 1024)->nullable();
            $table->string('source_filename', 255)->nullable();
            $table->string('status', 32)->default('queued');
            $table->integer('progress_pct')->default(0);
            $table->integer('clip_count_target')->default(3);
            $table->integer('min_duration_sec')->default(15);
            $table->integer('max_duration_sec')->default(60);
            $table->string('aspect_ratio', 16)->default('9:16');
            $table->jsonb('subtitle_style')->default('{}');
            $table->jsonb('metadata')->default('{}');
            $table->text('transcript_text')->nullable();
            $table->jsonb('transcript_segments')->default('[]');
            $table->jsonb('logs')->default('[]');
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('brand_id')->references('id')->on('brands')->onDelete('set null');
            $table->foreign('source_media_id')->references('id')->on('media_assets')->onDelete('set null');
            $table->index(['company_id', 'status', 'created_at'], 'idx_clip_jobs_co_status');
        });

        Schema::create('video_clips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('clip_job_id');
            $table->uuid('saved_media_asset_id')->nullable();
            $table->string('title', 255);
            $table->text('summary')->nullable();
            $table->string('hook_text', 255)->nullable();
            $table->decimal('start_time_sec', 8, 2);
            $table->decimal('end_time_sec', 8, 2);
            $table->decimal('duration_sec', 8, 2);
            $table->decimal('virality_score', 5, 2)->default(0);
            $table->string('aspect_ratio', 16)->default('9:16');
            $table->text('subtitle_srt')->nullable();
            $table->string('file_path', 1024)->nullable();
            $table->string('file_url', 1024)->nullable();
            $table->string('thumbnail_url', 1024)->nullable();
            $table->string('status', 32)->default('ready');
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('clip_job_id')->references('id')->on('video_clip_jobs')->onDelete('cascade');
            $table->foreign('saved_media_asset_id')->references('id')->on('media_assets')->onDelete('set null');
            $table->index(['company_id', 'clip_job_id'], 'idx_video_clips_co_job');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_clips');
        Schema::dropIfExists('video_clip_jobs');
    }
};
