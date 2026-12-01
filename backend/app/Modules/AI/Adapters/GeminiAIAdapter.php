<?php

namespace App\Modules\AI\Adapters;

use App\Modules\AI\Contracts\AIProviderInterface;
use App\Modules\AI\DTOs\AIPromptPayloadDTO;
use App\Modules\AI\DTOs\AITextResultDTO;
use App\Modules\AI\Models\AiProvider;
use App\Modules\Company\Models\Company;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiAIAdapter implements AIProviderInterface
{
    protected string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta';

    public function generateText(AIPromptPayloadDTO $payload): AITextResultDTO
    {
        $isByok = false;
        $apiKey = null;

        // 1. Check if tenant company has custom BYOK key configured
        if (!empty($payload->companyId)) {
            $company = Company::find($payload->companyId);
            if ($company && $company->custom_ai_enabled) {
                $customKey = $company->getCustomApiKey('gemini');
                if (!empty($customKey)) {
                    $apiKey = $customKey;
                    $isByok = true;
                }
            }
        }

        // 2. Fallback to active platform master key from database or .env
        if (empty($apiKey)) {
            $provider = AiProvider::where('name', 'gemini')->where('is_active', true)->first();
            $dbKey = $provider?->getApiKey();
            if (!empty($dbKey) && !str_contains($dbKey, 'mock') && !str_contains($dbKey, 'demo')) {
                $apiKey = $dbKey;
            } else {
                $apiKey = config('services.gemini.api_key', env('GEMINI_API_KEY'));
            }
        }

        $model = $payload->modelCode ?: 'gemini-2.0-flash';

        $isTesting = defined('PHPUNIT_COMPOSER_INSTALL') || app()->runningUnitTests() || app()->environment('testing');

        // In test environment, allow Http::fake() to intercept real HTTP calls
        if ($isTesting) {
            $apiKey = $apiKey ?: 'test-gemini-key';
        } elseif (empty($apiKey) || str_contains($apiKey, 'mock') || str_contains($apiKey, 'demo')) {
            // If no real API key is configured or set to mock, produce high-fidelity simulated response
            return $this->generateMockResponse($payload, $model, $isByok);
        }

        $endpoint = "{$this->baseUrl}/models/{$model}:generateContent?key={$apiKey}";

        // Build parts (support text + multimodal inlineMedia such as audio/image)
        $userParts = [];
        if (!empty($payload->inlineMedia) && isset($payload->inlineMedia['mime_type'], $payload->inlineMedia['data'])) {
            $userParts[] = [
                'inline_data' => [
                    'mime_type' => $payload->inlineMedia['mime_type'],
                    'data' => $payload->inlineMedia['data'],
                ],
            ];
        }
        $userParts[] = ['text' => $payload->userPrompt];

        $requestBody = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $userParts,
                ],
            ],
            'generationConfig' => [
                'temperature' => $payload->temperature,
                'maxOutputTokens' => $payload->maxTokens,
            ],
        ];

        if (!empty($payload->systemInstruction)) {
            $requestBody['systemInstruction'] = [
                'parts' => [
                    ['text' => $payload->systemInstruction],
                ],
            ];
        }

        if ($payload->requireJson) {
            $requestBody['generationConfig']['responseMimeType'] = 'application/json';
        }

        try {
            $response = Http::timeout(30)->withHeaders([
                'Content-Type' => 'application/json',
            ])->post($endpoint, $requestBody);

            if (!$response->successful()) {
                $errorMsg = $response->json('error.message', 'Gemini API call failed.');
                if ($isByok) {
                    return AITextResultDTO::failure("BYOK Gemini API Error [{$response->status()}]: {$errorMsg}", $model);
                }
                Log::warning("Gemini AI API returned error [{$response->status()}]: {$errorMsg}. Falling back to safe mock mode.");
                return $this->generateMockResponse($payload, $model, $isByok);
            }

            $data = $response->json();
            $rawText = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
            $promptTokens = $data['usageMetadata']['promptTokenCount'] ?? (int)(mb_strlen($payload->userPrompt) / 4);
            $completionTokens = $data['usageMetadata']['candidatesTokenCount'] ?? (int)(mb_strlen($rawText) / 4);

            $structuredData = null;
            if ($payload->requireJson && !empty($rawText)) {
                $cleaned = trim($rawText);
                if (str_starts_with($cleaned, '```json')) {
                    $cleaned = preg_replace('/^```json\s*/i', '', $cleaned);
                    $cleaned = preg_replace('/\s*```$/i', '', $cleaned);
                } elseif (str_starts_with($cleaned, '```')) {
                    $cleaned = preg_replace('/^```\s*/i', '', $cleaned);
                    $cleaned = preg_replace('/\s*```$/i', '', $cleaned);
                }
                $structuredData = json_decode(trim($cleaned), true);
            }

            return AITextResultDTO::successful(
                rawText: $rawText,
                structuredData: $structuredData,
                promptTokens: $promptTokens,
                completionTokens: $completionTokens,
                modelUsed: $model,
                rawResponse: $data,
                isByok: $isByok
            );
        } catch (Exception $e) {
            if ($isByok) {
                return AITextResultDTO::failure("BYOK Gemini API Exception: {$e->getMessage()}", $model);
            }
            Log::warning("Gemini AI Exception: {$e->getMessage()}. Using fallback simulator.");
            return $this->generateMockResponse($payload, $model, $isByok);
        }
    }

    public function calculateCost(int $promptTokens, int $completionTokens, string $model): int
    {
        $multiplier = str_contains($model, 'pro') ? 2 : 1;
        $totalTokens = $promptTokens + $completionTokens;

        return max(10, (int)ceil($totalTokens * $multiplier / 10));
    }

    protected function generateMockResponse(AIPromptPayloadDTO $payload, string $model, bool $isByok): AITextResultDTO
    {
        $prompt = $payload->userPrompt;
        $structured = [];

        if (str_contains($prompt, '"key_takeaways"')) {
            $structured = [
                'summary' => 'Artikel ini membahas strategi terkini untuk pertumbuhan bisnis, konsistensi publikasi, dan optimalisasi keterlibatan audiens di berbagai saluran media sosial.',
                'key_takeaways' => [
                    'Penerapan otomatisasi dan konsistensi publikasi mempercepat performa kampanye.',
                    'Menyesuaikan format pesan per platform meningkatkan keterlibatan audiens.',
                    'Pemanfaatan AI mempercepat produksi konten lintas saluran tanpa kehilangan karakter brand.'
                ],
                'social_posts' => [
                    [
                        'platform' => 'instagram',
                        'hook' => '🚀 Rahasia Meningkatkan Performa Konten Anda Hari Ini!',
                        'caption' => "Mau tahu cara membawa performa konten Anda ke level berikutnya? ✨\n\nKuncinya ada pada relevansi, hook yang memikat, dan konsistensi jadwal tayang.\n\n💬 Bagikan pandangan Anda di kolom komentar & cek link di bio!",
                        'hashtags' => ['#AwakAi', '#SocialMediaStrategy', '#ContentCreator', '#DigitalMarketing']
                    ],
                    [
                        'platform' => 'facebook',
                        'hook' => '💡 Sudahkah strategi konten Anda menjangkau audiens yang tepat?',
                        'caption' => "Banyak tim menghabiskan waktu berjam-jam menyusun konten manual. Dengan alur terstruktur, Anda bisa menjaga kualitas pesan sekaligus tetap konsisten setiap hari.\n\nMenurut Anda, platform mana yang paling berdampak untuk bisnis Anda saat ini?",
                        'hashtags' => ['#BisnisDigital', '#SocialMediaMarketing', '#AwakAi']
                    ],
                    [
                        'platform' => 'youtube',
                        'hook' => 'Strategi Konten Multi-Platform yang Terbukti Efektif!',
                        'caption' => "Ringkasan strategi praktis untuk mengoptimalkan distribusi konten di seluruh media sosial Anda. Subscribe untuk tips otomatisasi dan growth marketing berikutnya!",
                        'hashtags' => ['#Shorts', '#YouTubeShorts', '#DigitalMarketing', '#AwakAi']
                    ],
                    [
                        'platform' => 'tiktok',
                        'hook' => 'Stop buang-buang waktu bikin konten kalau belum tahu 3 hal ini!',
                        'caption' => "Bongkar rahasia cara bikin konten yang beneran hasilin engagement & konversi. Tonton sampai habis ya! 🔥",
                        'hashtags' => ['#tipsbisnis', '#contentstrategy', '#fyp', '#awakai']
                    ],
                    [
                        'platform' => 'linkedin',
                        'hook' => 'Memahami Paradigma Baru Pemasaran Digital: Dari Volume Menuju Relevansi Strategis',
                        'caption' => "Kunci utama diferensiasi brand saat ini bukan sekadar seberapa sering kita memposting, melainkan kedalaman nilai yang disampaikan.\n\n1. Relevansi pesan melipatgandakan retensi.\n2. Otomatisasi membebaskan tim untuk fokus pada strategi.\n\nBagaimana tim Anda mengatur distribusi konten lintas platform?",
                        'hashtags' => ['#BusinessStrategy', '#MarketingLeadership', '#DigitalTransformation']
                    ],
                    [
                        'platform' => 'telegram',
                        'hook' => '⚡️ Quick Digest: Wawasan Utama Artikel',
                        'caption' => "📌 Poin Inti:\n- Otomatisasi cerdas membantu tim bekerja lebih efisien.\n- Sesuaikan gaya komunikasi per kanal sosial.\n- Gunakan kalender terstruktur agar distribusi konten konsisten.",
                        'hashtags' => ['#UpdateTerkini', '#TipsBisnis', '#AwakAiDigest']
                    ],
                ],
                'trending_hashtags' => ['#DigitalMarketing', '#SocialMediaStrategy', '#AwakAi', '#ContentGrowth', '#TrendingNow']
            ];
        } elseif (str_contains($prompt, '"key_timestamps"')) {
            $structured = [
                'video_summary' => 'Video ini merangkum pesan inti secara ringkas, menyoroti masalah utama audiens, solusi praktis, dan ajakan bertindak.',
                'viral_hook' => '⚠️ Rahasia 3 detik pertama yang bikin audiens berhenti scrolling video Anda!',
                'key_timestamps' => [
                    ['timestamp' => '00:00', 'topic' => 'Opening Hook & Masalah Utama'],
                    ['timestamp' => '00:18', 'topic' => 'Pembahasan Solusi & Langkah Praktis'],
                    ['timestamp' => '00:45', 'topic' => 'Kesimpulan & Call to Action (CTA)']
                ],
                'social_posts' => [
                    [
                        'platform' => 'instagram',
                        'hook' => '👀 Wajib tonton sampai akhir kalau Anda mau hasil maksimal!',
                        'caption' => "Video ini merangkum poin-poin krusial yang sering dilewatkan saat merencanakan konten.\n\nSimak breakdown lengkapnya dan simpan (save) Reels ini untuk referensi! 💾",
                        'hashtags' => ['#VideoReels', '#ContentHacks', '#InstagramTips', '#AwakAi']
                    ],
                    [
                        'platform' => 'facebook',
                        'hook' => '🎥 Highlight Video Terbaru: Solusi Praktis untuk Tim Konten',
                        'caption' => "Tonton cuplikan singkat ini dan bagikan ke rekan tim Anda! Poin mana yang paling relevan untuk kampanye bulan ini?",
                        'hashtags' => ['#VideoMarketing', '#TipsKonten', '#AwakAi']
                    ],
                    [
                        'platform' => 'youtube',
                        'hook' => 'Bedah Lengkap Solusi Praktis dalam 60 Detik!',
                        'caption' => "Shorts ini merangkum wawasan penting langsung ke intinya. Subscribe channel kami untuk panduan otomatisasi konten berikutnya!",
                        'hashtags' => ['#Shorts', '#YouTubeShorts', '#TutorialSingkat', '#AwakAi']
                    ],
                    [
                        'platform' => 'tiktok',
                        'hook' => 'Jangan di-skip! Ini alasan kenapa konten Anda sepi audiens.',
                        'caption' => "Terapkan tips di video ini mulai besok dan rasakan perbedaannya. Follow untuk tips konten harian! 🚀",
                        'hashtags' => ['#videoviral', '#tipstiktok', '#edukasikonten', '#fyp']
                    ],
                    [
                        'platform' => 'linkedin',
                        'hook' => 'Refleksi Singkat dari Video Kami Hari Ini',
                        'caption' => "Pesan utama video ini: konsistensi eksekusi mengalahkan ide yang hanya berhenti di catatan. workflow modern membantu tim mengeksekusi lebih cepat dan terukur.",
                        'hashtags' => ['#Productivity', '#ContentStrategy', '#BusinessGrowth']
                    ],
                    [
                        'platform' => 'telegram',
                        'hook' => '🎬 Ringkasan Video Terbaru',
                        'caption' => "Intisari video:\n1. Hook kuat di 3 detik awal.\n2. Fokus pada satu pesan inti yang jelas.\n3. Tutup dengan CTA spesifik.",
                        'hashtags' => ['#VideoSummary', '#AwakAi']
                    ],
                ],
                'trending_hashtags' => ['#VideoMarketing', '#ShortFormVideo', '#ViralHooks', '#AwakAi']
            ];
        } elseif (str_contains($prompt, '"variants"')) {
            $structured = [
                'variants' => [
                    [
                        'platform' => 'instagram',
                        'caption' => "✨ Tingkatkan kualitas & konsistensi konten Anda mulai hari ini!\n\nRingkas, visual, dan siap menarik perhatian di feed maupun Reels. Simpan postingan ini sebagai inspirasi!\n\n👉 Cek link di bio untuk info selengkapnya.",
                        'hashtags' => ['#InstagramMarketing', '#ContentCreator', '#AwakAi']
                    ],
                    [
                        'platform' => 'facebook',
                        'caption' => "Bagaimana cara membuat audiens lebih aktif berinteraksi? Mulailah dengan pesan yang relevan dan akhiri dengan pertanyaan terbuka di kolom komentar!",
                        'hashtags' => ['#FacebookPage', '#CommunityGrowth', '#AwakAi']
                    ],
                    [
                        'platform' => 'youtube',
                        'caption' => "Panduan ringkas mengoptimalkan strategi konten modern agar lebih konsisten dan berdampak. Jangan lupa like & subscribe!",
                        'hashtags' => ['#Shorts', '#YouTubeTips', '#AwakAi']
                    ],
                    [
                        'platform' => 'tiktok',
                        'caption' => "Ini dia trik simpel biar workflow konten kamu makin sat-set tanpa ribet! Simpan & bagikan ke tim kamu 🔥",
                        'hashtags' => ['#fyp', '#contenttips', '#awakai']
                    ],
                    [
                        'platform' => 'linkedin',
                        'caption' => "Efisiensi distribusi konten adalah kunci skalabilitas tim pemasaran modern. Dengan memadukan strategi pesan per kanal dan otomatisasi terjadwal, brand dapat menjaga konsistensi komunikasi secara profesional.",
                        'hashtags' => ['#LinkedInStrategy', '#B2BMarketing', '#AwakAi']
                    ],
                    [
                        'platform' => 'telegram',
                        'caption' => "📢 Update Strategi Konten:\n- Gunakan master pesan lalu sesuaikan gaya tiap platform.\n- Jadwalkan secara konsisten untuk hasil optimal.",
                        'hashtags' => ['#TelegramChannel', '#AwakAi']
                    ],
                ],
            ];
        } elseif (str_contains($prompt, '"captions"')) {
            $structured = [
                'captions' => [
                    [
                        'hook' => '🚀 Siap bikin konten Anda tampil lebih menonjol hari ini?',
                        'body' => 'Dengan pesan yang tepat sasaran dan selaras dengan karakter brand, audiens tidak hanya membaca—mereka berinteraksi dan mengingat nilai yang Anda bawa.',
                        'call_to_action' => 'Simpan postingan ini dan tulis pendapat Anda di kolom komentar!',
                        'hashtags' => ['#AwakAi', '#SmartContent', '#SocialMediaGrowth']
                    ],
                    [
                        'hook' => '💡 Rahasia konten konsisten tanpa kehabisan ide setiap minggu:',
                        'body' => 'Mulai dari satu pesan inti yang kuat, lalu adaptasikan formatnya sesuai karakteristik audiens di tiap platform.',
                        'call_to_action' => 'Klik link di bio untuk mencoba workflow otomatisnya sekarang!',
                        'hashtags' => ['#ContentStrategy', '#DigitalMarketing', '#BrandVoice']
                    ],
                ],
            ];
        } elseif (str_contains($prompt, '"all_hashtags"')) {
            $structured = [
                'categories' => [
                    'niche' => ['#StrategiKonten', '#KontenKreatif', '#AutomasiSosmed'],
                    'popular' => ['#DigitalMarketing', '#SocialMediaTips', '#BisnisOnline'],
                    'brand_community' => ['#AwakAi', '#KreatorIndonesia', '#KomunitasDigital'],
                ],
                'all_hashtags' => ['#StrategiKonten', '#KontenKreatif', '#AutomasiSosmed', '#DigitalMarketing', '#SocialMediaTips', '#BisnisOnline', '#AwakAi', '#KreatorIndonesia'],
            ];
        } elseif (str_contains($prompt, '"ideas"')) {
            $structured = [
                'ideas' => [
                    [
                        'title' => '3 Kesalahan Umum dalam Menulis Hook Pembuka',
                        'pillar' => 'Edukasi',
                        'format' => 'Carousel / Reels',
                        'concept' => 'Bandingkan contoh hook lemah vs hook kuat disertai studi kasus singkat.',
                        'suggested_hook' => '90% orang langsung scroll karena kalimat pertama ini...'
                    ],
                    [
                        'title' => 'Di Balik Layar Workflow Produksi Konten 1 Minggu',
                        'pillar' => 'Storytelling',
                        'format' => 'Short Video / TikTok',
                        'concept' => 'Tunjukkan proses riset ide hingga penjadwalan konten secara transparan.',
                        'suggested_hook' => 'Cara kami menyiapkan konten 7 hari dalam 30 menit!'
                    ],
                    [
                        'title' => 'Checklist Persiapan Kampanye Akhir Bulan',
                        'pillar' => 'Promosi',
                        'format' => 'Single Image / LinkedIn Post',
                        'concept' => 'Ringkas poin aksi yang mudah disimpan oleh audiens target.',
                        'suggested_hook' => 'Simpan checklist ini sebelum kampanye berikutnya dimulai!'
                    ],
                ],
            ];
        } elseif (str_contains($prompt, '"scenes"')) {
            $structured = [
                'title' => 'Naskah Video Pendek Berbasis Retensi Tinggi',
                'target_duration_seconds' => 30,
                'scenes' => [
                    [
                        'timestamp_range' => '00:00 - 00:03',
                        'visual_action' => 'Close-up kreator menatap kamera dengan teks besar muncul cepat',
                        'audio_narration' => 'Stop! Jangan posting konten sebelum cek satu hal penting ini.',
                        'text_on_screen' => 'CEK INI SEBELUM POSTING!'
                    ],
                    [
                        'timestamp_range' => '00:04 - 00:22',
                        'visual_action' => 'Screen recording / demo singkat poin utama dengan transisi dinamis',
                        'audio_narration' => 'Sesuaikan pesan untuk tiap platform agar audiens langsung merasa relevan sejak detik pertama.',
                        'text_on_screen' => 'SESUAIKAN TIAP PLATFORM'
                    ],
                    [
                        'timestamp_range' => '00:23 - 00:30',
                        'visual_action' => 'Kreator menunjuk ke arah tombol follow / link di bio',
                        'audio_narration' => 'Simpan video ini dan follow untuk tips konten harian lainnya!',
                        'text_on_screen' => 'SAVE & FOLLOW!'
                    ],
                ],
                'call_to_action' => 'Simpan video ini dan tulis topik yang ingin dibahas berikutnya di komentar!',
            ];
        } elseif (str_contains($prompt, '"rewrites"')) {
            $structured = [
                'rewrites' => [
                    [
                        'headline' => 'Versi Ringkas & Persuasif',
                        'rewritten_text' => 'Ubah ide Anda menjadi konten yang memikat lebih cepat. Dengan alur yang terarah dan pesan yang tajam, setiap postingan siap mendorong interaksi nyata.',
                        'tone_applied' => 'Persuasif & Jelas'
                    ],
                    [
                        'headline' => 'Versi Storytelling Hangat',
                        'rewritten_text' => 'Konsistensi bukan soal bekerja lebih keras, melainkan memilih sistem yang tepat. Mulai langkah kecil hari ini agar brand Anda selalu hadir di benak audiens.',
                        'tone_applied' => 'Hangat & Menginspirasi'
                    ],
                ],
            ];
        } elseif (str_contains($prompt, '"image_prompts"')) {
            $structured = [
                'image_prompts' => [
                    [
                        'concept_title' => 'Hero Visual Modern & Clean',
                        'prompt_english' => 'Ultra-clean editorial product photography, modern minimalist studio setup, soft volumetric lighting, subtle indigo and warm amber rim light, shallow depth of field, 8k commercial render',
                        'negative_prompt' => 'ugly, blurry, watermark, distorted text, cluttered background, low contrast',
                        'recommended_aspect_ratio' => '1:1',
                        'creative_notes' => 'Komposisi bersih dengan pencahayaan kontras membuat visual menonjol di feed sosial.'
                    ],
                ],
            ];
        } else {
            $structured = [
                'headline' => 'Konten Dihasilkan Otomatis oleh AwakAi',
                'caption' => "Tingkatkan kehadiran digital brand Anda dengan otomatisasi cerdas berbasis AI. Terhubung dengan audiens Anda lebih dekat setiap hari!",
                'hashtags' => ['#AwakAi', '#SmartContent', '#SocialMediaGrowth']
            ];
        }

        $rawJson = json_encode($structured, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        return AITextResultDTO::successful(
            rawText: $rawJson,
            structuredData: $structured,
            promptTokens: 120,
            completionTokens: 280,
            modelUsed: $model,
            rawResponse: ['simulated' => true],
            isByok: $isByok
        );
    }
}
