<?php

namespace App\Modules\AI\Services;

use App\Modules\AI\Adapters\GeminiAIAdapter;
use App\Modules\AI\Adapters\OpenAIAdapter;
use App\Modules\AI\Jobs\AnalyzeVideoContentJob;
use App\Modules\AI\Models\AiAgent;
use App\Modules\AI\Models\CompanyAiProvider;
use App\Modules\Brand\Models\Brand;
use App\Modules\Media\Models\MediaAsset;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AIGenerationService
{
    public function __construct(
        protected BrandVoiceContextBuilder $contextBuilder,
        protected AIRouterService $routerService,
        protected AIAgentService $agentService
    ) {}

    protected function resolveAgent(string $companyId, ?string $agentId): ?AiAgent
    {
        if (empty($agentId)) {
            return null;
        }
        return AiAgent::where('company_id', $companyId)->where('is_active', true)->find($agentId);
    }

    protected function buildSystemInstruction(
        string $companyId,
        ?Brand $brand,
        string $language,
        ?string $tone = null,
        ?AiAgent $agent = null,
        string $fallbackInstruction = ''
    ): string {
        if ($agent) {
            return $this->agentService->buildAgentSystemPrompt($agent, $brand);
        }
        if ($brand) {
            $base = $this->contextBuilder->build($brand, $language, $tone);
            return $fallbackInstruction ? "{$fallbackInstruction}\n\n{$base}" : $base;
        }
        return $fallbackInstruction ?: 'Anda adalah asisten pembuat konten media sosial profesional AwakAi.';
    }

    protected function executePrompt(
        string $companyId,
        string $userId,
        string $featureType,
        string $systemPrompt,
        string $userPrompt,
        array $params,
        ?AiAgent $agent = null,
        float $temperature = 0.7,
        ?array $inlineMedia = null
    ): array {
        return $this->routerService->execute(
            companyId: $companyId,
            userId: $userId,
            featureType: $featureType,
            systemInstruction: $systemPrompt,
            userPrompt: $userPrompt,
            requestedModel: $params['model'] ?? null,
            agent: $agent,
            requireJson: true,
            temperature: $temperature,
            inlineMedia: $inlineMedia
        );
    }

    public function generateCaption(string $companyId, string $userId, array $params): array
    {
        $brand = Brand::where('company_id', $companyId)->with('guidelines')->findOrFail($params['brand_id']);
        $agent = $this->resolveAgent($companyId, $params['agent_id'] ?? null);
        $language = $params['language'] ?? $agent?->language ?? 'id';
        $tone = $params['tone'] ?? null;
        $platform = $params['platform'] ?? 'instagram';
        $topic = $params['topic'];

        $systemPrompt = $this->buildSystemInstruction($companyId, $brand, $language, $tone, $agent);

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

        $exec = $this->executePrompt($companyId, $userId, 'caption_generator', $systemPrompt, $userPrompt, $params, $agent, 0.7);
        $structured = $exec['result']->structuredData ?? [];
        $captions = $structured['captions'] ?? [
            [
                'hook' => 'Temukan inspirasi baru hari ini!',
                'body' => $exec['result']->rawText,
                'call_to_action' => 'Tap link di bio untuk informasi selengkapnya!',
                'hashtags' => [],
            ],
        ];

        return [
            'captions' => $captions,
            'credits_used' => $exec['metering']['credits_used'],
            'remaining_credits' => $exec['metering']['remaining_credits'],
            'estimated_cost_usd' => $exec['estimated_cost_usd'],
            'provider_name' => $exec['provider_name'],
            'model_used' => $exec['model_used'],
            'is_byok' => $exec['result']->isByok,
        ];
    }

    public function generateHashtags(string $companyId, string $userId, array $params): array
    {
        $brand = Brand::where('company_id', $companyId)->with('guidelines')->findOrFail($params['brand_id']);
        $agent = $this->resolveAgent($companyId, $params['agent_id'] ?? null);
        $language = $params['language'] ?? $agent?->language ?? 'id';
        $platform = $params['platform'] ?? 'instagram';
        $topic = $params['topic'];

        $systemPrompt = $this->buildSystemInstruction($companyId, $brand, $language, null, $agent);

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

        $exec = $this->executePrompt($companyId, $userId, 'hashtag_generator', $systemPrompt, $userPrompt, $params, $agent, 0.6);
        $structured = $exec['result']->structuredData ?? [];

        return [
            'categories' => $structured['categories'] ?? ['niche' => [], 'popular' => [], 'brand_community' => []],
            'all_hashtags' => $structured['all_hashtags'] ?? [],
            'credits_used' => $exec['metering']['credits_used'],
            'remaining_credits' => $exec['metering']['remaining_credits'],
            'estimated_cost_usd' => $exec['estimated_cost_usd'],
            'provider_name' => $exec['provider_name'],
            'model_used' => $exec['model_used'],
            'is_byok' => $exec['result']->isByok,
        ];
    }

    public function generateIdeas(string $companyId, string $userId, array $params): array
    {
        $brand = Brand::where('company_id', $companyId)->with('guidelines')->findOrFail($params['brand_id']);
        $agent = $this->resolveAgent($companyId, $params['agent_id'] ?? null);
        $language = $params['language'] ?? $agent?->language ?? 'id';
        $theme = $params['theme'] ?? 'Ide Konten Bulanan';
        $count = (int) ($params['count'] ?? 5);

        $systemPrompt = $this->buildSystemInstruction($companyId, $brand, $language, null, $agent);

        $userPrompt = <<<PROMPT
Hasilkan {$count} ide konten kreatif media sosial untuk tema/industri: "{$theme}".
Kaitkan setiap ide dengan format yang cocok (Reels/TikTok, Carousel edukatif, Single image, Product promotion, Artikel, atau Thread X).

Patuhi struktur JSON berikut:
{
  "ideas": [
    {
      "title": "Judul Ide Singkat",
      "pillar": "Edukasi / Hiburan / Promosi / Storytelling",
      "format": "Carousel / Reels / Short / Feed / Thread / Article",
      "concept": "Ringkasan konsep isi konten secara jelas",
      "suggested_hook": "Rekomendasi hook 3 detik pertama"
    }
  ]
}
PROMPT;

        $exec = $this->executePrompt($companyId, $userId, 'idea_generator', $systemPrompt, $userPrompt, $params, $agent, 0.8);
        $structured = $exec['result']->structuredData ?? [];

        return [
            'ideas' => $structured['ideas'] ?? [],
            'credits_used' => $exec['metering']['credits_used'],
            'remaining_credits' => $exec['metering']['remaining_credits'],
            'estimated_cost_usd' => $exec['estimated_cost_usd'],
            'provider_name' => $exec['provider_name'],
            'model_used' => $exec['model_used'],
            'is_byok' => $exec['result']->isByok,
        ];
    }

    public function generateScript(string $companyId, string $userId, array $params): array
    {
        $brand = Brand::where('company_id', $companyId)->with('guidelines')->findOrFail($params['brand_id']);
        $agent = $this->resolveAgent($companyId, $params['agent_id'] ?? null);
        $language = $params['language'] ?? $agent?->language ?? 'id';
        $platform = $params['platform'] ?? 'tiktok';
        $duration = (int) ($params['target_duration_seconds'] ?? 30);
        $coreMessage = $params['core_message'];

        $systemPrompt = $this->buildSystemInstruction($companyId, $brand, $language, null, $agent);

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

        $exec = $this->executePrompt($companyId, $userId, 'script_generator', $systemPrompt, $userPrompt, $params, $agent, 0.7);
        $structured = $exec['result']->structuredData ?? [];

        return [
            'script' => $structured,
            'credits_used' => $exec['metering']['credits_used'],
            'remaining_credits' => $exec['metering']['remaining_credits'],
            'estimated_cost_usd' => $exec['estimated_cost_usd'],
            'provider_name' => $exec['provider_name'],
            'model_used' => $exec['model_used'],
            'is_byok' => $exec['result']->isByok,
        ];
    }

    public function repurposeContent(string $companyId, string $userId, array $params): array
    {
        $brand = Brand::where('company_id', $companyId)->with('guidelines')->findOrFail($params['brand_id']);
        $agent = $this->resolveAgent($companyId, $params['agent_id'] ?? null);
        $sourceText = $params['source_content'];
        $language = $params['language'] ?? $agent?->language ?? 'id';

        $systemPrompt = $this->buildSystemInstruction($companyId, $brand, $language, null, $agent);

        $userPrompt = <<<PROMPT
Ubah dan daur ulang (repurpose) teks/artikel berikut menjadi postingan media sosial yang siap terbit untuk SELURUH 8 platform: Instagram, Facebook, YouTube, TikTok, LinkedIn, Telegram, X, dan Pinterest.

Teks Sumber:
"{$sourceText}"

Patuhi struktur JSON berikut:
{
  "variants": [
    {"platform": "instagram", "caption": "Caption Instagram", "hashtags": ["#tag1", "#tag2"]},
    {"platform": "facebook", "caption": "Postingan Facebook", "hashtags": ["#tag1"]},
    {"platform": "youtube", "caption": "Judul & deskripsi YouTube Shorts", "hashtags": ["#Shorts"]},
    {"platform": "tiktok", "caption": "Caption & hook TikTok", "hashtags": ["#fyp"]},
    {"platform": "linkedin", "caption": "Postingan LinkedIn", "hashtags": ["#tag1"]},
    {"platform": "telegram", "caption": "Pesan Telegram", "hashtags": ["#tag1"]},
    {"platform": "x", "caption": "Postingan ringkas <= 280 karakter untuk X", "hashtags": ["#tag1"]},
    {"platform": "pinterest", "caption": "Judul & deskripsi Pin SEO untuk Pinterest", "hashtags": ["#tag1"]}
  ]
}
PROMPT;

        $exec = $this->executePrompt($companyId, $userId, 'repurpose_generator', $systemPrompt, $userPrompt, $params, $agent, 0.7);
        $structured = $exec['result']->structuredData ?? [];

        return [
            'variants' => $structured['variants'] ?? [],
            'credits_used' => $exec['metering']['credits_used'],
            'remaining_credits' => $exec['metering']['remaining_credits'],
            'estimated_cost_usd' => $exec['estimated_cost_usd'],
            'provider_name' => $exec['provider_name'],
            'model_used' => $exec['model_used'],
            'is_byok' => $exec['result']->isByok,
        ];
    }

    public function generateRewrite(string $companyId, string $userId, array $params): array
    {
        $agent = $this->resolveAgent($companyId, $params['agent_id'] ?? null);
        $text = $params['text'];
        $targetTone = $params['target_tone'] ?? 'Santai dan bersahabat';
        $targetLanguage = $params['target_language'] ?? $agent?->language ?? 'id';

        $brand = !empty($params['brand_id'])
            ? Brand::where('company_id', $companyId)->with('guidelines')->find($params['brand_id'])
            : null;

        $systemPrompt = $this->buildSystemInstruction(
            $companyId,
            $brand,
            $targetLanguage,
            $targetTone,
            $agent,
            'Anda adalah Social Media Copy Doctor & Multilingual Translator profesional.'
        );

        $userPrompt = <<<PROMPT
Tulis ulang teks berikut dengan target nada bicara: "{$targetTone}" dan bahasa target: "{$targetLanguage}".
Teks Asli:
"{$text}"

Berikan 2 variasi penulisan ulang dalam format JSON:
{
  "rewrites": [
    {"headline": "Sudut pandang 1", "rewritten_text": "Hasil 1", "tone_applied": "{$targetTone}"},
    {"headline": "Sudut pandang 2", "rewritten_text": "Hasil 2", "tone_applied": "{$targetTone}"}
  ]
}
PROMPT;

        $exec = $this->executePrompt($companyId, $userId, 'rewrite_generator', $systemPrompt, $userPrompt, $params, $agent, 0.7);
        $structured = $exec['result']->structuredData ?? [];

        return [
            'rewrites' => $structured['rewrites'] ?? [],
            'credits_used' => $exec['metering']['credits_used'],
            'remaining_credits' => $exec['metering']['remaining_credits'],
            'estimated_cost_usd' => $exec['estimated_cost_usd'],
            'provider_name' => $exec['provider_name'],
            'model_used' => $exec['model_used'],
            'is_byok' => $exec['result']->isByok,
        ];
    }

    public function generateImagePrompt(string $companyId, string $userId, array $params): array
    {
        $agent = $this->resolveAgent($companyId, $params['agent_id'] ?? null);
        $topic = $params['topic'];
        $platform = $params['platform'] ?? 'instagram';
        $visualStyle = $params['visual_style'] ?? 'Modern 3D Minimalist';
        $aspectRatio = $params['aspect_ratio'] ?? '1:1';

        $brand = !empty($params['brand_id'])
            ? Brand::where('company_id', $companyId)->with('guidelines')->find($params['brand_id'])
            : null;

        $systemPrompt = $this->buildSystemInstruction(
            $companyId,
            $brand,
            'en',
            null,
            $agent,
            'Anda adalah AI Visual Director dan Senior Prompt Engineer untuk Midjourney v6, DALL-E 3, dan Imagen 3.'
        );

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
      "prompt_english": "Detailed English prompt...",
      "negative_prompt": "ugly, blurry, low resolution, distorted text",
      "recommended_aspect_ratio": "{$aspectRatio}",
      "creative_notes": "Catatan singkat mengapa visual ini memikat audiens {$platform}"
    }
  ]
}
PROMPT;

        $exec = $this->executePrompt($companyId, $userId, 'image_prompt_generator', $systemPrompt, $userPrompt, $params, $agent, 0.7);
        $structured = $exec['result']->structuredData ?? [];

        return [
            'image_prompts' => $structured['image_prompts'] ?? [],
            'credits_used' => $exec['metering']['credits_used'],
            'remaining_credits' => $exec['metering']['remaining_credits'],
            'estimated_cost_usd' => $exec['estimated_cost_usd'],
            'provider_name' => $exec['provider_name'],
            'model_used' => $exec['model_used'],
            'is_byok' => $exec['result']->isByok,
        ];
    }

    /**
     * Generate raster image directly via tenant's active AI image provider (DALL-E 3 or Gemini Imagen).
     */
    public function generateImage(string $companyId, string $userId, array $params): array
    {
        $prompt = trim((string) ($params['prompt'] ?? ''));
        $aspectRatio = (string) ($params['aspect_ratio'] ?? '1:1');
        $saveToLibrary = (bool) ($params['save_to_media_library'] ?? true);
        $preferredProvider = strtolower((string) ($params['provider'] ?? ''));

        if ($preferredProvider === '') {
            $defaultProvider = CompanyAiProvider::where('company_id', $companyId)
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->first();
            $preferredProvider = strtolower($defaultProvider?->provider_name ?? 'openai');
        }

        $gen = $preferredProvider === 'gemini'
            ? (new GeminiAIAdapter())->generateImage($prompt, $aspectRatio, $companyId)
            : (new OpenAIAdapter())->generateImage($prompt, $aspectRatio, $companyId);

        if (empty($gen['success']) || empty($gen['binary'])) {
            throw new Exception($gen['error'] ?? 'Gagal menghasilkan gambar dari AI Provider.');
        }

        $binary = $gen['binary'];
        $assetData = null;
        $imageUrl = 'data:' . ($gen['mime_type'] ?? 'image/png') . ';base64,' . base64_encode($binary);

        if ($saveToLibrary) {
            try {
                $assetId = (string) Str::uuid();
                $s3Path = "originals/{$assetId}.png";
                $disk = Storage::disk('s3');
                if ($disk->put($s3Path, $binary)) {
                    $publicUrl = $disk->url($s3Path);
                    $asset = MediaAsset::create([
                        'id' => $assetId,
                        'company_id' => $companyId,
                        'original_filename' => 'ai-generated-' . substr($assetId, 0, 8) . '.png',
                        'mime_type' => $gen['mime_type'] ?? 'image/png',
                        'file_size_bytes' => strlen($binary),
                        'file_hash_sha256' => hash('sha256', $binary),
                        'original_file_url' => $publicUrl,
                        'processed_file_url' => $publicUrl,
                        'thumbnail_url' => $publicUrl,
                        'processing_status' => 'ready',
                    ]);
                    $imageUrl = $publicUrl;
                    $assetData = $asset;
                }
            } catch (\Throwable) {
                // Keep base64 data URI fallback if S3 is unavailable in unit test
            }
        }

        return [
            'image_url' => $imageUrl,
            'revised_prompt' => $gen['revised_prompt'] ?? $prompt,
            'provider_name' => $gen['provider_name'] ?? $preferredProvider,
            'model_used' => $gen['model_used'] ?? 'dall-e-3',
            'is_byok' => (bool) ($gen['is_byok'] ?? false),
            'media_asset' => $assetData,
        ];
    }

    public function generateFromUrl(string $companyId, string $userId, array $params): array
    {
        $brand = Brand::where('company_id', $companyId)->with('guidelines')->findOrFail($params['brand_id']);
        $agent = $this->resolveAgent($companyId, $params['agent_id'] ?? null);
        $url = $params['url'];
        $language = $params['language'] ?? $agent?->language ?? 'id';

        $parsed = parse_url($url);
        $host = strtolower($parsed['host'] ?? '');
        if (empty($host) || in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0']) || str_starts_with($host, '10.') || str_starts_with($host, '192.168.')) {
            throw new Exception('URL yang dimasukkan tidak valid atau berada di jaringan lokal privat.');
        }

        $title = '';
        $extractedContent = '';

        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'User-Agent' => 'AwakAiContentFetcher/1.1 (+https://awakai.local)',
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
            $extractedContent = "Pembahasan topik seputar tautan {$url}";
            $title = "Ulasan: {$host}";
        }

        if (empty($extractedContent) || mb_strlen($extractedContent) < 30) {
            $extractedContent = "Informasi dari artikel di {$url}";
            $title = !empty($title) ? $title : "Artikel Web: {$host}";
        }

        $systemPrompt = $this->buildSystemInstruction($companyId, $brand, $language, null, $agent);
        $userPrompt = <<<PROMPT
