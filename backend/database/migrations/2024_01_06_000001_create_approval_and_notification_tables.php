<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Alur Persetujuan Bertingkat (Approval Workflows)
        Schema::create('approval_workflows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('brand_id')->nullable();
            $table->string('name', 255);
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('brand_id')->references('id')->on('brands')->onDelete('cascade');
        });

        // 2. Tahapan Persetujuan (Approval Steps)
        Schema::create('approval_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('workflow_id');
            $table->integer('step_order')->default(1);
            $table->string('step_name', 128); // misal: Editor Review, Brand Manager Approval, Client Approval
            $table->string('required_role', 64)->default('manager'); // owner, admin, manager, editor
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('workflow_id')->references('id')->on('approval_workflows')->onDelete('cascade');
        });

        // 3. Status Persetujuan Konten (Content Approvals)
        Schema::create('content_approvals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('post_id')->unique();
            $table->uuid('current_step_id')->nullable();
            $table->uuid('reviewer_user_id')->nullable();
            $table->string('approval_status', 32)->default('pending'); // pending, approved, revision_requested, rejected
            $table->text('revision_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->foreign('post_id')->references('id')->on('content_posts')->onDelete('cascade');
            $table->foreign('current_step_id')->references('id')->on('approval_steps')->onDelete('set null');
            $table->foreign('reviewer_user_id')->references('id')->on('users')->onDelete('set null');

            $table->index('approval_status', 'idx_content_approvals_status');
        });

        // 4. Riwayat Histori Persetujuan & Jejak Audit (Approval Histories)
        Schema::create('approval_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('content_approval_id');
            $table->uuid('actor_user_id');
            $table->string('action', 32); // submitted, approved, revision_requested, rejected
            $table->text('comments')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('content_approval_id')->references('id')->on('content_approvals')->onDelete('cascade');
            $table->foreign('actor_user_id')->references('id')->on('users')->onDelete('cascade');

            $table->index(['content_approval_id', 'created_at'], 'idx_approval_history_chain');
        });

        // 5. Diskusi Revisi & Kolaborasi Konten (Post Comments)
        Schema::create('post_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('post_id');
            $table->uuid('user_id');
            $table->text('comment');
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('post_id')->references('id')->on('content_posts')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');

            $table->index(['post_id', 'created_at'], 'idx_post_comments_created');
        });

        // 6. Notifikasi Multi-Kanal (Notifications)
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('user_id');
            $table->string('type', 64); // post_submitted, post_approved, revision_requested, publishing_success, publishing_failed, token_expiring
            $table->string('title', 255);
            $table->text('message');
            $table->jsonb('action_data')->nullable(); // post_id, account_id, url
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');

            $table->index(['user_id', 'read_at'], 'idx_notif_user_unread');
        });

        // 7. Pengaturan Preferensi Notifikasi Per-Pengguna (Notification Preferences)
        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('event_key', 64);
            $table->boolean('in_app_enabled')->default(true);
            $table->boolean('email_enabled')->default(true);
            $table->boolean('telegram_enabled')->default(false);
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->unique(['user_id', 'event_key'], 'uq_user_event_notif');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('post_comments');
        Schema::dropIfExists('approval_histories');
        Schema::dropIfExists('content_approvals');
        Schema::dropIfExists('approval_steps');
        Schema::dropIfExists('approval_workflows');
    }
};
