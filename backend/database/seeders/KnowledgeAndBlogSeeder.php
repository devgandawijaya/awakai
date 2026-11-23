<?php

namespace Database\Seeders;

use App\Modules\CMS\Models\BlogPost;
use App\Modules\Support\Models\KnowledgeArticle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class KnowledgeAndBlogSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Knowledge Base Articles
        $articles = [
            [
                'title' => 'Panduan Menghubungkan Akun Instagram Business & Creator',
                'slug' => 'panduan-koneksi-instagram-business',
                'category' => 'integration',
                'content' => "Untuk menghubungkan Instagram ke AwakAi:\n1. Pastikan akun Instagram Anda bertipe Business atau Creator.\n2. Akun Instagram wajib terhubung ke salah satu Facebook Page yang Anda kelola sebagai Administrator.\n3. Masuk ke menu 'Akun Terhubung' di AwakAi, klik tombol 'Hubungkan Instagram'.\n4. Berikan izin otorisasi `instagram_basic`, `instagram_content_publish`, dan `pages_read_engagement`.\n5. Pilih akun Instagram yang ingin disinkronkan ke brand Anda.",
                'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'display_order' => 1,
            ],
            [
                'title' => 'Cara Publikasi Otomatis ke TikTok via Direct Post API',
                'slug' => 'panduan-publikasi-tiktok-direct-post',
                'category' => 'integration',
                'content' => "AwakAi mendukung publikasi langsung video ke TikTok:\n1. Video wajib memiliki rasio vertikal 9:16 (resolusi minimal 720x1280).\n2. Format file video wajib MP4 atau WebM dengan durasi antara 3 detik hingga 10 menit.\n3. FFmpeg di server AwakAi akan memvalidasi audio stream AAC dan video codec H.264 sebelum proses upload.\n4. Otorisasi scope `video.publish` dan `video.upload` di halaman login TikTok.",
                'video_url' => null,
                'display_order' => 2,
            ],
            [
                'title' => 'Menyiapkan Telegram Bot untuk Penerbitan Channel & Grup',
                'slug' => 'panduan-setup-telegram-bot',
                'category' => 'integration',
                'content' => "Panduan integrasi Telegram Bot:\n1. Buka aplikasi Telegram dan cari @BotFather.\n2. Kirim pesan `/newbot` dan ikuti instruksi untuk membuat bot dan mendapatkan Bot Token (contoh: `123456:ABC-DEF1234ghIkl-zyx57W2v1u123ew11`).\n3. Tambahkan bot Anda sebagai Administrator di Channel atau Grup target Anda dengan hak akses 'Post Messages'.\n4. Dapatkan Chat ID Channel (contoh: `@nama_channel` atau ID numerik `-100xxxxxxx`).\n5. Masukkan Bot Token dan Chat ID pada form AwakAi.",
                'video_url' => null,
                'display_order' => 3,
            ],
            [
                'title' => 'Cara Kerja Alur Review & Persetujuan Konten (Approval Workflow)',
                'slug' => 'panduan-approval-workflow',
                'category' => 'guide',
                'content' => "Alur persetujuan di AwakAi menjamin konten tidak terbit tanpa izin atasan:\n1. Content Creator membuat draft dan menekan tombol 'Ajukan Review'.\n2. Status konten berubah menjadi `Pending Approval`.\n3. Manager atau Admin menerima notifikasi in-app dan email.\n4. Manager dapat memberikan komentar revisi ('Revision Required') atau menyetujui ('Approved').\n5. Konten yang disetujui otomatis masuk status 'Scheduled' dan dieksekusi oleh queue scheduler tepat pada waktunya.",
                'video_url' => null,
                'display_order' => 4,
            ],
            [
                'title' => 'FAQ: Apa yang Terjadi Jika Kuota Postingan atau AI Habis?',
                'slug' => 'faq-kuota-habis-dan-upgrade',
                'category' => 'faq',
                'content' => "Ketika kuota bulanan habis:\n- Sistem akan menolak pembuatan postingan baru dengan respon HTTP 402 Payment Required dan notifikasi peringatan.\n- Postingan yang sudah dijadwalkan sebelumnya tetap akan dipublikasikan sesuai jadwal.\n- Pemakaian AI generation akan diblokir sementara sampai siklus billing bulanan reset atau Anda melakukan upgrade ke tier paket yang lebih tinggi di menu 'Langganan & Kuota'.",
                'video_url' => null,
                'display_order' => 5,
            ],
            [
                'title' => 'Catatan Rilis v1.0.0 — AwakAi Enterprise Social Suite',
                'slug' => 'release-notes-v1-0-0',
                'category' => 'release_notes',
                'content' => "Selamat datang di AwakAi SaaS v1.0.0!\n- Multi-Tenant Workspace dengan enkripsi token AES-256-CBC.\n- Integrasi resmi 6 platform: Instagram, Facebook, YouTube, TikTok, LinkedIn, Telegram.\n- Dedicated Fault-Tolerant Redis Queues dengan Horizon worker.\n- AI Content Studio bertenaga Google Gemini & OpenAI.\n- Transcoding video FFmpeg otomatis dan kompresi media.\n- Dynamic billing dengan Midtrans, Xendit, dan Stripe.",
                'video_url' => null,
                'display_order' => 6,
            ],
        ];

        foreach ($articles as $art) {
            KnowledgeArticle::updateOrInsert(
                ['slug' => $art['slug']],
                array_merge($art, [
                    'id' => (string) Str::uuid(),
                    'is_published' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])
            );
        }

        // 2. Blog Posts
        $posts = [
            [
                'title' => '7 Strategi Mengembangkan Engagement Instagram Reels di Tahun 2026',
                'slug' => 'strategi-mengembangkan-engagement-instagram-reels-2026',
                'excerpt' => 'Pelajari formula hook 3 detik pertama, pemanfaatan audio trending, dan timing jadwal posting optimal untuk melipatgandakan jangkauan organik akun bisnis Anda.',
                'content' => "Dalam ekosistem media sosial modern, algoritma Meta memprioritaskan watch time dan share rate. Gunakan AI Caption Generator AwakAi untuk menyusun headline yang memicu rasa penasaran tanpa clickbait berlebihan...",
                'category' => 'tips',
                'author_name' => 'Dimas Wicaksono (Content Strategist)',
                'published_at' => now()->subDays(3),
            ],
            [
                'title' => 'Panduan Brand Voice: Mengapa Konsistensi Gaya Bahasa Krusial untuk Agensi',
                'slug' => 'panduan-brand-voice-konsistensi-gaya-bahasa-agensi',
                'excerpt' => 'Bagaimana menyuntikkan tone of voice unik setiap klien ke dalam AI generator tanpa kehilangan jati diri brand.',
                'content' => "Brand voice adalah DNA komunikasi perusahaan. Di AwakAi, setiap brand memiliki konfigurasi sistem guidelines sendiri sehingga copy yang dihasilkan AI selalu selaras dengan kepribadian brand klien...",
                'category' => 'strategy',
                'author_name' => 'Anisa Rahma (Creative Director)',
                'published_at' => now()->subDays(7),
            ],
            [
                'title' => 'Otomasi Multi-Platform Publishing: Cara Menghemat 20 Jam Kerja Tim Setiap Minggu',
                'slug' => 'otomasi-multi-platform-publishing-hemat-waktu-tim',
                'excerpt' => 'Studi kasus agensi kreatif beralih dari posting manual ke pipeline antrean dedicated queue otomatis AwakAi.',
                'content' => "Posting konten secara manual di 5 platform berbeda untuk 10 klien membutuhkan waktu lebih dari 30 jam per minggu dan rentan salah akun. Dengan publishing pipeline AwakAi, satu kampanye terdistribusi secara akurat dengan variasi format spesifik...",
                'category' => 'case_study',
                'author_name' => 'Tim Riset AwakAi',
                'published_at' => now()->subDays(12),
            ],
        ];

        foreach ($posts as $post) {
            BlogPost::updateOrInsert(
                ['slug' => $post['slug']],
                array_merge($post, [
                    'id' => (string) Str::uuid(),
                    'is_published' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])
            );
        }
    }
}
