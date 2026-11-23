<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            PlanSeeder::class,
            CmsAndFeatureFlagSeeder::class,
            SocialPlatformSeeder::class,
            IntegrationGuideSeeder::class,
            AIStudioSeeder::class,
            KnowledgeAndBlogSeeder::class,
            InitialTenantSeeder::class,
        ]);
    }
}