Anda adalah Social Media Growth Specialist.
Tautan Sumber: {$url}
Judul Halaman: "{$title}"
Konten Hasil Ekstraksi:
"{$extractedContent}"

Buatkan JSON berisi summary, key_takeaways, social_posts (instagram, facebook, youtube, tiktok, linkedin, telegram, x, pinterest), dan trending_hashtags.
PROMPT;

        $exec = $this->executePrompt($companyId, $userId, 'url_content_generator', $systemPrompt, $userPrompt, $params, $agent, 0.7);
        $structured = $exec['result']->structuredData ?? [];

        return [
            'source_url' => $url,
            'page_title' => $title,
            'summary' => $structured['summary'] ?? '',
            'key_takeaways' => $structured['key_takeaways'] ?? [],
            'social_posts' => $structured['social_posts'] ?? [],
            'trending_hashtags' => $structured['trending_hashtags'] ?? [],
            'credits_used' => $exec['metering']['credits_used'],
            'remaining_credits' => $exec['metering']['remaining_credits'],
            'estimated_cost_usd' => $exec['estimated_cost_usd'],
            'provider_name' => $exec['provider_name'],
            'model_used' => $exec['model_used'],
            'is_byok' => $exec['result']->isByok,
        ];
    }

    /**
     * Dispatch asynchronous FFmpeg + AI analysis job onto Horizon queue (non-blocking HTTP).
     */
    public function dispatchVideoAnalysisJob(string $companyId, string $userId, array $params, $videoFile): array
    {
        Brand::where('company_id', $companyId)->findOrFail($params['brand_id']);

        if (!$videoFile || !$videoFile->isValid()) {
            throw new Exception('File video tidak valid atau gagal diunggah.');
        }

        $tempDir = storage_path('app/temp_media');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        $extension = $videoFile->getClientOriginalExtension() ?: 'mp4';
        $originalFilename = $videoFile->getClientOriginalName();
        $jobId = (string) Str::uuid();
        $videoTempPath = $tempDir . '/studio_' . $jobId . '.' . $extension;

        $videoFile->move($tempDir, basename($videoTempPath));

        $initialPayload = [
            'job_id' => $jobId,
            'status' => 'queued',
            'progress_pct' => 5,
            'filename' => $originalFilename,
            'updated_at' => Carbon::now()->toIso8601String(),
        ];

        Cache::put(AnalyzeVideoContentJob::cacheKey($companyId, $jobId), $initialPayload, now()->addHours(24));

        AnalyzeVideoContentJob::dispatch(
            jobId: $jobId,
            companyId: $companyId,
            userId: $userId,
            videoPath: $videoTempPath,
            originalFilename: $originalFilename,
            params: $params
        );

        return $initialPayload;
    }

    public function getVideoAnalysisStatus(string $companyId, string $jobId): ?array
    {
        return Cache::get(AnalyzeVideoContentJob::cacheKey($companyId, $jobId));
    }
}
