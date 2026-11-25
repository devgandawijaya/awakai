<?php

namespace App\Modules\AI\Services;

use App\Modules\AI\Adapters\AIProviderFactory;
use App\Modules\AI\DTOs\AIPromptPayloadDTO;
use App\Modules\Brand\Models\Brand;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AIGenerationService
{
    public function __construct(
        protected BrandVoiceContextBuilder $contextBuilder,
        protected AICreditMeteringService $meteringService
    ) {}

    /**
     * Generate engaging platform-optimized captions matching Brand Voice.
     */
    public function generateCaption(string $companyId, string $userId, array $params): array
    {
        $brand = Brand::where('company_id', $companyId)->with('guidelines')->findOrFail($params['brand_id']);
        $language = $params['language'] ?? 'id';
        $tone = $params['tone'] ?? null;
        $platform = $params['platform'] ?? 'instagram';
        $modelCode = $params['model'] ?? 'gemini-2.0-flash';
        $topic = $params['topic'];

        $systemPrompt = $this->contextBuilder->build($brand, $language, $tone);

        $userPrompt = <<<PROMPT
Buatkan 2 variasi caption media sosial yang sangat menarik untuk platform: {$platform}.
Topik/Pesan Konten: "{$topic}"

Patuhi struktur JSON berikut:
{
  "captions": [
    {
      "hook": "Kalimat pembuka yang memicu rasa ingin tahu audiens",
      "body": "Penjelasan inti pesan yang padat, menarik, dan sesuai tone of voice brand",
      "call_to_action": "Instruksi tindakan yang jelas (CTA)",
      "hashtags": ["#tag1", "#tag2", "#tag3"]
    }
  ]
}
PROMPT;

        $payload = new AIPromptPayloadDTO(
            systemInstruction: $systemPrompt,
            userPrompt: $userPrompt,
            modelCode: $modelCode,
            temperature: 0.7,
            requireJson: true
        );

        $adapter = AIProviderFactory::make($modelCode);
        $result = $adapter->generateText($payload);

        if (!$result->success) {
            throw new Exception("AI Caption Generation gagal: {$result->errorMessage}");
        }

        $cost = $adapter->calculateCost($result->promptTokens, $result->completionTokens, $modelCode);
        $metering = $this->meteringService->deductCredits(
            $companyId,
            $userId,
            'caption_generator',
            $result->promptTokens,
            $result->completionTokens,
            $cost,
            $modelCode
        );

        $structured = $result->structuredData ?? [];
        $captions = $structured['captions'] ?? [
            [
                'hook' => 'Temukan inspirasi baru hari ini!',
                'body' => $result->rawText,
                'call_to_action' => 'Tap link di bio untuk informasi selengkapnya!',
                'hashtags' => [],
            ],
        ];

        return [
            'captions' => $captions,
            'credits_used' => $metering['credits_used'],
            'remaining_credits' => $metering['remaining_credits'],
        ];
    }

    /**
     * Generate strategic hashtag sets (niche, trending, high-reach).
     */
    public function generateHashtags(string $companyId, string $userId, array $params): array
    {
        $brand = Brand::where('company_id', $companyId)->with('guidelines')->findOrFail($params['brand_id']);
        $language = $params['language'] ?? 'id';
        $platform = $params['platform'] ?? 'instagram';
        $modelCode = $params['model'] ?? 'gemini-2.0-flash';
        $topic = $params['topic'];

        $systemPrompt = $this->contextBuilder->build($brand, $language);

        $userPrompt = <<<PROMPT
Buatkan strategi hashtag terorganisir untuk topik: "{$topic}" di platform {$platform}.
Kelompokkan menjadi 3 kategori: niche/spesifik, high-volume/populer, dan brand/komunitas.

Patuhi struktur JSON berikut:
{
  "categories": {
    "niche": ["#tag_spesifik1", "#tag_spesifik2"],
    "popular": ["#tag_populer1", "#tag_populer2"],
    "brand_community": ["#tag_komunitas1", "#tag_komunitas2"]
  },
  "all_hashtags": ["#tag1", "#tag2", "#tag3"]
}
PROMPT;

        $payload = new AIPromptPayloadDTO(
            systemInstruction: $systemPrompt,
            userPrompt: $userPrompt,
            modelCode: $modelCode,
            temperature: 0.6,
            requireJson: true
        );

        $adapter = AIProviderFactory::make($modelCode);
        $result = $adapter->generateText($payload);

        if (!$result->success) {
            throw new Exception("AI Hashtag Generation gagal: {$result->errorMessage}");
        }

        $cost = $adapter->calculateCost($result->promptTokens, $result->completionTokens, $modelCode);
        $metering = $this->meteringService->deductCredits(
            $companyId,
            $userId,
            'hashtag_generator',
            $result->promptTokens,
            $result->completionTokens,
            $cost,
            $modelCode
        );

        $structured = $result->structuredData ?? [];

        return [
            'categories' => $structured['categories'] ?? ['niche' => [], 'popular' => [], 'brand_community' => []],
            'all_hashtags' => $structured['all_hashtags'] ?? [],
            'credits_used' => $metering['credits_used'],
            'remaining_credits' => $metering['remaining_credits'],
        ];
    }

    /**
     * Generate content ideas and campaign pillars.
     */
    public function generateIdeas(string $companyId, string $userId, array $params): array
    {
        $brand = Brand::where('company_id', $companyId)->with('guidelines')->findOrFail($params['brand_id']);
        $language = $params['language'] ?? 'id';
        $modelCode = $params['model'] ?? 'gemini-2.0-flash';
        $theme = $params['theme'] ?? 'Ide Konten Bulanan';
        $count = (int)($params['count'] ?? 5);

        $systemPrompt = $this->contextBuilder->build($brand, $language);

        $userPrompt = <<<PROMPT
Hasilkan {$count} ide konten kreatif media sosial untuk tema/industri: "{$theme}".
Kaitkan setiap ide dengan format yang cocok (Reels/TikTok, Carousel edukatif, Single image, atau Story).

Patuhi struktur JSON berikut:
{
  "ideas": [
    {
      "title": "Judul Ide Singkat",
      "pillar": "Edukasi / Hiburan / Promosi / Storytelling",
      "format": "Carousel / Reels / Short / Feed",
      "concept": "Ringkasan konsep isi konten secara jelas",
      "suggested_hook": "Rekomendasi hook 3 detik pertama"
    }
  ]
}
PROMPT;

        $payload = new AIPromptPayloadDTO(
            systemInstruction: $systemPrompt,
            userPrompt: $userPrompt,
            modelCode: $modelCode,
            temperature: 0.8,
            requireJson: true
        );

        $adapter = AIProviderFactory::make($modelCode);
        $result = $adapter->generateText($payload);

        if (!$result->success) {
            throw new Exception("AI Content Idea Generation gagal: {$result->errorMessage}");
        }

        $cost = $adapter->calculateCost($result->promptTokens, $result->completionTokens, $modelCode);
        $metering = $this->meteringService->deductCredits(
            $companyId,
            $userId,
            'idea_generator',
            $result->promptTokens,
            $result->completionTokens,
            $cost,
            $modelCode
        );

        $structured = $result->structuredData ?? [];

        return [
            'ideas' => $structured['ideas'] ?? [],
            'credits_used' => $metering['credits_used'],
            'remaining_credits' => $metering['remaining_credits'],
        ];
    }

    /**
     * Generate high-retention video script (TikTok, Reels, Shorts).
     */
    public function generateScript(string $companyId, string $userId, array $params): array
    {
        $brand = Brand::where('company_id', $companyId)->with('guidelines')->findOrFail($params['brand_id']);
        $language = $params['language'] ?? 'id';
        $platform = $params['platform'] ?? 'tiktok';
        $duration = (int)($params['target_duration_seconds'] ?? 30);
        $modelCode = $params['model'] ?? 'gemini-2.0-flash';
        $coreMessage = $params['core_message'];

        $systemPrompt = $this->contextBuilder->build($brand, $language);

        $userPrompt = <<<PROMPT
Buatkan naskah video pendek berdurasi target {$duration} detik untuk platform {$platform}.
Pesan Utama Konten: "{$coreMessage}"

Format naskah wajib membagi alur menjadi:
1. Hook (detik 0-3 visual & audio memikat)
2. Isi Utama (detik 4 hingga 80% durasi)
3. Call To Action (20% sisa durasi)

Patuhi struktur JSON berikut:
{
  "title": "Judul Naskah",
  "target_duration_seconds": {$duration},
  "scenes": [
    {
      "timestamp_range": "00:00 - 00:03",
      "visual_action": "Tindakan visual kreator / kamera",
      "audio_narration": "Kata-kata narasi suara kreator",
      "text_on_screen": "Teks singkat yang muncul di layar"
    }
  ],
  "call_to_action": "Pesan penutup / ajakan bertindak"
}
PROMPT;

        $payload = new AIPromptPayloadDTO(
            systemInstruction: $systemPrompt,
            userPrompt: $userPrompt,
            modelCode: $modelCode,
            temperature: 0.7,
            requireJson: true
        );

        $adapter = AIProviderFactory::make($modelCode);
        $result = $adapter->generateText($payload);

        if (!$result->success) {
            throw new Exception("AI Video Script Generation gagal: {$result->errorMessage}");
        }

        $cost = $adapter->calculateCost($result->promptTokens, $result->completionTokens, $modelCode);
        $metering = $this->meteringService->deductCredits(
            $companyId,
            $userId,
            'script_generator',
            $result->promptTokens,
            $result->completionTokens,
            $cost,
            $modelCode
        );

        $structured = $result->structuredData ?? [];

        return [
            'script' => $structured,
            'credits_used' => $metering['credits_used'],
            'remaining_credits' => $metering['remaining_credits'],
        ];
    }

    /**
     * Repurpose long-form content (blog, article, notes) into multi-platform posts.
     */
    public function repurposeContent(string $companyId, string $userId, array $params): array
    {
        $brand = Brand::where('company_id', $companyId)->with('guidelines')->findOrFail($params['brand_id']);
        $sourceText = $params['source_content'];
        $modelCode = $params['model'] ?? 'gemini-2.0-flash';
        $language = $params['language'] ?? 'id';

        $systemPrompt = $this->contextBuilder->build($brand, $language);

        $userPrompt = <<<PROMPT
Ubah dan daur ulang (repurpose) teks/artikel berikut menjadi postingan media sosial yang siap terbit untuk 3 platform: Instagram, LinkedIn, dan Telegram.
Sesuaikan gaya bahasa masing-masing:
- Instagram: Visual-oriented, engaging hook, emoji pas, bullet points, CTA link in bio.
- LinkedIn: Profesional, thought-leadership, storytelling, insight bisnis.
- Telegram: Ringkas, to-the-point, informatif, format teks rapi.

Teks Sumber:
"{$sourceText}"

Patuhi struktur JSON berikut:
{
  "variants": [
    {
      "platform": "instagram",
      "caption": "Caption lengkap untuk Instagram",
      "hashtags": ["#tag1", "#tag2"]
    },
    {
      "platform": "linkedin",
      "caption": "Postingan lengkap untuk LinkedIn",
      "hashtags": ["#tag1", "#tag2"]
    },
    {
      "platform": "telegram",
      "caption": "Pesan siaran untuk Telegram",
      "hashtags": ["#tag1"]
    }
  ]
}
PROMPT;

        $payload = new AIPromptPayloadDTO(
            systemInstruction: $systemPrompt,
            userPrompt: $userPrompt,
            modelCode: $modelCode,
            temperature: 0.7,
            requireJson: true
        );

        $adapter = AIProviderFactory::make($modelCode);
        $result = $adapter->generateText($payload);

        if (!$result->success) {
            throw new Exception("AI Repurposing gagal: {$result->errorMessage}");
        }

        $cost = $adapter->calculateCost($result->promptTokens, $result->completionTokens, $modelCode);
        $metering = $this->meteringService->deductCredits(
            $companyId,
            $userId,
            'repurpose_generator',
            $result->promptTokens,
            $result->completionTokens,
            $cost,
            $modelCode
        );

        $structured = $result->structuredData ?? [];

        return [
            'variants' => $structured['variants'] ?? [],
            'credits_used' => $metering['credits_used'],
            'remaining_credits' => $metering['remaining_credits'],
        ];
    }

    /**
     * Tulis ulang (rewrite), sesuaikan nada bicara (tone), atau terjemahkan teks postingan.
     */
    public function generateRewrite(string $companyId, string $userId, array $params): array
    {
        $text = $params['text'];
        $targetTone = $params['target_tone'] ?? 'Santai dan bersahabat';
        $targetLanguage = $params['target_language'] ?? 'id';
        $modelCode = $params['model'] ?? 'gemini-2.0-flash';

        $systemPrompt = "Anda adalah Social Media Copy Doctor & Multilingual Translator profesional. Tugas Anda adalah menulis ulang teks agar lebih segar, bertenaga, sesuai nada bicara (tone) yang diminta, serta menerjemahkan jika bahasa tujuan berbeda.";

        $userPrompt = <<<PROMPT
Tulis ulang teks berikut dengan target nada bicara: "{$targetTone}" dan bahasa target: "{$targetLanguage}".
Teks Asli:
"{$text}"

Berikan 2 variasi penulisan ulang dalam format JSON:
{
  "rewrites": [
    {
      "headline": "Ringkasan sudut pandang variasi 1",
      "rewritten_text": "Hasil penulisan ulang variasi 1 lengkap",
      "tone_applied": "{$targetTone}"
    },
    {
      "headline": "Ringkasan sudut pandang variasi 2",
      "rewritten_text": "Hasil penulisan ulang variasi 2 lengkap",
      "tone_applied": "{$targetTone}"
    }
  ]
}
PROMPT;

        $payload = new AIPromptPayloadDTO(
            systemInstruction: $systemPrompt,
            userPrompt: $userPrompt,
            modelCode: $modelCode,
            temperature: 0.7,
            requireJson: true
        );

        $adapter = AIProviderFactory::make($modelCode);
        $result = $adapter->generateText($payload);

        if (!$result->success) {
            throw new Exception("AI Rewrite gagal: {$result->errorMessage}");
        }

        $cost = $adapter->calculateCost($result->promptTokens, $result->completionTokens, $modelCode);
        $metering = $this->meteringService->deductCredits(
            $companyId,
            $userId,
            'rewrite_generator',
            $result->promptTokens,
            $result->completionTokens,
            $cost,
            $modelCode
        );

        $structured = $result->structuredData ?? [];

        return [
            'rewrites' => $structured['rewrites'] ?? [],
            'credits_used' => $metering['credits_used'],
            'remaining_credits' => $metering['remaining_credits'],
        ];
    }

    /**
     * Buat prompt visual AI (Midjourney/DALL-E/Imagen) untuk thumbnail dan banner postingan media sosial.
     */
    public function generateImagePrompt(string $companyId, string $userId, array $params): array
    {
        $topic = $params['topic'];
        $platform = $params['platform'] ?? 'instagram';
        $visualStyle = $params['visual_style'] ?? 'Modern 3D Minimalist';
        $aspectRatio = $params['aspect_ratio'] ?? '1:1';
        $modelCode = $params['model'] ?? 'gemini-2.0-flash';

        $systemPrompt = "Anda adalah AI Visual Director dan Senior Prompt Engineer untuk Midjourney v6, DALL-E 3, dan Imagen 3.";

        $userPrompt = <<<PROMPT
Buatkan prompt visual berkualitas tinggi untuk thumbnail/konten media sosial:
Topik: "{$topic}"
Platform: {$platform}
Gaya Visual: {$visualStyle}
Aspek Rasio: {$aspectRatio}

Format JSON:
{
  "image_prompts": [
    {
      "concept_title": "Judul Konsep Visual",
      "prompt_english": "Detailed English prompt with lighting, camera angle, composition, artistic style, and color grading",
      "negative_prompt": "ugly, blurry, low resolution, distorted text, bad anatomy",
      "recommended_aspect_ratio": "{$aspectRatio}",
      "creative_notes": "Catatan singkat mengapa visual ini memikat audiens {$platform}"
    }
  ]
}
PROMPT;

        $payload = new AIPromptPayloadDTO(
            systemInstruction: $systemPrompt,
            userPrompt: $userPrompt,
            modelCode: $modelCode,
            temperature: 0.7,
            requireJson: true
        );

        $adapter = AIProviderFactory::make($modelCode);
        $result = $adapter->generateText($payload);

        if (!$result->success) {
            throw new Exception("AI Image Prompt Generation gagal: {$result->errorMessage}");
        }

        $cost = $adapter->calculateCost($result->promptTokens, $result->completionTokens, $modelCode);
        $metering = $this->meteringService->deductCredits(
            $companyId,
            $userId,
            'image_prompt_generator',
            $result->promptTokens,
            $result->completionTokens,
            $cost,
            $modelCode
        );

        $structured = $result->structuredData ?? [];

        return [
            'image_prompts' => $structured['image_prompts'] ?? [],
            'credits_used' => $metering['credits_used'],
            'remaining_credits' => $metering['remaining_credits'],
        ];
    }

    /**
     * Otomatis membuat paket konten dari tautan link/URL artikel web.
     */
    public function generateFromUrl(string $companyId, string $userId, array $params): array
    {
        $brand = Brand::where('company_id', $companyId)->with('guidelines')->findOrFail($params['brand_id']);
        $url = $params['url'];
        $modelCode = $params['model'] ?? 'gemini-2.0-flash';
        $language = $params['language'] ?? 'id';

        // 1. Validasi URL aman (hindari SSRF)
        $parsed = parse_url($url);
        $host = strtolower($parsed['host'] ?? '');
        if (empty($host) || in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0']) || str_starts_with($host, '10.') || str_starts_with($host, '192.168.')) {
            throw new Exception("URL yang dimasukkan tidak valid atau berada di jaringan lokal privat.");
        }

        $title = '';
        $extractedContent = '';

        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36 (AwakAi Content Scraper)',
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                ])
                ->get($url);

            if ($response->successful()) {
                $html = $response->body();
                if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
                    $title = html_entity_decode(trim($m[1]));
                }
                if (empty($title) && preg_match('/<meta[^>]*property=["\']og:title["\'][^>]*content=["\'](.*?)["\']/is', $html, $m)) {
                    $title = html_entity_decode(trim($m[1]));
                }

                $cleaned = preg_replace('/<(script|style|nav|footer|header|aside|noscript|svg)[^>]*>.*?<\/\1>/is', '', $html);
                $text = strip_tags($cleaned);
                $text = preg_replace('/\s+/', ' ', $text);
                $extractedContent = mb_substr(trim($text), 0, 4000);
            }
        } catch (Exception) {
            // Jika scraper gagal koneksi, fallback ke teks berbasis domain URL
            $extractedContent = "Pembahasan topik terkini seputar wawasan dari tautan {$url}";
            $title = "Ulasan Menarik: {$host}";
        }

        if (empty($extractedContent) || mb_strlen($extractedContent) < 30) {
            $extractedContent = "Informasi dan wawasan strategis dari artikel di {$url}";
            $title = !empty($title) ? $title : "Artikel Web: {$host}";
        }

        $systemPrompt = $this->contextBuilder->build($brand, $language);
        $userPrompt = <<<PROMPT
