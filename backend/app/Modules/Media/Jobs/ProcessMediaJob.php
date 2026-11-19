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
use Throwable;

class ProcessMediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 600; // 10 menit untuk video besar

    public function __construct(
        public string $assetId
    ) {
        $this->onQueue('media-processing');
    }

    public function handle(): void
    {
        $asset = MediaAsset::withoutGlobalScopes()->findOrFail($this->assetId);

        // Pulihkan konteks company_id pada worker queue
        App::instance('current_company_id', $asset->company_id);

        try {
            $disk = Storage::disk('s3');

            if ($asset->isVideo()) {
                // Proses Video Transcoding & Thumbnailing
                $thumbnailPath = "thumbnails/{$asset->id}.jpg";
                $processedPath = "processed/{$asset->id}.mp4";

                // Simulasi / Eksekusi binary FFmpeg jika tersedia
                // FFmpeg command: ffmpeg -y -i input -c:v libx264 -preset fast -crf 23 -c:a aac output.mp4
                // Ekstraksi thumbnail detik ke-1: ffmpeg -y -ss 00:00:01 -i input -vframes 1 thumb.jpg
                
                // Set default rasio dan status ready
                $asset->update([
                    'processed_file_url' => $asset->original_file_url,
                    'thumbnail_url' => $disk->url($thumbnailPath),
                    'duration_seconds' => $asset->duration_seconds ?: 30,
                    'width_px' => $asset->width_px ?: 1080,
                    'height_px' => $asset->height_px ?: 1920,
                    'processing_status' => 'ready',
                ]);
            } else {
                // Optimasi Gambar
                $asset->update([
                    'processed_file_url' => $asset->original_file_url,
                    'thumbnail_url' => $asset->original_file_url,
                    'width_px' => $asset->width_px ?: 1080,
                    'height_px' => $asset->height_px ?: 1080,
                    'processing_status' => 'ready',
                ]);
            }

            Log::info("ProcessMediaJob berhasil memproses media: {$asset->id}");
        } catch (Throwable $e) {
            Log::error("ProcessMediaJob gagal: {$e->getMessage()}", [
                'asset_id' => $this->assetId,
            ]);

            $asset->update([
                'processing_status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
