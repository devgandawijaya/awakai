<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Team Invitations Table (Invitation link with expiration)
        Schema::create('team_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->string('email', 255);
            $table->string('role', 64)->default('content_creator');
            $table->string('token', 128)->unique();
            $table->timestamp('expires_at');
            $table->string('status', 32)->default('pending'); // pending, accepted, expired
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->index(['company_id', 'email'], 'idx_team_invitations_company_email');
        });

        // 2. Knowledge Base & Guide Articles Table
        Schema::create('knowledge_articles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title', 255);
            $table->string('slug', 255)->unique();
            $table->string('category', 64); // integration, guide, faq, troubleshooting, release_notes
            $table->text('content');
            $table->string('video_url', 1024)->nullable();
            $table->boolean('is_published')->default(true);
            $table->integer('display_order')->default(0);
            $table->timestamps();

            $table->index('category', 'idx_knowledge_articles_category');
        });

        // 3. Blog Posts & Social Media Tips Table (CMS)
        Schema::create('blog_posts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title', 255);
            $table->string('slug', 255)->unique();
            $table->text('excerpt');
            $table->text('content');
            $table->string('category', 64)->default('tips');
            $table->string('featured_image', 1024)->nullable();
            $table->string('author_name', 128)->default('AwakAi Editorial Team');
            $table->boolean('is_published')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['is_published', 'published_at'], 'idx_blog_posts_published');
        });

        // 4. Password Reset Tokens Table
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email', 255)->primary();
            $table->string('token', 255);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('blog_posts');
        Schema::dropIfExists('knowledge_articles');
        Schema::dropIfExists('team_invitations');
    }
};
