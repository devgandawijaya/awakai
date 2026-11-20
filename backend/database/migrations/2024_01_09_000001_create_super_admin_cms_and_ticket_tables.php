<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tiket Bantuan Dukungan Pelanggan (Helpdesk / Support Tickets)
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('user_id');
            $table->string('ticket_number', 32)->unique();
            $table->string('subject', 255);
            $table->string('category', 64)->default('general'); // general, billing, technical, social_integration, ai_studio
            $table->string('priority', 16)->default('medium'); // low, medium, high, urgent
            $table->string('status', 32)->default('open'); // open, in_progress, waiting_customer, resolved, closed
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');

            $table->index(['company_id', 'status'], 'idx_tickets_co_status');
            $table->index('status', 'idx_tickets_status');
        });

        // 2. Utas Balasan Tiket Bantuan (Support Replies)
        Schema::create('support_replies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id');
            $table->uuid('user_id');
            $table->boolean('is_staff_reply')->default(false);
            $table->text('message');
            $table->jsonb('attachment_urls')->nullable();
            $table->timestamps();

            $table->foreign('ticket_id')->references('id')->on('support_tickets')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');

            $table->index(['ticket_id', 'created_at'], 'idx_replies_ticket_created');
        });

        // 3. CMS Sections untuk Landing Page Dinamis
        Schema::create('cms_sections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('section_key', 64)->unique(); // hero, features, testimonials, faqs, cta
            $table->string('title', 255);
            $table->jsonb('content_payload');
            $table->integer('display_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 4. Feature Flags Engine
        Schema::create('feature_flags', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 64)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_globally_enabled')->default(false);
            $table->jsonb('enabled_company_ids')->nullable(); // Whitelist tenant
            $table->timestamps();
        });

        // 5. System Settings Global
        Schema::create('system_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key', 64)->unique();
            $table->jsonb('value');
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('feature_flags');
        Schema::dropIfExists('cms_sections');
        Schema::dropIfExists('support_replies');
        Schema::dropIfExists('support_tickets');
    }
};
