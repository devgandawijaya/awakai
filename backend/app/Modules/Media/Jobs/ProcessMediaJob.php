<?php

namespace App\Modules\Media\Jobs;

use App\Modules\Media\Models\MediaAsset;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ProcessMediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 600;

    public function __construct(
        public string $assetId
    ) {
        $this->onQueue('media-processing');
    }

    public function handle(): void
    {
        $asset = MediaAsset::withoutGlobalScopes()->findOrFail($this->assetId);
        App::instance('current_company_id', $asset->company_id);

        $tempVideo = null;
        $tempThumb = null;

        try {
            $disk = Storage::disk('s3');

            if ($asset->isVideo()) {
                $tempDir = storage_path('app/temp_media');
                if (!is_dir($tempDir)) {
                    @mkdir($tempDir, 0775, true);
                }

                $ext = pathinfo($asset->original_filename, PATHINFO_EXTENSION) ?: 'mp4';
                $tempVideo = "{$tempDir}/" . Str::uuid() . ".{$ext}";
                $tempThumb = "{$tempDir}/" . Str::uuid() . '.jpg';

                $s3Key = "originals/{$asset->id}.{$ext}";
                if ($disk->exists($s3Key)) {
                    file_put_contents($tempVideo, $disk->get($s3Key));

                    // Extract metadata via ffprobe
                    $probeCmd = sprintf(
                        'ffprobe -v quiet -print_format json -show_format -show_streams %s 2>&1',
                        escapeshellarg($tempVideo)
                    );
                    $probeJson = json_decode((string) @shell_exec($probeCmd), true);
                    $duration = isset($probeJson['format']['duration']) ? (int) round((float) $probeJson['format']['duration']) : $asset->duration_seconds;
                    $videoStream = collect($probeJson['streams'] ?? [])->firstWhere('codec_type', 'video');
                    $width = $videoStream['width'] ?? $asset->width_px;
                    $height = $videoStream['height'] ?? $asset->height_px;

                    // Generate thumbnail at 1s mark via FFmpeg
                    $thumbCmd = sprintf(
                        'ffmpeg -y -ss 00:00:01 -i %s -vframes 1 -q:v 3 %s 2>&1',
                        escapeshellarg($tempVideo),
                        escapeshellarg($tempThumb)
                    );
                    @exec($thumbCmd);

                    $thumbnailUrl = $asset->thumbnail_url;
                    if (file_exists($tempThumb) && filesize($tempThumb) > 0) {
                        $thumbKey = "thumbnails/{$asset->id}.jpg";
                        $disk->put($thumbKey, file_get_contents($tempThumb));
                        $thumbnailUrl = $disk->url($thumbKey);
                    }

                    $asset->update([
                        'processed_file_url' => $asset->original_file_url,
                        'thumbnail_url' => $thumbnailUrl,
                        'duration_seconds' => $duration,
                        'width_px' => $width,
                        'height_px' => $height,
                        'processing_status' => 'ready',
                    ]);
                } else {
                    $asset->update([
                        'processed_file_url' => $asset->original_file_url,
                        'processing_status' => 'ready',
                    ]);
                }
            } else {
                $asset->update([
                    'processed_file_url' => $asset->original_file_url,
                    'thumbnail_url' => $asset->original_file_url,
                    'processing_status' => 'ready',
                ]);
            }

            Log::info("ProcessMediaJob completed asset processing: {$asset->id}");
        } catch (Throwable $e) {
            Log::error("ProcessMediaJob failed: {$e->getMessage()}", ['asset_id' => $this->assetId]);
            $asset->update([
                'processing_status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);
            throw $e;
        } finally {
            if ($tempVideo && file_exists($tempVideo)) {
                @unlink($tempVideo);
            }
            if ($tempThumb && file_exists($tempThumb)) {
                @unlink($tempThumb);
            }
        }
    }
}
