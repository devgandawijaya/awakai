<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_ai_providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->string('provider_name', 64); // openai, gemini, anthropic
            $table->string('label', 128);
            $table->text('encrypted_api_key');
            $table->string('default_model_code', 128)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->uuid('fallback_provider_id')->nullable();
            $table->string('connection_status', 32)->default('untested'); // untested, connected, failed
            $table->timestamp('last_tested_at')->nullable();
            $table->text('last_error_message')->nullable();
            $table->jsonb('settings')->default('{}');
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->index(['company_id', 'provider_name'], 'idx_co_ai_prov_name');
            $table->index(['company_id', 'is_default'], 'idx_co_ai_prov_default');
        });

        Schema::table('company_ai_providers', function (Blueprint $table) {
            $table->foreign('fallback_provider_id')
                ->references('id')
                ->on('company_ai_providers')
                ->onDelete('set null');
        });

        Schema::create('ai_agents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('brand_id')->nullable();
            $table->uuid('company_ai_provider_id')->nullable();
            $table->string('name', 128);
            $table->string('role_type', 64)->default('copywriter');
            $table->string('model_code', 128)->nullable();
            $table->text('system_instructions');
            $table->text('prompt_template')->nullable();
            $table->string('language', 16)->default('id');
            $table->text('brand_voice')->nullable();
            $table->jsonb('responsibilities')->default('[]');
            $table->string('output_format', 64)->default('structured_json');
            $table->decimal('temperature', 3, 2)->default(0.70);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('brand_id')->references('id')->on('brands')->onDelete('set null');
            $table->foreign('company_ai_provider_id')->references('id')->on('company_ai_providers')->onDelete('set null');
            $table->index(['company_id', 'is_active'], 'idx_ai_agents_co_active');
        });

        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->uuid('ai_agent_id')->nullable()->after('prompt_id');
            $table->string('provider_name', 64)->nullable()->after('feature_key');
            $table->boolean('is_byok')->default(false)->after('credits_deducted');
            $table->decimal('estimated_cost_usd', 10, 6)->default(0)->after('is_byok');

            $table->foreign('ai_agent_id')->references('id')->on('ai_agents')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->dropForeign(['ai_agent_id']);
            $table->dropColumn(['ai_agent_id', 'provider_name', 'is_byok', 'estimated_cost_usd']);
        });
        Schema::dropIfExists('ai_agents');
        Schema::dropIfExists('company_ai_providers');
    }
};
