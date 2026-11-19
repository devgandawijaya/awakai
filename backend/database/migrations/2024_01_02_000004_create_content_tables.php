<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->string('name', 128);
            $table->string('slug', 128);
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->unique(['company_id', 'slug']);
        });

        Schema::create('content_tags', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->string('name', 64);
            $table->string('slug', 64);
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->unique(['company_id', 'slug']);
        });

        Schema::create('content_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('brand_id')->nullable();
            $table->string('title', 255);
            $table->text('template_body');
            $table->jsonb('default_hashtags')->default('[]');
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('brand_id')->references('id')->on('brands')->onDelete('cascade');
            $table->index(['company_id', 'brand_id'], 'idx_templates_company_brand');
        });

        Schema::create('content_posts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('brand_id');
            $table->uuid('author_user_id');
            $table->string('title', 255)->nullable();
            $table->text('master_caption')->nullable();
            $table->jsonb('master_hashtags')->default('[]');
            $table->string('status', 32)->default('draft');
            // Statuses: draft, pending_approval, revision_required, approved, scheduled, publishing, published, failed, cancelled
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('brand_id')->references('id')->on('brands')->onDelete('cascade');
            $table->foreign('author_user_id')->references('id')->on('users')->onDelete('cascade');

            $table->index(['company_id', 'brand_id', 'status'], 'idx_posts_co_brand_status');
            $table->index(['company_id', 'scheduled_at'], 'idx_posts_co_scheduled');
            $table->index(['status', 'scheduled_at'], 'idx_posts_status_scheduled');
        });

        Schema::create('content_variants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('post_id');
            $table->uuid('platform_id');
            $table->text('platform_caption')->nullable();
            $table->jsonb('platform_hashtags')->default('[]');
            $table->jsonb('platform_specific_metadata')->default('{}');
            $table->timestamps();

            $table->foreign('post_id')->references('id')->on('content_posts')->onDelete('cascade');
            $table->foreign('platform_id')->references('id')->on('social_platforms')->onDelete('cascade');
            $table->unique(['post_id', 'platform_id']);
        });

        Schema::create('content_post_media', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('post_id');
            $table->uuid('media_asset_id');
            $table->integer('display_order')->default(0);

            $table->foreign('post_id')->references('id')->on('content_posts')->onDelete('cascade');
            $table->foreign('media_asset_id')->references('id')->on('media_assets')->onDelete('restrict');
            $table->index(['post_id', 'display_order'], 'idx_post_media_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_post_media');
        Schema::dropIfExists('content_variants');
        Schema::dropIfExists('content_posts');
        Schema::dropIfExists('content_templates');
        Schema::dropIfExists('content_tags');
        Schema::dropIfExists('content_categories');
    }
};
