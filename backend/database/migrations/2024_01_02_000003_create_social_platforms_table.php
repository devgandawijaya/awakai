<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_platforms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 32)->unique(); // instagram, facebook, youtube, tiktok, linkedin, telegram
            $table->string('name', 64);
            $table->string('logo_icon', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_platforms');
    }
};
