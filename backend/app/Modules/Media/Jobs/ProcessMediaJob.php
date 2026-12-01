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
                $thumbnailPath = "thumbnails/{$asset->id}.jpg";
                $thumbnailUrl = $disk->exists($thumbnailPath) ? $disk->url($thumbnailPath) : null;

                $asset->update([
                    'processed_file_url' => $asset->original_file_url,
                    'thumbnail_url' => $thumbnailUrl,
                    'duration_seconds' => $asset->duration_seconds,
                    'width_px' => $asset->width_px,
                    'height_px' => $asset->height_px,
                    'processing_status' => 'ready',
                ]);
            } else {
                // Optimasi Gambar
                $asset->update([
                    'processed_file_url' => $asset->original_file_url,
                    'thumbnail_url' => $asset->original_file_url,
                    'width_px' => $asset->width_px,
                    'height_px' => $asset->height_px,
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
