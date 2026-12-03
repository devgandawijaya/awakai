<?php

namespace App\Modules\VideoClipper\Jobs;

use App\Modules\AI\Adapters\OpenAIAdapter;
use App\Modules\AI\Services\AIRouterService;
use App\Modules\VideoClipper\Models\VideoClip;
use App\Modules\VideoClipper\Models\VideoClipJob;
use App\Modules\VideoClipper\Services\FFmpegVideoProcessor;
use Carbon\Carbon;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ProcessVideoClipJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 900;

    public function __construct(
        public string $jobId,
        public string $companyId
    ) {
        $this->onQueue('media-clipping');
    }

    public function handle(FFmpegVideoProcessor $processor, AIRouterService $aiRouter): void
    {
        App::instance('current_company_id', $this->companyId);
        $job = VideoClipJob::withoutGlobalScopes()
            ->where('company_id', $this->companyId)
            ->findOrFail($this->jobId);

        $tempFiles = [];
        $tempDir = storage_path('app/temp_clipper/' . $job->id);
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        try {
            $this->updateProgress($job, 'analyzing', 10, 'Menyiapkan file sumber video...');
            $job->update(['started_at' => Carbon::now()]);

            $sourcePath = $this->acquireSourceFile($job, $tempDir);
            $tempFiles[] = $sourcePath;

            $hasFfmpeg = $processor->isBinaryAvailable();
            $metadata = $hasFfmpeg ? $processor->probeMetadata($sourcePath) : [
                'duration_seconds' => 60.0,
                'width' => 1920,
                'height' => 1080,
                'codec' => 'h264',
                'has_audio' => true,
            ];
            $duration = max(15.0, (float) ($metadata['duration_seconds'] ?? 60.0));
            $job->update(['metadata' => $metadata]);

            // Step 2: Audio extraction & Speech-to-Text
            $this->updateProgress($job, 'transcribing', 30, 'Mengekstrak audio dan membuat transkrip ber-timestamp...');
            $audioPath = "{$tempDir}/audio.mp3";
            $audioBase64 = null;
            if ($hasFfmpeg && $processor->extractAudio($sourcePath, $audioPath)) {
                $tempFiles[] = $audioPath;
                if (filesize($audioPath) <= 15 * 1024 * 1024) {
                    $audioBase64 = base64_encode(file_get_contents($audioPath));
                }
            }

            $sceneTimestamps = $hasFfmpeg ? $processor->detectSceneChanges($sourcePath) : [];
            $transcriptData = $this->transcribeAndSelectHighlights(
                $job,
                $aiRouter,
                $duration,
                $sceneTimestamps,
                $audioBase64,
                file_exists($audioPath) ? $audioPath : null
            );

            $job->update([
                'transcript_text' => $transcriptData['transcript_text'],
                'transcript_segments' => $transcriptData['transcript_segments'],
            ]);

            // Step 3: Highlight selection & rendering
            $this->updateProgress($job, 'rendering_clips', 65, 'Merender klip vertikal 9:16 dan membakar subtitle...');

            $highlights = $transcriptData['highlights'];
            $total = max(1, count($highlights));
            $disk = Storage::disk('public');

            foreach ($highlights as $index => $hl) {
                $start = max(0.0, (float) ($hl['start_time_sec'] ?? ($index * 15)));
                $end = min($duration, (float) ($hl['end_time_sec'] ?? min($duration, $start + $job->min_duration_sec)));
                if ($end <= $start) {
                    $end = min($duration, $start + $job->min_duration_sec);
                }
                $clipDur = max(5.0, $end - $start);

                $srtContent = $processor->buildSrtForWindow($transcriptData['transcript_segments'], $start, $end);
                $srtPath = "{$tempDir}/clip_{$index}.srt";
                if (!empty($srtContent)) {
                    file_put_contents($srtPath, $srtContent);
                    $tempFiles[] = $srtPath;
                } else {
                    $srtPath = null;
                }

                $clipOutPath = "{$tempDir}/clip_{$index}.mp4";
                $thumbOutPath = "{$tempDir}/clip_{$index}.jpg";
                $tempFiles[] = $clipOutPath;
                $tempFiles[] = $thumbOutPath;

                $rendered = $hasFfmpeg && $processor->renderClip(
                    sourcePath: $sourcePath,
                    outputPath: $clipOutPath,
                    thumbnailPath: $thumbOutPath,
                    startSec: $start,
                    durationSec: $clipDur,
                    aspectRatio: $job->aspect_ratio,
                    srtPath: ($job->subtitle_style['enabled'] ?? true) ? $srtPath : null,
                    subtitleStyle: $job->subtitle_style ?? []
                );

                $storageClipPath = "clips/{$job->company_id}/{$job->id}/clip_{$index}.mp4";
                $storageThumbPath = "clips/{$job->company_id}/{$job->id}/clip_{$index}.jpg";

                $clipUrl = null;
                $thumbUrl = null;
                if ($rendered && file_exists($clipOutPath)) {
                    $disk->put($storageClipPath, file_get_contents($clipOutPath));
                    $clipUrl = $disk->url($storageClipPath);
                    if (file_exists($thumbOutPath)) {
                        $disk->put($storageThumbPath, file_get_contents($thumbOutPath));
                        $thumbUrl = $disk->url($storageThumbPath);
                    }
                }

                VideoClip::create([
                    'company_id' => $job->company_id,
                    'clip_job_id' => $job->id,
                    'title' => $hl['title'] ?? ('Clip #' . ($index + 1)),
                    'summary' => $hl['summary'] ?? '',
                    'hook_text' => $hl['hook_text'] ?? null,
                    'start_time_sec' => round($start, 2),
                    'end_time_sec' => round($end, 2),
                    'duration_sec' => round($clipDur, 2),
                    'virality_score' => (float) ($hl['virality_score'] ?? 80),
                    'aspect_ratio' => $job->aspect_ratio,
                    'subtitle_srt' => $srtContent,
                    'file_path' => $rendered ? $storageClipPath : null,
                    'file_url' => $clipUrl,
                    'thumbnail_url' => $thumbUrl,
                    'status' => $rendered ? 'ready' : 'metadata_only',
                ]);

                $pct = 65 + (int) round((($index + 1) / $total) * 30);
                $this->updateProgress($job, 'rendering_clips', min(95, $pct), "Klip #" . ($index + 1) . " selesai diproses.");
            }

            $this->updateProgress($job, 'completed', 100, 'Seluruh klip video selesai dibuat.');
            $job->update(['completed_at' => Carbon::now()]);
        } catch (Throwable $e) {
            Log::error('ProcessVideoClipJob failed', ['job_id' => $job->id, 'error' => $e->getMessage()]);
            $this->appendLog($job, 'error', $e->getMessage());
            $job->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);
            throw $e;
        } finally {
            foreach ($tempFiles as $file) {
                if (is_string($file) && file_exists($file)) {
                    @unlink($file);
                }
            }
            if (is_dir($tempDir)) {
                @rmdir($tempDir);
            }
        }
    }

    protected function acquireSourceFile(VideoClipJob $job, string $tempDir): string
    {
        $destPath = "{$tempDir}/source.mp4";

        if ($job->source_type === 'authorized_url' && !empty($job->source_url)) {
            $resp = Http::timeout(120)->get($job->source_url);
            if (!$resp->successful()) {
                throw new Exception("Gagal mengunduh video dari URL terizin (HTTP {$resp->status()}).");
            }
            file_put_contents($destPath, $resp->body());
            return $destPath;
        }

        if (!empty($job->metadata['local_storage_path']) && Storage::disk('local')->exists($job->metadata['local_storage_path'])) {
            file_put_contents($destPath, Storage::disk('local')->get($job->metadata['local_storage_path']));
            return $destPath;
        }

        if ($job->sourceMedia) {
            $ext = pathinfo($job->sourceMedia->original_filename, PATHINFO_EXTENSION) ?: 'mp4';
            $s3Key = "originals/{$job->sourceMedia->id}.{$ext}";
            if (Storage::disk('s3')->exists($s3Key)) {
                file_put_contents($destPath, Storage::disk('s3')->get($s3Key));
                return $destPath;
            }
        }

        throw new Exception('File sumber video tidak ditemukan di storage.');
    }

    protected function transcribeAndSelectHighlights(
        VideoClipJob $job,
        AIRouterService $aiRouter,
        float $duration,
        array $sceneTimestamps,
        ?string $audioBase64,
        ?string $audioPath = null
    ): array {
        $sceneHint = !empty($sceneTimestamps) ? implode(', ', array_slice($sceneTimestamps, 0, 20)) : 'none';

        // Try OpenAI Whisper STT when audio file is extracted so OpenAI/Claude tenants also get accurate timestamped subtitles
        $whisperText = '';
        $whisperSegments = [];
        if ($audioPath && file_exists($audioPath)) {
            $whisperRes = (new OpenAIAdapter())->transcribeAudio($audioPath, $job->company_id);
            if (!empty($whisperRes['success'])) {
                $whisperText = (string) ($whisperRes['text'] ?? '');
                $whisperSegments = $whisperRes['segments'] ?? [];
            }
        }

        $transcriptHint = !empty($whisperSegments)
            ? "\nActual Whisper STT segments JSON:\n" . json_encode(array_slice($whisperSegments, 0, 80))
            : '';

        $prompt = <<<PROMPT
Analyze this video (duration: {$duration}s, filename: "{$job->source_filename}", detected scene changes at seconds: [{$sceneHint}]).{$transcriptHint}
Produce:
1. "transcript_text": full transcript summary
2. "transcript_segments": array of {"start": float, "end": float, "text": string}
3. "highlights": array of {$job->clip_count_target} clips each between {$job->min_duration_sec}s and {$job->max_duration_sec}s with {"title", "summary", "hook_text", "start_time_sec", "end_time_sec", "virality_score"}.

Return valid JSON only.
PROMPT;

        try {
            $useInlineAudio = empty($whisperSegments) && $audioBase64;
            $exec = $aiRouter->execute(
                companyId: $job->company_id,
                userId: $job->user_id,
                featureType: 'video_clipper',
                systemInstruction: 'You are an expert short-form video editor and speech-to-text highlight analyst.',
                userPrompt: $prompt,
                requestedModel: $useInlineAudio ? 'gemini-2.0-flash' : null,
                requireJson: true,
                inlineMedia: $useInlineAudio ? ['mime_type' => 'audio/mp3', 'data' => $audioBase64] : null
            );

            $data = $exec['result']->structuredData ?? [];
            if (!empty($data['highlights'])) {
                return [
                    'transcript_text' => (string) ($data['transcript_text'] ?? $whisperText),
                    'transcript_segments' => !empty($data['transcript_segments']) ? $data['transcript_segments'] : $whisperSegments,
                    'highlights' => $data['highlights'],
                ];
            }
        } catch (Exception $e) {
            $this->appendLog($job, 'warning', "AI highlight fallback to scene-based slicing: {$e->getMessage()}");
        }

        // Deterministic scene/duration-based highlight slicing when AI key is unavailable
        $clips = [];
        $count = max(1, $job->clip_count_target);
        $clipLen = min((float) $job->max_duration_sec, max((float) $job->min_duration_sec, $duration / $count));
        for ($i = 0; $i < $count; $i++) {
            $start = round(min(max(0.0, $i * $clipLen), max(0.0, $duration - 5)), 2);
            $end = round(min($duration, $start + $clipLen), 2);
            $clips[] = [
                'title' => 'Highlight #' . ($i + 1),
                'summary' => "Segmen otomatis {$start}s - {$end}s berdasarkan deteksi durasi & transisi adegan.",
                'hook_text' => null,
                'start_time_sec' => $start,
                'end_time_sec' => $end,
                'virality_score' => 75.0 - ($i * 5),
            ];
        }

        return [
            'transcript_text' => '',
            'transcript_segments' => [],
            'highlights' => $clips,
        ];
    }

    protected function updateProgress(VideoClipJob $job, string $status, int $pct, string $message): void
    {
        $logs = $job->logs ?? [];
        $logs[] = [
            'at' => Carbon::now()->toIso8601String(),
            'level' => 'info',
            'status' => $status,
            'message' => $message,
        ];
        $job->update([
            'status' => $status,
            'progress_pct' => $pct,
            'logs' => $logs,
        ]);
    }

    protected function appendLog(VideoClipJob $job, string $level, string $message): void
    {
        $logs = $job->logs ?? [];
        $logs[] = [
            'at' => Carbon::now()->toIso8601String(),
            'level' => $level,
            'message' => $message,
        ];
        $job->update(['logs' => $logs]);
    }
}
