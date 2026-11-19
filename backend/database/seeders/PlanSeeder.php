<?php

namespace Database\Seeders;

use App\Modules\Billing\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'code' => 'free',
                'name' => 'Free Tier',
                'description' => 'Paket pemula gratis untuk eksplorasi dan kebutuhan personal creator.',
                'price_monthly' => 0.00,
                'price_yearly' => 0.00,
                'max_brands' => 1,
                'max_social_accounts' => 3,
                'max_team_members' => 1,
                'storage_limit_bytes' => 1073741824, // 1 GB
                'monthly_post_limit' => 30,
                'monthly_ai_credits' => 5000,
                'features' => [
                    '1 Brand Workspace',
                    '3 Akun Media Sosial',
                    '30 Postingan per Bulan',
                    '5.000 AI Credits',
                    '1 GB Penyimpanan Cloud',
                    'Analitik Standar',
                ],
                'is_active' => true,
                'display_order' => 1,
            ],
            [
                'code' => 'starter',
                'name' => 'Starter Plan',
                'description' => 'Cocok untuk agensi kecil atau bisnis yang baru mulai bertumbuh.',
                'price_monthly' => 149000.00,
                'price_yearly' => 1430000.00, // Diskon ~20%
                'max_brands' => 2,
                'max_social_accounts' => 6,
                'max_team_members' => 2,
                'storage_limit_bytes' => 5368709120, // 5 GB
                'monthly_post_limit' => 150,
                'monthly_ai_credits' => 25000,
                'features' => [
                    '2 Brand Workspace',
                    '6 Akun Media Sosial',
                    '150 Postingan per Bulan',
                    '25.000 AI Credits',
                    '5 GB Penyimpanan Cloud',
                    'Kalender Konten Drag-and-Drop',
                    'Ekspor Laporan PDF Dasar',
                ],
                'is_active' => true,
                'display_order' => 2,
            ],
            [
                'code' => 'pro',
                'name' => 'Pro Creator',
                'description' => 'Pilihan paling populer bagi agensi kreatif dan tim media sosial aktif.',
                'price_monthly' => 349000.00,
                'price_yearly' => 3350000.00,
                'max_brands' => 5,
                'max_social_accounts' => 15,
                'max_team_members' => 5,
                'storage_limit_bytes' => 21474836480, // 20 GB
                'monthly_post_limit' => 500,
                'monthly_ai_credits' => 100000,
                'features' => [
                    '5 Brand Workspace',
                    '15 Akun Media Sosial Terhubung',
                    '500 Postingan per Bulan',
                    '100.000 AI Credits Studio',
                    '20 GB Media Library Storage',
                    'Alur Persetujuan Konten (Review & Approval)',
                    'Ekspor Laporan PDF & Excel Lengkap',
                    'AI Video Script & Repurposing',
                ],
                'is_active' => true,
                'display_order' => 3,
            ],
            [
                'code' => 'business',
                'name' => 'Business Scale',
                'description' => 'Solusi lengkap bagi korporasi dan digital agency skala menengah.',
                'price_monthly' => 799000.00,
                'price_yearly' => 7670000.00,
                'max_brands' => 15,
                'max_social_accounts' => 45,
                'max_team_members' => 15,
                'storage_limit_bytes' => 107374182400, // 100 GB
                'monthly_post_limit' => 2500,
                'monthly_ai_credits' => 350000,
                'features' => [
                    '15 Brand Workspace',
                    '45 Akun Media Sosial',
                    '2.500 Postingan per Bulan',
                    '350.000 AI Credits',
                    '100 GB Penyimpanan Terdedikasi',
                    'Granular RBAC & Audit Logs Lengkap',
                    'Antrean Prioritas Penerbitan Konten',
                    'Notifikasi Multi-Kanal (Telegram + Email)',
                ],
                'is_active' => true,
                'display_order' => 4,
            ],
            [
                'code' => 'enterprise',
                'name' => 'Enterprise Cloud',
                'description' => 'Performa tanpa batas dengan dukungan SLA enterprise dan infrastruktur khusus.',
                'price_monthly' => 1999000.00,
                'price_yearly' => 19190000.00,
                'max_brands' => 50,
                'max_social_accounts' => 150,
                'max_team_members' => 50,
                'storage_limit_bytes' => 536870912000, // 500 GB
                'monthly_post_limit' => 10000,
                'monthly_ai_credits' => 1500000,
                'features' => [
                    '50 Brand Workspace',
                    '150 Akun Media Sosial',
                    '10.000 Postingan per Bulan',
                    '1.500.000 AI Credits Studio',
                    '500 GB Media Storage',
                    'Dedicated Account Manager & SLA 99.9%',
                    'Custom Integrasi & Custom Domain',
                    'Dedicated Horizon Worker Pool',
                ],
                'is_active' => true,
                'display_order' => 5,
            ],
        ];

        foreach ($plans as $p) {
            Plan::updateOrCreate(['code' => $p['code']], $p);
        }
    }
}
