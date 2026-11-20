<?php

namespace Database\Seeders;

use App\Modules\Admin\Models\FeatureFlag;
use App\Modules\Admin\Models\SystemSetting;
use App\Modules\CMS\Models\CmsSection;
use Illuminate\Database\Seeder;

class CmsAndFeatureFlagSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Seed CMS Landing Page Sections
        $sections = [
            [
                'section_key' => 'hero',
                'title' => 'Otomasi Media Sosial Bertenaga AI untuk Agensi & Kreator Modern',
                'content_payload' => [
                    'badge' => 'AwakAi 2.0 • Solusi Manajemen Konten Lintas Platform',
                    'subtitle' => 'Kelola multi-brand, buat konten dengan AI terarah, jadwalkan penerbitan ke 6 platform resmi, dan tinjau alur persetujuan dalam satu ruang kerja terpadu.',
                    'primary_cta' => 'Mulai Uji Coba Gratis',
                    'secondary_cta' => 'Jadwalkan Demo',
                    'metrics' => [
                        ['label' => 'Platform Resmi', 'value' => '6 Kanal'],
                        ['label' => 'Konten Terbit', 'value' => '1.2M+'],
                        ['label' => 'Efisiensi Waktu Tim', 'value' => '85%'],
                        ['label' => 'SLA Ketersediaan', 'value' => '99.9%'],
                    ],
                ],
                'display_order' => 1,
                'is_active' => true,
            ],
            [
                'section_key' => 'features',
                'title' => 'Fitur Unggulan Dirancang untuk Skalabilitas Agensi',
                'content_payload' => [
                    'items' => [
                        [
                            'icon' => 'Share2',
                            'title' => 'Multi-Platform Direct Publishing',
                            'description' => 'Terbitkan konten secara bersamaan atau terjadwal ke Instagram, Facebook, YouTube, TikTok, LinkedIn, dan Telegram tanpa perantara manual.',
                        ],
                        [
                            'icon' => 'Sparkles',
                            'title' => 'AI Content Studio & Brand Voice',
                            'description' => 'Hasilkan caption cerdas, rekomendasi hashtag, ide konten viral, dan skrip video pendek sesuai panduan gaya bahasa brand Anda.',
                        ],
                        [
                            'icon' => 'CheckSquare',
                            'title' => 'Multi-Level Approval Workflow',
                            'description' => 'Lindungi reputasi brand dengan alur persetujuan berjenjang: Creator submit, Manager review, dan Publisher terbitkan.',
                        ],
                        [
                            'icon' => 'Calendar',
                            'title' => 'Kalender Konten Drag-and-Drop',
                            'description' => 'Atur jadwal publikasi mingguan dan bulanan secara visual dengan fitur geser-dan-lepas yang otomatis memperbarui antrean Redis.',
                        ],
                        [
                            'icon' => 'BarChart3',
                            'title' => 'Analitik Resmi & Ekspor Laporan',
                            'description' => 'Pantau metrik resmi seperti reach, impresi, dan engagement rate, serta ekspor laporan eksekutif ke PDF dan Excel.',
                        ],
                        [
                            'icon' => 'ShieldCheck',
                            'title' => 'Multi-Tenant & Granular RBAC',
                            'description' => 'Kelola beberapa perusahaan dan brand secara terisolasi penuh dengan hak akses berbasis peran (Role-Based Access Control).',
                        ],
                    ],
                ],
                'display_order' => 2,
                'is_active' => true,
            ],
            [
                'section_key' => 'testimonials',
                'title' => 'Dipercaya oleh Ratusan Agensi Digital dan Brand Terkemuka',
                'content_payload' => [
                    'items' => [
                        [
                            'quote' => 'AwakAi memangkas waktu penjadwalan konten tim kami hingga 70%. Alur approval internalnya membuat klien merasa sangat aman.',
                            'author' => 'Budi Santoso',
                            'role' => 'Creative Director, Nusantara Agency',
                            'rating' => 5,
                        ],
                        [
                            'quote' => 'AI Studio yang terhubung dengan Brand Voice menghasilkan caption yang langsung konsisten tanpa perlu edit berulang-ulang.',
                            'author' => 'Siti Rahmawati',
                            'role' => 'Head of Social Media, Kopi Senja',
                            'rating' => 5,
                        ],
                        [
                            'quote' => 'Laporan PDF resmi AwakAi sangat memudahkan kami saat presentasi performa bulanan ke direksi.',
                            'author' => 'Hendra Wijaya',
                            'role' => 'Digital Marketing Lead, TechVenture',
                            'rating' => 5,
                        ],
                    ],
                ],
                'display_order' => 3,
                'is_active' => true,
            ],
            [
                'section_key' => 'faqs',
                'title' => 'Pertanyaan yang Sering Diajukan (FAQ)',
                'content_payload' => [
                    'items' => [
                        [
                            'question' => 'Platform media sosial apa saja yang didukung?',
                            'answer' => 'AwakAi mendukung 6 platform resmi: Instagram (Business/Creator), Facebook Pages, YouTube, TikTok, LinkedIn, dan Telegram Channels/Groups.',
                        ],
                        [
                            'question' => 'Apakah akun saya aman dan mematuhi aturan platform?',
                            'answer' => 'Sangat aman. AwakAi hanya menggunakan API resmi dari Meta, Google, TikTok, LinkedIn, dan Telegram dengan otorisasi OAuth 2.0 dan token terenkripsi AES-256-CBC.',
                        ],
                        [
                            'question' => 'Bagaimana cara kerja kredit AI di AwakAi?',
                            'answer' => 'Setiap paket langganan dilengkapi kuota bulanan AI Credits yang dipotong secara atomik berdasarkan token input/output model Gemini 1.5 Flash atau GPT-4o Mini.',
                        ],
                        [
                            'question' => 'Bisakah saya membatalkan langganan kapan saja?',
                            'answer' => 'Ya, Anda dapat membatalkan atau mengubah paket langganan Anda kapan saja langsung dari dashboard Billing tanpa kontrak terikat.',
                        ],
                    ],
                ],
                'display_order' => 4,
                'is_active' => true,
            ],
            [
                'section_key' => 'cta',
                'title' => 'Tingkatkan Kecepatan & Kualitas Konten Media Sosial Anda Hari Ini',
                'content_payload' => [
                    'subtitle' => 'Daftar sekarang dan nikmati akses penuh ke seluruh fitur unggulan AwakAi selama 14 hari tanpa kartu kredit.',
                    'button_text' => 'Mulai Uji Coba Gratis Sekarang',
                    'guarantee' => 'Tanpa komitmen • Pembatalan instan • Data aman terenkripsi',
                ],
                'display_order' => 5,
                'is_active' => true,
            ],
        ];

        foreach ($sections as $s) {
            CmsSection::updateOrCreate(['section_key' => $s['section_key']], $s);
        }

        // 2. Seed Feature Flags
        $flags = [
            [
                'name' => 'ai_video_script',
                'description' => 'Generator skrip video pendek (TikTok, Reels, Shorts) dengan context brand voice.',
                'is_globally_enabled' => true,
                'enabled_company_ids' => [],
            ],
            [
                'name' => 'tiktok_publishing',
                'description' => 'Penerbitan otomatis langsung ke akun TikTok via Content Posting API.',
                'is_globally_enabled' => true,
                'enabled_company_ids' => [],
            ],
            [
                'name' => 'telegram_auto_publish',
                'description' => 'Penerbitan pesan instan ke kanal dan grup Telegram via Bot API.',
                'is_globally_enabled' => true,
                'enabled_company_ids' => [],
            ],
            [
                'name' => 'advanced_analytics_pdf',
                'description' => 'Ekspor laporan komprehensif performa berkas PDF eksekutif dan Excel .xlsx.',
                'is_globally_enabled' => true,
                'enabled_company_ids' => [],
            ],
            [
                'name' => 'granularity_rbac',
                'description' => 'Manajemen hak akses pengguna tingkat lanjut dan audit logs lengkap.',
                'is_globally_enabled' => true,
                'enabled_company_ids' => [],
            ],
        ];

        foreach ($flags as $f) {
            FeatureFlag::updateOrCreate(['name' => $f['name']], $f);
        }

        // 3. Seed System Settings
        $settings = [
            [
                'key' => 'platform_maintenance_mode',
                'value' => ['enabled' => false, 'message' => 'AwakAi sedang dalam pemeliharaan berkala.'],
                'description' => 'Mode pemeliharaan sistem global',
            ],
            [
                'key' => 'global_max_upload_size_mb',
                'value' => ['size_mb' => 500],
                'description' => 'Batas maksimal ukuran berkas unggahan per media',
            ],
            [
                'key' => 'default_ai_provider',
                'value' => ['provider' => 'gemini', 'fallback' => 'openai'],
                'description' => 'Penyedia model AI utama sistem',
            ],
        ];

        foreach ($settings as $st) {
            SystemSetting::updateOrCreate(['key' => $st['key']], $st);
        }
    }
}
