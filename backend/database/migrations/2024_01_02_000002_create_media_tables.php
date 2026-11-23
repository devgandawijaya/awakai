<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_folders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('parent_folder_id')->nullable();
            $table->string('name', 255);
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->index(['company_id', 'parent_folder_id'], 'idx_media_folders_company');
        });

        Schema::table('media_folders', function (Blueprint $table) {
            $table->foreign('parent_folder_id')->references('id')->on('media_folders')->onDelete('cascade');
        });

        Schema::create('media_assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('folder_id')->nullable();
            $table->string('original_filename', 255);
            $table->string('file_hash_sha256', 64);
            $table->string('mime_type', 128);
            $table->bigInteger('file_size_bytes');
            $table->string('original_file_url', 1024);
            $table->string('processed_file_url', 1024)->nullable();
            $table->string('thumbnail_url', 1024)->nullable();
            $table->integer('duration_seconds')->nullable();
            $table->integer('width_px')->nullable();
            $table->integer('height_px')->nullable();
            $table->string('processing_status', 32)->default('pending'); // pending, processing, ready, failed
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('folder_id')->references('id')->on('media_folders')->onDelete('set null');

            $table->index(['company_id', 'file_hash_sha256'], 'idx_media_assets_hash');
            $table->index(['company_id', 'processing_status', 'created_at'], 'idx_media_assets_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_assets');
        Schema::dropIfExists('media_folders');
    }
};
