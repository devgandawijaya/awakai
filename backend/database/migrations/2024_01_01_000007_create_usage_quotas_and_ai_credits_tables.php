<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_quotas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id')->unique();
            $table->integer('used_brands')->default(0);
            $table->integer('used_social_accounts')->default(0);
            $table->integer('used_team_members')->default(1);
            $table->bigInteger('used_storage_bytes')->default(0);
            $table->integer('used_monthly_posts')->default(0);
            $table->timestamp('reset_at')->useCurrent();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
        });

        Schema::create('ai_credits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id')->unique();
            $table->bigInteger('credit_balance')->default(10000);
            $table->bigInteger('total_used_credits')->default(0);
            $table->timestamp('updated_at')->useCurrent();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_credits');
        Schema::dropIfExists('usage_quotas');
    }
};