Anda adalah Social Media Growth Specialist dan Content Marketer profesional.
Tautan Sumber: {$url}
Judul Halaman: "{$title}"
Konten Hasil Ekstraksi:
"{$extractedContent}"

Tugas Anda:
1. Buat ringkasan singkat dalam 2-3 kalimat (summary).
2. Ekstrak 3-5 poin penting (key_takeaways).
3. Buatkan draf postingan siap rilis untuk Instagram, LinkedIn, Telegram, dan TikTok.
4. Buatkan 5-8 trending hashtags (#) yang relevan.

Patuhi struktur JSON berikut:
{
  "summary": "Ringkasan singkat artikel...",
  "key_takeaways": [
    "Poin penting 1",
    "Poin penting 2",
    "Poin penting 3"
  ],
  "social_posts": [
    {
      "platform": "instagram",
      "hook": "🚀 Kalimat pembuka menarik",
      "caption": "Caption lengkap Instagram dengan hook, emoji, dan CTA link di bio.",
      "hashtags": ["#tag1", "#tag2"]
    },
    {
      "platform": "linkedin",
      "hook": "Perspektif Industri & Bisnis",
      "caption": "Postingan LinkedIn bernada profesional dan mendalam.",
      "hashtags": ["#tag1", "#tag2"]
    },
    {
      "platform": "telegram",
      "hook": "⚡️ Ringkasan Cepat",
      "caption": "Poin-poin penting untuk dibagikan di channel Telegram.",
      "hashtags": ["#tag1"]
    },
    {
      "platform": "tiktok",
      "hook": "Konsep hook 3 detik video",
      "caption": "Deskripsi singkat video TikTok.",
      "hashtags": ["#tag1", "#tag2"]
    }
  ],
  "trending_hashtags": ["#tag1", "#tag2", "#tag3"]
}
PROMPT;

        $payload = new AIPromptPayloadDTO(
            systemInstruction: $systemPrompt,
            userPrompt: $userPrompt,
            modelCode: $modelCode,
            temperature: 0.7,
            requireJson: true,
            companyId: $companyId
        );

        $adapter = AIProviderFactory::make($modelCode);
        $result = $adapter->generateText($payload);

        if (!$result->success) {
            throw new Exception("AI URL Generation gagal: {$result->errorMessage}");
        }

        $cost = $result->isByok ? 0 : $adapter->calculateCost($result->promptTokens, $result->completionTokens, $modelCode);
        $metering = $this->meteringService->deductCredits(
            $companyId,
            $userId,
            'url_content_generator',
            $result->promptTokens,
            $result->completionTokens,
            $cost,
            $modelCode
        );

        $structured = $result->structuredData ?? [];

        return [
            'source_url' => $url,
            'page_title' => $title,
            'summary' => $structured['summary'] ?? '',
            'key_takeaways' => $structured['key_takeaways'] ?? [],
            'social_posts' => $structured['social_posts'] ?? [],
            'trending_hashtags' => $structured['trending_hashtags'] ?? [],
            'credits_used' => $metering['credits_used'],
            'remaining_credits' => $metering['remaining_credits'],
            'is_byok' => $result->isByok,
        ];
    }

    /**
     * Otomatis menganalisis video lokal (MP4/MOV) via FFmpeg & Gemini Multimodal.
     */
    public function generateFromVideo(string $companyId, string $userId, array $params, $videoFile): array
    {
        $brand = Brand::where('company_id', $companyId)->with('guidelines')->findOrFail($params['brand_id']);
        $modelCode = $params['model'] ?? 'gemini-2.0-flash';
        $language = $params['language'] ?? 'id';

        if (!$videoFile || !$videoFile->isValid()) {
            throw new Exception("File video tidak valid atau gagal diunggah.");
        }

        $tempDir = storage_path('app/temp_media');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0777, true);
        }

        $extension = $videoFile->getClientOriginalExtension() ?: 'mp4';
        $originalFilename = $videoFile->getClientOriginalName();
        $uniqueId = (string) Str::uuid();
        $videoTempPath = $tempDir . '/' . $uniqueId . '.' . $extension;
        $audioTempPath = $tempDir . '/' . $uniqueId . '.mp3';

        $videoFile->move($tempDir, basename($videoTempPath));

        $audioBase64 = null;
        $durationSeconds = 0;

        try {
            // 1. Ekstrak audio menggunakan FFmpeg (16kHz mono 64kbps MP3 efisien)
            $ffmpegCmd = sprintf(
                'ffmpeg -i %s -vn -ar 16000 -ac 1 -b:a 64k -y %s 2>&1',
                escapeshellarg($videoTempPath),
                escapeshellarg($audioTempPath)
            );
            @exec($ffmpegCmd, $ffmpegOutput, $returnCode);

            // 2. Baca durasi video via ffprobe
            $ffprobeCmd = sprintf(
                'ffprobe -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 %s 2>&1',
                escapeshellarg($videoTempPath)
            );
            $probeOutput = trim(@shell_exec($ffprobeCmd) ?? '');
            if (is_numeric($probeOutput)) {
                $durationSeconds = (int) round((float) $probeOutput);
            }

            if (file_exists($audioTempPath) && filesize($audioTempPath) > 0) {
                if (filesize($audioTempPath) <= 15 * 1024 * 1024) {
                    $audioBase64 = base64_encode(file_get_contents($audioTempPath));
                }
            }

            // 3. Prompting AI Gemini Multimodal
            $systemPrompt = $this->contextBuilder->build($brand, $language);
            $userPrompt = <<<PROMPT
Anda adalah AI Video Producer dan Senior Social Media Strategist.
Pengguna telah mengunggah video lokal berjudul "{$originalFilename}" dengan durasi sekitar {$durationSeconds} detik.
Trek suara dari video tersebut telah disertakan dalam data audio input.

Dengarkan dan analisis konten pembicaraan dalam video tersebut, kemudian buatkan:
1. Video Summary: Ringkasan singkat topik video (2-3 kalimat).
2. Viral Hook: 1 kalimat pembuka 3 detik pertama yang sangat memikat untuk Reels/TikTok.
3. Key Timestamps: Daftar babak / pembahasan utama dalam format waktu (misal 00:00, 00:15, dst).
4. Social Media Posts: Postingan lengkap siap rilis untuk Instagram Reels, TikTok, YouTube Shorts, dan LinkedIn.
5. Trending Hashtags: 5-8 tagar populer yang relevan.

Patuhi struktur JSON berikut:
{
  "video_summary": "Ringkasan konten video...",
  "viral_hook": "Hook 3 detik pembuka...",
  "key_timestamps": [
    {"timestamp": "00:00", "topic": "Topik pembuka"},
    {"timestamp": "00:15", "topic": "Topik inti"}
  ],
  "social_posts": [
    {
      "platform": "instagram",
      "hook": "Hook pembuka",
      "caption": "Caption reels lengkap dengan emoji dan CTA",
      "hashtags": ["#tag1", "#tag2"]
    },
    {
      "platform": "tiktok",
      "hook": "Hook tiktok",
      "caption": "Deskripsi singkat tiktok",
      "hashtags": ["#tag1", "#tag2"]
    },
    {
      "platform": "youtube",
      "hook": "Judul Shorts menarik",
      "caption": "Deskripsi YouTube Shorts",
      "hashtags": ["#tag1"]
    },
    {
      "platform": "linkedin",
      "hook": "Wawasan kepemimpinan",
      "caption": "Postingan profesional LinkedIn",
      "hashtags": ["#tag1", "#tag2"]
    }
  ],
  "trending_hashtags": ["#tag1", "#tag2", "#tag3"]
}
PROMPT;

            $inlineMedia = $audioBase64 ? [
                'mime_type' => 'audio/mp3',
                'data' => $audioBase64,
            ] : null;

            $payload = new AIPromptPayloadDTO(
                systemInstruction: $systemPrompt,
                userPrompt: $userPrompt,
                modelCode: $modelCode,
                temperature: 0.7,
                requireJson: true,
                companyId: $companyId,
                inlineMedia: $inlineMedia
            );

            $adapter = AIProviderFactory::make($modelCode);
            $result = $adapter->generateText($payload);

            if (!$result->success) {
                throw new Exception("AI Video Analysis gagal: {$result->errorMessage}");
            }

            $cost = $result->isByok ? 0 : $adapter->calculateCost($result->promptTokens, $result->completionTokens, $modelCode);
            $metering = $this->meteringService->deductCredits(
                $companyId,
                $userId,
                'video_content_generator',
                $result->promptTokens,
                $result->completionTokens,
                $cost,
                $modelCode
            );

            $structured = $result->structuredData ?? [];

            return [
                'filename' => $originalFilename,
                'duration_seconds' => $durationSeconds,
                'video_summary' => $structured['video_summary'] ?? '',
                'viral_hook' => $structured['viral_hook'] ?? '',
                'key_timestamps' => $structured['key_timestamps'] ?? [],
                'social_posts' => $structured['social_posts'] ?? [],
                'trending_hashtags' => $structured['trending_hashtags'] ?? [],
                'credits_used' => $metering['credits_used'],
                'remaining_credits' => $metering['remaining_credits'],
                'is_byok' => $result->isByok,
            ];
        } finally {
            if (file_exists($videoTempPath)) {
                @unlink($videoTempPath);
            }
            if (file_exists($audioTempPath)) {
                @unlink($audioTempPath);
            }
        }
    }
}
