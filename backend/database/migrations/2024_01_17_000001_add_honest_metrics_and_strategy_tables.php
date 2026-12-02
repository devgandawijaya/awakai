<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('post_metrics', function (Blueprint $table) {
            $table->integer('saves_count')->default(0)->after('shares_count');
            $table->integer('clicks_count')->default(0)->after('saves_count');
            $table->integer('watch_time_seconds')->default(0)->after('views_count');
            $table->jsonb('metric_availability')->default('{}')->after('raw_data');
        });

        Schema::create('content_strategies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('brand_id')->nullable();
            $table->uuid('ai_agent_id')->nullable();
            $table->string('title', 255);
            $table->string('period_type', 32)->default('weekly'); // weekly, monthly
            $table->date('period_start');
            $table->date('period_end');
            $table->jsonb('goals')->default('[]');
            $table->jsonb('topic_recommendations')->default('[]');
            $table->jsonb('keyword_recommendations')->default('[]');
            $table->jsonb('trend_signals')->default('[]');
            $table->jsonb('audience_insights')->default('{}');
            $table->jsonb('competitor_research')->default('[]');
            $table->jsonb('content_gaps')->default('[]');
            $table->jsonb('performance_evaluation')->default('{}');
            $table->jsonb('ai_recommendations')->default('[]');
            $table->string('status', 32)->default('active');
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('brand_id')->references('id')->on('brands')->onDelete('set null');
            $table->foreign('ai_agent_id')->references('id')->on('ai_agents')->onDelete('set null');
            $table->index(['company_id', 'period_start'], 'idx_strategies_co_start');
        });

        Schema::create('strategy_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('strategy_id');
            $table->uuid('content_post_id')->nullable();
            $table->date('planned_date');
            $table->string('platform_code', 32);
            $table->string('content_format', 64)->default('post');
            $table->string('topic', 255);
            $table->jsonb('keywords')->default('[]');
            $table->text('brief')->nullable();
            $table->string('status', 32)->default('planned');
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('strategy_id')->references('id')->on('content_strategies')->onDelete('cascade');
            $table->foreign('content_post_id')->references('id')->on('content_posts')->onDelete('set null');
            $table->index(['company_id', 'strategy_id', 'planned_date'], 'idx_strategy_items_plan');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_items');
        Schema::dropIfExists('content_strategies');
        Schema::table('post_metrics', function (Blueprint $table) {
            $table->dropColumn(['saves_count', 'clicks_count', 'watch_time_seconds', 'metric_availability']);
        });
    }
};
