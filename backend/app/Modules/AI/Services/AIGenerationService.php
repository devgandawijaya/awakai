<?php

namespace App\Modules\AI\Services;

use App\Modules\AI\Adapters\AIProviderFactory;
use App\Modules\AI\DTOs\AIPromptPayloadDTO;
use App\Modules\Brand\Models\Brand;
use Exception;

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
}
