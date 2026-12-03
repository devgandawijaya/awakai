<?php

namespace App\Modules\AI\Jobs;

use App\Modules\AI\Adapters\OpenAIAdapter;
use App\Modules\AI\Services\AIAgentService;
use App\Modules\AI\Services\AIRouterService;
use App\Modules\AI\Services\BrandVoiceContextBuilder;
use App\Modules\Brand\Models\Brand;
use Carbon\Carbon;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class AnalyzeVideoContentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 600;

    public function __construct(
        public string $jobId,
        public string $companyId,
        public string $userId,
        public string $videoPath,
        public string $originalFilename,
        public array $params = []
    ) {
        $this->onQueue('media-processing');
    }

    public static function cacheKey(string $companyId, string $jobId): string
    {
        return "ai_video_job:{$companyId}:{$jobId}";
    }

    public function handle(
        AIRouterService $routerService,
        BrandVoiceContextBuilder $contextBuilder,
        AIAgentService $agentService
    ): void {
        App::instance('current_company_id', $this->companyId);
        $cacheKey = self::cacheKey($this->companyId, $this->jobId);

        Cache::put($cacheKey, [
            'job_id' => $this->jobId,
            'status' => 'processing',
            'progress_pct' => 20,
            'filename' => $this->originalFilename,
            'updated_at' => Carbon::now()->toIso8601String(),
        ], now()->addHours(24));

        $audioTempPath = storage_path('app/temp_media/' . Str::uuid() . '.mp3');

        try {
            if (!file_exists($this->videoPath)) {
                throw new Exception('File video sumber tidak ditemukan atau sudah kedaluwarsa.');
            }

            $audioBase64 = null;
            $durationSeconds = 0;

            $ffmpegCmd = sprintf(
                'ffmpeg -i %s -vn -ar 16000 -ac 1 -b:a 64k -y %s 2>&1',
                escapeshellarg($this->videoPath),
                escapeshellarg($audioTempPath)
            );
            @exec($ffmpegCmd);

            $ffprobeCmd = sprintf(
                'ffprobe -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 %s 2>&1',
                escapeshellarg($this->videoPath)
            );
            $probeOutput = trim((string) @shell_exec($ffprobeCmd));
            if (is_numeric($probeOutput)) {
                $durationSeconds = (int) round((float) $probeOutput);
            }

            if (file_exists($audioTempPath) && filesize($audioTempPath) > 0 && filesize($audioTempPath) <= 15 * 1024 * 1024) {
                $audioBase64 = base64_encode(file_get_contents($audioTempPath));
            }

            Cache::put($cacheKey, [
                'job_id' => $this->jobId,
                'status' => 'processing',
                'progress_pct' => 55,
                'filename' => $this->originalFilename,
                'updated_at' => Carbon::now()->toIso8601String(),
            ], now()->addHours(24));

            $brand = !empty($this->params['brand_id'])
                ? Brand::where('company_id', $this->companyId)->with('guidelines')->find($this->params['brand_id'])
                : null;
            $agent = !empty($this->params['agent_id'])
                ? \App\Modules\AI\Models\AiAgent::where('company_id', $this->companyId)->where('is_active', true)->find($this->params['agent_id'])
                : null;

            $language = $this->params['language'] ?? 'id';
            $systemPrompt = $agent
                ? $agentService->buildAgentSystemPrompt($agent, $brand)
                : ($brand ? $contextBuilder->build($brand, $language, null) : 'Anda adalah asisten pembuat konten media sosial profesional AwakAi.');

            // Optional Whisper STT transcript when tenant has OpenAI configured
            $whisperTranscript = '';
            if (file_exists($audioTempPath) && filesize($audioTempPath) > 0) {
                $whisper = (new OpenAIAdapter())->transcribeAudio($audioTempPath, $this->companyId, $language);
                if (!empty($whisper['success']) && !empty($whisper['text'])) {
                    $whisperTranscript = $whisper['text'];
                }
            }

            $transcriptContext = $whisperTranscript !== ''
                ? "\n\nTranskrip audio aktual (Whisper STT):\n\"{$whisperTranscript}\""
                : '';

            $userPrompt = <<<PROMPT
Analisis video berjudul "{$this->originalFilename}" (durasi ~{$durationSeconds} detik){$transcriptContext} dan buat JSON berisi: video_summary, viral_hook, key_timestamps, social_posts (instagram, facebook, youtube, tiktok, linkedin, telegram, x, pinterest), dan trending_hashtags.
PROMPT;

            $inlineMedia = ($whisperTranscript === '' && $audioBase64) ? [
                'mime_type' => 'audio/mp3',
                'data' => $audioBase64,
            ] : null;

            $requestedModel = $this->params['model'] ?? ($whisperTranscript !== '' ? 'gpt-4o-mini' : 'gemini-2.0-flash');

            $exec = $routerService->execute(
                companyId: $this->companyId,
                userId: $this->userId,
                featureType: 'video_content_generator',
                systemInstruction: $systemPrompt,
                userPrompt: $userPrompt,
                requestedModel: $requestedModel,
                agent: $agent,
                requireJson: true,
                temperature: 0.7,
                inlineMedia: $inlineMedia
            );

            $structured = $exec['result']->structuredData ?? [];

            $resultPayload = [
                'filename' => $this->originalFilename,
                'duration_seconds' => $durationSeconds,
                'video_summary' => $structured['video_summary'] ?? '',
                'viral_hook' => $structured['viral_hook'] ?? '',
                'key_timestamps' => $structured['key_timestamps'] ?? [],
                'social_posts' => $structured['social_posts'] ?? [],
                'trending_hashtags' => $structured['trending_hashtags'] ?? [],
                'credits_used' => $exec['metering']['credits_used'],
                'remaining_credits' => $exec['metering']['remaining_credits'],
                'estimated_cost_usd' => $exec['estimated_cost_usd'],
                'provider_name' => $exec['provider_name'],
                'model_used' => $exec['model_used'],
                'is_byok' => $exec['result']->isByok,
            ];

            Cache::put($cacheKey, [
                'job_id' => $this->jobId,
                'status' => 'completed',
                'progress_pct' => 100,
                'filename' => $this->originalFilename,
                'result' => $resultPayload,
                'updated_at' => Carbon::now()->toIso8601String(),
            ], now()->addHours(24));
        } catch (Throwable $e) {
            Log::error('AnalyzeVideoContentJob failed', [
                'job_id' => $this->jobId,
                'company_id' => $this->companyId,
                'error' => $e->getMessage(),
            ]);
            Cache::put($cacheKey, [
                'job_id' => $this->jobId,
                'status' => 'failed',
                'progress_pct' => 100,
                'filename' => $this->originalFilename,
                'error_message' => $e->getMessage(),
                'updated_at' => Carbon::now()->toIso8601String(),
            ], now()->addHours(24));
        } finally {
            if (file_exists($this->videoPath)) {
                @unlink($this->videoPath);
            }
            if (file_exists($audioTempPath)) {
                @unlink($audioTempPath);
            }
        }
    }
}
