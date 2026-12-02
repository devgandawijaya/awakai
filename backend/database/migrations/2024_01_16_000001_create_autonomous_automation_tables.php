<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('brand_id');
            $table->uuid('ai_agent_id')->nullable();
            $table->uuid('company_ai_provider_id')->nullable();
            $table->string('name', 160);
            $table->string('status', 32)->default('active'); // active, paused, stopped, emergency_stopped
            $table->string('approval_mode', 32)->default('manual_approval'); // manual_approval, fully_autonomous
            $table->jsonb('categories')->default('[]');
            $table->jsonb('topics')->default('[]');
            $table->jsonb('target_account_ids')->default('[]');
            $table->jsonb('content_formats')->default('["post"]');
            $table->string('language', 16)->default('id');
            $table->text('target_audience')->nullable();
            $table->text('brand_voice')->nullable();
            $table->string('frequency_type', 32)->default('daily'); // hourly, daily, weekly
            $table->integer('daily_limit')->default(2);
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->jsonb('preferred_times')->default('["09:00","18:00"]');
            $table->integer('monthly_credit_budget')->nullable();
            $table->integer('credits_spent_this_month')->default(0);
            $table->text('emergency_stop_reason')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('next_run_at')->nullable();
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('brand_id')->references('id')->on('brands')->onDelete('cascade');
            $table->foreign('ai_agent_id')->references('id')->on('ai_agents')->onDelete('set null');
            $table->foreign('company_ai_provider_id')->references('id')->on('company_ai_providers')->onDelete('set null');
            $table->index(['company_id', 'status'], 'idx_automations_co_status');
            $table->index(['status', 'next_run_at'], 'idx_automations_schedule');
        });

        Schema::create('automation_executions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('automation_id');
            $table->uuid('content_post_id')->nullable();
            $table->string('idempotency_key', 128)->unique();
            $table->string('status', 32)->default('queued');
            $table->integer('current_step')->default(0);
            $table->jsonb('step_logs')->default('[]');
            $table->jsonb('recommendations')->default('[]');
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('automation_id')->references('id')->on('automations')->onDelete('cascade');
            $table->foreign('content_post_id')->references('id')->on('content_posts')->onDelete('set null');
            $table->index(['company_id', 'automation_id', 'created_at'], 'idx_auto_exec_co_auto');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_executions');
        Schema::dropIfExists('automations');
    }
};
