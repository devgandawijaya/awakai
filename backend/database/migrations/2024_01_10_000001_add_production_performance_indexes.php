<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Optimasi Indexing Tabel Postingan Konten
        Schema::table('content_posts', function (Blueprint $table) {
            $table->index(['company_id', 'status', 'scheduled_at'], 'idx_posts_co_status_sched');
            $table->index(['company_id', 'created_at'], 'idx_posts_co_created');
        });

        // 2. Optimasi Indexing Antrean & Eksekusi Penerbitan
        Schema::table('publishing_jobs', function (Blueprint $table) {
            $table->index(['scheduled_at', 'status'], 'idx_pub_jobs_sched_status');
            $table->index(['company_id', 'scheduled_at'], 'idx_pub_jobs_co_sched');
        });

        // 3. Optimasi Indexing Media Assets Library
        Schema::table('media_assets', function (Blueprint $table) {
            $table->index(['company_id', 'created_at'], 'idx_media_co_created');
        });

        // 4. Optimasi Indexing Akun Media Sosial
        Schema::table('social_accounts', function (Blueprint $table) {
            $table->index(['company_id', 'connection_status'], 'idx_soc_acc_co_status');
        });

        // 5. Optimasi Indexing Tagihan & Invoices
        Schema::table('invoices', function (Blueprint $table) {
            $table->index(['company_id', 'created_at'], 'idx_inv_co_created');
        });

        // 6. Optimasi Indexing Notifikasi & Tiket Bantuan
        Schema::table('notifications', function (Blueprint $table) {
            $table->index(['company_id', 'user_id', 'read_at'], 'idx_notif_co_user_read');
        });

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->index(['company_id', 'created_at'], 'idx_tickets_co_created');
        });
    }

    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropIndex('idx_tickets_co_created');
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex('idx_notif_co_user_read');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex('idx_inv_co_created');
        });

        Schema::table('social_accounts', function (Blueprint $table) {
            $table->dropIndex('idx_soc_acc_co_status');
        });

        Schema::table('media_assets', function (Blueprint $table) {
            $table->dropIndex('idx_media_co_created');
        });

        Schema::table('publishing_jobs', function (Blueprint $table) {
            $table->dropIndex('idx_pub_jobs_co_sched');
            $table->dropIndex('idx_pub_jobs_sched_status');
        });

        Schema::table('content_posts', function (Blueprint $table) {
            $table->dropIndex('idx_posts_co_created');
            $table->dropIndex('idx_posts_co_status_sched');
        });
    }
};
