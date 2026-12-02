<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integration_credentials', function (Blueprint $table) {
            $table->dropUnique(['platform_id']);
        });

        Schema::table('integration_credentials', function (Blueprint $table) {
            $table->uuid('company_id')->nullable()->after('id');
            $table->boolean('is_active')->default(true)->after('environment');

            $table->foreign('company_id')
                ->references('id')
                ->on('companies')
                ->onDelete('cascade');

            $table->index('platform_id', 'idx_integration_credentials_platform');
            $table->unique(['company_id', 'platform_id'], 'uq_integration_credentials_co_platform');
        });
    }

    public function down(): void
    {
        Schema::table('integration_credentials', function (Blueprint $table) {
            $table->dropUnique('uq_integration_credentials_co_platform');
            $table->dropIndex('idx_integration_credentials_platform');
            $table->dropForeign(['company_id']);
            $table->dropColumn(['company_id', 'is_active']);
            $table->unique('platform_id');
        });
    }
};
