<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_platforms', function (Blueprint $table) {
            $table->jsonb('capabilities')->default('{}')->after('is_active');
        });

        Schema::table('content_posts', function (Blueprint $table) {
            $table->uuid('category_id')->nullable()->after('author_user_id');
            $table->uuid('ai_agent_id')->nullable()->after('category_id');
            $table->string('content_format', 64)->default('post')->after('ai_agent_id');
            $table->jsonb('provenance_metadata')->default('{}')->after('master_hashtags');
            $table->string('content_fingerprint', 64)->nullable()->after('provenance_metadata');

            $table->foreign('category_id')->references('id')->on('content_categories')->onDelete('set null');
            $table->foreign('ai_agent_id')->references('id')->on('ai_agents')->onDelete('set null');
            $table->index(['company_id', 'content_fingerprint'], 'idx_posts_co_fingerprint');
        });

        Schema::create('content_post_tags', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('post_id');
            $table->uuid('tag_id');

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('post_id')->references('id')->on('content_posts')->onDelete('cascade');
            $table->foreign('tag_id')->references('id')->on('content_tags')->onDelete('cascade');
            $table->unique(['post_id', 'tag_id']);
        });

        Schema::create('content_post_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('post_id');
            $table->uuid('edited_by_user_id')->nullable();
            $table->integer('version_number');
            $table->string('title', 255)->nullable();
            $table->text('master_caption')->nullable();
            $table->jsonb('master_hashtags')->default('[]');
            $table->jsonb('variants_snapshot')->default('[]');
            $table->string('change_reason', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('post_id')->references('id')->on('content_posts')->onDelete('cascade');
            $table->foreign('edited_by_user_id')->references('id')->on('users')->onDelete('set null');
            $table->index(['company_id', 'post_id', 'version_number'], 'idx_post_versions_co_post');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_post_versions');
        Schema::dropIfExists('content_post_tags');
        Schema::table('content_posts', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->dropForeign(['ai_agent_id']);
            $table->dropIndex('idx_posts_co_fingerprint');
            $table->dropColumn(['category_id', 'ai_agent_id', 'content_format', 'provenance_metadata', 'content_fingerprint']);
        });
        Schema::table('social_platforms', function (Blueprint $table) {
            $table->dropColumn('capabilities');
        });
    }
};
