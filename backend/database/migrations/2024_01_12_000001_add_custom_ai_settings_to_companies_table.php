<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('custom_ai_enabled')->default(false);
            $table->text('custom_gemini_key')->nullable();
            $table->text('custom_openai_key')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['custom_ai_enabled', 'custom_gemini_key', 'custom_openai_key']);
        });
    }
};
