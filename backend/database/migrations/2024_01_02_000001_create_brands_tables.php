<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->string('name', 255);
            $table->string('slug', 255);
            $table->string('logo_url', 1024)->nullable();
            $table->jsonb('brand_colors')->default('[]');
            $table->text('brand_voice')->nullable();
            $table->jsonb('default_hashtags')->default('[]');
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->unique(['company_id', 'slug']);
            $table->index(['company_id', 'created_at'], 'idx_brands_company_created');
        });

        Schema::create('brand_assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('brand_id');
            $table->string('asset_type', 64); // logo, watermark, font, document
            $table->string('file_url', 1024);
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('brand_id')->references('id')->on('brands')->onDelete('cascade');
            $table->index('brand_id', 'idx_brand_assets_brand');
        });

        Schema::create('brand_guidelines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('brand_id')->unique();
            $table->text('tone_of_voice')->nullable();
            $table->text('target_audience')->nullable();
            $table->text('writing_rules')->nullable();
            $table->jsonb('prohibited_words')->default('[]');
            $table->timestamp('updated_at')->useCurrent();

            $table->foreign('brand_id')->references('id')->on('brands')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_guidelines');
        Schema::dropIfExists('brand_assets');
        Schema::dropIfExists('brands');
    }
};
