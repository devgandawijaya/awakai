<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Master AI Providers
        Schema::create('ai_providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 64)->unique(); // gemini, openai
            $table->string('api_base_url', 512)->nullable();
            $table->text('encrypted_api_key')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();
        });

        // 2. Model AI yang Didukung
        Schema::create('ai_models', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('provider_id');
            $table->string('model_code', 128)->unique(); // gemini-2.0-flash, gpt-4o-mini, dll.
            $table->string('display_name', 128);
            $table->integer('token_credit_ratio')->default(1); // rasio token per kredit
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('provider_id')->references('id')->on('ai_providers')->onDelete('cascade');
        });

        // 3. Template Prompt Terstruktur
        Schema::create('ai_prompts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('feature_key', 64)->unique(); // caption_generator, hashtag_generator, dll.
            $table->string('title', 255);
            $table->text('system_prompt_template');
            $table->text('user_prompt_template');
            $table->timestamp('updated_at')->useCurrent();
        });

        // 4. Log Penggunaan & Metering Kredit AI
        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('user_id');
            $table->uuid('model_id')->nullable();
            $table->uuid('prompt_id')->nullable();
            $table->string('feature_key', 64);
            $table->integer('prompt_tokens')->default(0);
            $table->integer('completion_tokens')->default(0);
            $table->integer('credits_deducted')->default(0);
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('model_id')->references('id')->on('ai_models')->onDelete('set null');
            $table->foreign('prompt_id')->references('id')->on('ai_prompts')->onDelete('set null');

            $table->index(['company_id', 'created_at'], 'idx_ai_usage_co_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
        Schema::dropIfExists('ai_prompts');
        Schema::dropIfExists('ai_models');
        Schema::dropIfExists('ai_providers');
    }
};
