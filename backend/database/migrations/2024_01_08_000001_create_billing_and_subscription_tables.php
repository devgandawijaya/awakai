<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Master Paket Langganan SaaS Dinamis
        Schema::create('plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 32)->unique(); // free, starter, pro, business, enterprise
            $table->string('name', 64);
            $table->text('description')->nullable();
            $table->decimal('price_monthly', 15, 2)->default(0.00);
            $table->decimal('price_yearly', 15, 2)->default(0.00);
            $table->integer('max_brands')->default(1);
            $table->integer('max_social_accounts')->default(3);
            $table->integer('max_team_members')->default(1);
            $table->bigInteger('storage_limit_bytes')->default(1073741824); // 1 GB default
            $table->integer('monthly_post_limit')->default(30);
            $table->integer('monthly_ai_credits')->default(5000);
            $table->jsonb('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('display_order')->default(0);
            $table->timestamps();
        });

        // 2. Detail Fitur Granular per-Paket
        Schema::create('plan_features', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('plan_id');
            $table->string('feature_key', 64);
            $table->string('feature_value', 255);
            $table->timestamps();

            $table->foreign('plan_id')->references('id')->on('plans')->onDelete('cascade');
            $table->unique(['plan_id', 'feature_key'], 'uq_plan_feature');
        });

        // 3. Status Langganan Aktif Tenant Perusahaan
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('plan_id');
            $table->string('billing_cycle', 16)->default('monthly'); // monthly, yearly
            $table->string('status', 32)->default('active'); // trialing, active, past_due, cancelled
            $table->timestamp('current_period_starts_at');
            $table->timestamp('current_period_ends_at');
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('plan_id')->references('id')->on('plans')->onDelete('cascade');

            $table->index(['company_id', 'status'], 'idx_subs_co_status');
        });

        // 4. Tagihan & Invoice Resmi Perusahaan
        Schema::create('invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('subscription_id')->nullable();
            $table->string('invoice_number', 64)->unique();
            $table->decimal('subtotal', 15, 2);
            $table->decimal('tax_amount', 15, 2)->default(0.00); // PPN 11%
            $table->decimal('total_amount', 15, 2);
            $table->string('currency', 3)->default('IDR');
            $table->string('status', 32)->default('pending'); // draft, pending, paid, void, failed
            $table->string('billing_name', 255)->nullable();
            $table->string('billing_email', 255)->nullable();
            $table->date('due_date');
            $table->timestamp('paid_at')->nullable();
            $table->string('pdf_path', 1024)->nullable();
            $table->string('pdf_url', 1024)->nullable();
            $table->jsonb('items')->nullable();
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('subscription_id')->references('id')->on('subscriptions')->nullOnDelete();

            $table->index(['company_id', 'status'], 'idx_invoices_co_status');
        });

        // 5. Transaksi Pembayaran via Payment Gateway
        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('invoice_id');
            $table->uuid('company_id');
            $table->string('gateway_name', 32); // midtrans, xendit, stripe, manual
            $table->string('payment_method', 64)->nullable(); // qris, bank_transfer, credit_card
            $table->string('external_transaction_id', 255)->nullable()->unique();
            $table->decimal('amount', 15, 2);
            $table->string('status', 32)->default('pending'); // pending, settlement, deny, expire, cancel
            $table->jsonb('raw_gateway_response')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->foreign('invoice_id')->references('id')->on('invoices')->onDelete('cascade');
            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');

            $table->index(['company_id', 'status'], 'idx_payments_co_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plan_features');
        Schema::dropIfExists('plans');
    }
};
