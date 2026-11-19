<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Snapshot Metrik Tingkat Akun Sosial (Followers, Following, Engagement)
        Schema::create('social_account_metrics', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('social_account_id');
            $table->bigInteger('followers_count')->default(0);
            $table->bigInteger('following_count')->default(0);
            $table->bigInteger('posts_count')->default(0);
            $table->decimal('engagement_rate', 5, 2)->default(0.00);
            $table->jsonb('raw_data')->nullable();
            $table->date('recorded_date');
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('social_account_id')->references('id')->on('social_accounts')->onDelete('cascade');

            $table->index(['company_id', 'recorded_date'], 'idx_soc_metrics_co_date');
            $table->unique(['social_account_id', 'recorded_date'], 'uq_soc_metrics_acc_date');
        });

        // 2. Snapshot Metrik Resmi Per-Postingan (Likes, Comments, Shares, Reach, Views)
        Schema::create('post_metrics', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('content_post_id');
            $table->uuid('publishing_result_id')->nullable();
            $table->uuid('social_account_id');
            $table->string('platform_post_id', 255);
            $table->string('platform', 50); // instagram, facebook, youtube, tiktok, linkedin, telegram
            $table->bigInteger('views_count')->default(0);
            $table->bigInteger('likes_count')->default(0);
            $table->bigInteger('comments_count')->default(0);
            $table->bigInteger('shares_count')->default(0);
            $table->bigInteger('reach_count')->default(0);
            $table->bigInteger('impressions_count')->default(0);
            $table->decimal('engagement_rate', 5, 2)->default(0.00);
            $table->jsonb('raw_data')->nullable();
            $table->date('recorded_date');
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('content_post_id')->references('id')->on('content_posts')->onDelete('cascade');
            $table->foreign('publishing_result_id')->references('id')->on('publishing_results')->nullOnDelete();
            $table->foreign('social_account_id')->references('id')->on('social_accounts')->onDelete('cascade');

            $table->index(['company_id', 'recorded_date'], 'idx_post_metrics_co_date');
            $table->index(['content_post_id', 'recorded_date'], 'idx_post_metrics_post_date');
            $table->index('platform', 'idx_post_metrics_platform');
            $table->unique(['social_account_id', 'platform_post_id', 'recorded_date'], 'uq_post_metrics_acc_post_date');
        });

        // 3. Rekap & Riwayat Ekspor Laporan Analytics (PDF & Excel)
        Schema::create('analytics_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('brand_id')->nullable();
            $table->uuid('user_id')->nullable();
            $table->string('title', 255);
            $table->string('report_type', 50)->default('monthly'); // daily, weekly, monthly, custom
            $table->string('export_format', 20)->default('pdf'); // pdf, xlsx, csv
            $table->date('date_start');
            $table->date('date_end');
            $table->string('status', 50)->default('completed'); // generating, completed, failed
            $table->string('file_url', 1024)->nullable();
            $table->string('file_path', 1024)->nullable();
            $table->jsonb('summary_metrics')->nullable();
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('brand_id')->references('id')->on('brands')->nullOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();

            $table->index(['company_id', 'created_at'], 'idx_reports_co_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_reports');
        Schema::dropIfExists('post_metrics');
        Schema::dropIfExists('social_account_metrics');
    }
};
