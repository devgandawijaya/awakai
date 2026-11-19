<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SocialPlatformSeeder extends Seeder
{
    public function run(): void
    {
        $platforms = [
            ['code' => 'instagram', 'name' => 'Instagram', 'logo_icon' => 'instagram'],
            ['code' => 'facebook', 'name' => 'Facebook', 'logo_icon' => 'facebook'],
            ['code' => 'youtube', 'name' => 'YouTube', 'logo_icon' => 'youtube'],
            ['code' => 'tiktok', 'name' => 'TikTok', 'logo_icon' => 'tiktok'],
            ['code' => 'linkedin', 'name' => 'LinkedIn', 'logo_icon' => 'linkedin'],
            ['code' => 'telegram', 'name' => 'Telegram', 'logo_icon' => 'send'],
        ];

        foreach ($platforms as $platform) {
            DB::table('social_platforms')->updateOrInsert(
                ['code' => $platform['code']],
                [
                    'id' => (string) Str::uuid(),
                    'name' => $platform['name'],
                    'logo_icon' => $platform['logo_icon'],
                    'is_active' => true,
                    'created_at' => now(),
                ]
            );
        }
    }
}
