<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 255);
            $table->string('slug', 255)->unique();
            $table->string('logo_url', 1024)->nullable();
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->string('default_language', 10)->default('id');
            $table->string('status', 32)->default('active');
            $table->timestamps();

            $table->index('status', 'idx_companies_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
