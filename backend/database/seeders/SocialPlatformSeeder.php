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
            [
                'code' => 'instagram',
                'name' => 'Instagram',
                'logo_icon' => 'instagram',
                'capabilities' => [
                    'formats' => ['image', 'video', 'carousel'],
                    'text_only_supported' => false,
                    'max_caption_chars' => 2200,
                    'max_hashtags' => 30,
                    'analytics_metrics' => ['likes', 'comments', 'video_views'],
                    'approval_note' => 'Memerlukan akun Instagram Business/Creator yang tertaut ke Facebook Page dan Meta App Review untuk instagram_content_publish.',
                ],
            ],
            [
                'code' => 'facebook',
                'name' => 'Facebook',
                'logo_icon' => 'facebook',
                'capabilities' => [
                    'formats' => ['text', 'image', 'video', 'carousel'],
                    'text_only_supported' => true,
                    'max_caption_chars' => 63206,
                    'analytics_metrics' => ['likes', 'comments', 'shares'],
                    'approval_note' => 'Memerlukan izin pages_manage_posts & pages_read_engagement pada Meta App Review.',
                ],
            ],
            [
                'code' => 'youtube',
                'name' => 'YouTube',
                'logo_icon' => 'youtube',
                'capabilities' => [
                    'formats' => ['video'],
                    'text_only_supported' => false,
                    'max_caption_chars' => 5000,
                    'analytics_metrics' => ['views', 'likes', 'comments'],
                    'approval_note' => 'Memerlukan verifikasi Google Cloud OAuth untuk scope youtube.upload.',
                ],
            ],
            [
                'code' => 'tiktok',
                'name' => 'TikTok',
                'logo_icon' => 'tiktok',
                'capabilities' => [
                    'formats' => ['video'],
                    'text_only_supported' => false,
                    'max_caption_chars' => 2200,
                    'analytics_metrics' => ['views', 'likes', 'comments', 'shares'],
                    'approval_note' => 'Memerlukan persetujuan TikTok Content Posting API (Direct Post).',
                ],
            ],
            [
                'code' => 'linkedin',
                'name' => 'LinkedIn',
                'logo_icon' => 'linkedin',
                'capabilities' => [
                    'formats' => ['text', 'image', 'article'],
                    'text_only_supported' => true,
                    'max_caption_chars' => 3000,
                    'analytics_metrics' => ['impressions', 'likes', 'comments', 'shares'],
                    'approval_note' => 'Memerlukan LinkedIn Marketing Developer Platform approval untuk w_organization_social.',
                ],
            ],
            [
                'code' => 'telegram',
                'name' => 'Telegram',
                'logo_icon' => 'send',
                'capabilities' => [
                    'formats' => ['text', 'image', 'video'],
                    'text_only_supported' => true,
                    'max_caption_chars' => 4096,
                    'analytics_metrics' => [],
                    'approval_note' => 'Koneksi menggunakan Bot Token (@BotFather) dan bot wajib menjadi admin channel/group. Telegram Bot API tidak menyediakan statistik views publik.',
                ],
            ],
            [
                'code' => 'x',
                'name' => 'X (Twitter)',
                'logo_icon' => 'twitter',
                'capabilities' => [
                    'formats' => ['text', 'image', 'video', 'thread'],
                    'text_only_supported' => true,
                    'max_caption_chars' => 280,
                    'analytics_metrics' => ['impressions', 'likes', 'comments', 'shares'],
                    'approval_note' => 'Memerlukan X Developer Portal OAuth 2.0 (tweet.read, tweet.write, offline.access) pada tier Basic/Pro.',
                ],
            ],
            [
                'code' => 'pinterest',
                'name' => 'Pinterest',
                'logo_icon' => 'bookmark',
                'capabilities' => [
                    'formats' => ['image', 'video'],
                    'text_only_supported' => false,
                    'max_caption_chars' => 500,
                    'analytics_metrics' => ['impressions', 'saves', 'clicks'],
                    'approval_note' => 'Memerlukan Pinterest App Review untuk scope pins:write, boards:read, dan target board_id.',
                ],
            ],
        ];

        foreach ($platforms as $platform) {
            DB::table('social_platforms')->updateOrInsert(
                ['code' => $platform['code']],
                [
                    'id' => (string) Str::uuid(),
                    'name' => $platform['name'],
                    'logo_icon' => $platform['logo_icon'],
                    'is_active' => true,
                    'capabilities' => json_encode($platform['capabilities']),
                    'created_at' => now(),
                ]
            );
        }
    }
}
