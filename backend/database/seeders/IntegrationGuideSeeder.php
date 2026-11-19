<?php

namespace Database\Seeders;

use App\Modules\Social\Models\IntegrationGuide;
use App\Modules\Social\Models\SocialPlatform;
use Illuminate\Database\Seeder;

class IntegrationGuideSeeder extends Seeder
{
    public function run(): void
    {
        $platforms = SocialPlatform::all()->keyBy('code');

        $guides = [
            'instagram' => [
                'title' => 'Cara Menghubungkan Akun Instagram Bisnis / Kreator',
                'step_instructions' => [
                    'Ubah akun Instagram Anda menjadi akun Profesional (Bisnis atau Kreator) di aplikasi Instagram.',
                    'Hubungkan akun Instagram Profesional Anda ke sebuah Facebook Page yang Anda kelola sebagai Administrator.',
                    'Pastikan izin akses "Allow access to Messages & Content in Inbox/Feed" diaktifkan.',
                    'Klik tombol "Hubungkan Akun" di AwakAi dan berikan persetujuan akses Meta OAuth untuk halaman terkait.',
                ],
                'troubleshooting_notes' => 'Jika akun Instagram tidak muncul dalam daftar, pastikan Facebook Page Anda memiliki izin Admin penuh dan otorisasi dua faktor (2FA) di Meta Business Suite telah aktif.',
            ],
            'facebook' => [
                'title' => 'Panduan Menghubungkan Halaman Facebook (Facebook Page)',
                'step_instructions' => [
                    'Pastikan Anda memiliki peran Administrator pada Facebook Page yang ingin dihubungkan.',
                    'Klik tombol "Hubungkan Facebook" pada dashboard AwakAi.',
                    'Pilih Halaman Facebook yang ingin Anda integrasikan saat dialog Meta OAuth muncul.',
                    'Berikan izin untuk mempublikasikan postingan dan membaca interaksi.',
                ],
                'troubleshooting_notes' => 'Profil Facebook pribadi tidak didukung oleh API resmi Meta untuk penerbitan terjadwal otomatis. Pastikan menggunakan Facebook Page.',
            ],
            'youtube' => [
                'title' => 'Panduan Menghubungkan Channel YouTube',
                'step_instructions' => [
                    'Pastikan Anda masuk ke Akun Google yang memiliki Channel YouTube aktif.',
                    'Klik tombol "Hubungkan YouTube" di AwakAi.',
                    'Pilih Channel YouTube yang sesuai dan izinkan otorisasi YouTube Data API v3 (Upload & Read).',
                ],
                'troubleshooting_notes' => 'Pastikan verifikasi nomor telepon pada Channel YouTube telah selesai agar akun diizinkan mengunggah video berdurasi lebih dari 15 menit atau Custom Thumbnail.',
            ],
            'tiktok' => [
                'title' => 'Panduan Menghubungkan Akun TikTok',
                'step_instructions' => [
                    'Masuk ke akun TikTok Anda (Bisnis atau Pribadi).',
                    'Klik tombol "Hubungkan TikTok" di AwakAi.',
                    'Beri izin aplikasi AwakAi untuk mengunggah video secara langsung (Direct Post).',
                ],
                'troubleshooting_notes' => 'Jika status penerbitan mengalami penundaan, TikTok mungkin sedang memproses peninjauan konten otomatis (Community Guidelines compliance check).',
            ],
            'linkedin' => [
                'title' => 'Panduan Menghubungkan LinkedIn Company Page & Profile',
                'step_instructions' => [
                    'Pastikan Anda berstatus Super Admin atau Content Admin pada LinkedIn Page organisasi Anda.',
                    'Klik tombol "Hubungkan LinkedIn" di AwakAi.',
                    'Beri izin w_organization_social dan w_member_social.',
                ],
                'troubleshooting_notes' => 'Token LinkedIn kedaluwarsa setelah 60 hari. Sistem AwakAi akan otomatis memperbarui token jika masih dalam rentang masa aktif.',
            ],
            'telegram' => [
                'title' => 'Panduan Menghubungkan Channel / Supergroup Telegram',
                'step_instructions' => [
                    'Buka aplikasi Telegram dan cari bot resmi @BotFather.',
                    'Kirimkan perintah /newbot dan ikuti petunjuk untuk membuat bot baru serta salin HTTP API Token yang diberikan.',
                    'Buka Channel atau Supergroup Telegram Anda, buka pengaturan Administrator, lalu tambahkan bot Anda sebagai Admin dengan hak akses "Post Messages".',
                    'Dapatkan Chat ID Channel (misal: @nama_channel atau -100xxxxxxxxxx).',
                    'Masukkan Token Bot dan Chat ID ke formulir Telegram di AwakAi, lalu klik Simpan.',
                ],
                'troubleshooting_notes' => 'Pastikan bot telah ditambahkan sebagai Administrator dengan izin Post Messages sebelum mengirimkan pesan atau melakukan uji koneksi.',
            ],
        ];

        foreach ($guides as $platformCode => $guideData) {
            if (isset($platforms[$platformCode])) {
                IntegrationGuide::updateOrCreate(
                    ['platform_id' => $platforms[$platformCode]->id],
                    [
                        'title' => $guideData['title'],
                        'step_instructions' => $guideData['step_instructions'],
                        'troubleshooting_notes' => $guideData['troubleshooting_notes'],
                    ]
                );
            }
        }
    }
}
