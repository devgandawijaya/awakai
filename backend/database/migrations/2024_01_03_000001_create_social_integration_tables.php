<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Master Kredensial Global (Diatur Super Admin & Terenkripsi)
        Schema::create('integration_credentials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('platform_id')->unique();
            $table->string('client_id', 255)->nullable();
            $table->text('encrypted_client_secret')->nullable();
            $table->string('app_id', 255)->nullable();
            $table->jsonb('default_scopes')->default('[]');
            $table->string('redirect_url', 1024)->nullable();
            $table->string('environment', 32)->default('production'); // production, sandbox
            $table->timestamp('updated_at')->useCurrent();

            $table->foreign('platform_id')->references('id')->on('social_platforms')->onDelete('cascade');
        });

        // 2. Akun Media Sosial Milik Tenant
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('brand_id');
            $table->uuid('platform_id');
            $table->string('platform_account_id', 255);
            $table->string('account_name', 255);
            $table->string('username', 255)->nullable();
            $table->string('profile_picture_url', 1024)->nullable();
            $table->string('account_type', 64)->nullable(); // business, creator, page, channel, bot
            $table->string('connection_status', 32)->default('connected'); // connected, expired, revoked, error
            $table->timestamp('connected_at')->useCurrent();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('brand_id')->references('id')->on('brands')->onDelete('cascade');
            $table->foreign('platform_id')->references('id')->on('social_platforms')->onDelete('cascade');

            $table->index(['company_id', 'brand_id'], 'idx_social_accounts_co_brand');
            $table->unique(['brand_id', 'platform_id', 'platform_account_id'], 'uq_brand_platform_acc');
        });

        // 3. Penyimpanan Token Terenkripsi Kriptografis (AES-256-CBC)
        Schema::create('social_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('social_account_id')->unique();
            $table->text('encrypted_access_token');
            $table->text('encrypted_refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->jsonb('scopes')->default('[]');
            $table->timestamp('last_refreshed_at')->nullable();

            $table->foreign('social_account_id')->references('id')->on('social_accounts')->onDelete('cascade');
            $table->index('token_expires_at', 'idx_social_tokens_expiry');
        });

        // 4. Log Interaksi dan Error API Pihak Ketiga
        Schema::create('integration_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('social_account_id')->nullable();
            $table->string('action', 64);
            $table->integer('http_status_code')->nullable();
            $table->text('request_uri')->nullable();
            $table->jsonb('error_payload')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('social_account_id')->references('id')->on('social_accounts')->onDelete('cascade');
            $table->index(['social_account_id', 'created_at'], 'idx_integration_logs_account');
        });

        // 5. Panduan Setup & Troubleshooting Per Platform
        Schema::create('integration_guides', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('platform_id');
            $table->string('title', 255);
            $table->jsonb('step_instructions')->default('[]');
            $table->text('troubleshooting_notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('platform_id')->references('id')->on('social_platforms')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_guides');
        Schema::dropIfExists('integration_logs');
        Schema::dropIfExists('social_tokens');
        Schema::dropIfExists('social_accounts');
        Schema::dropIfExists('integration_credentials');
    }
};
