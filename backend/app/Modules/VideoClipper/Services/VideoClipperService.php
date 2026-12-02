<?php

namespace App\Modules\VideoClipper\Services;

use App\Modules\Media\Models\MediaAsset;
use App\Modules\VideoClipper\Jobs\ProcessVideoClipJob;
use App\Modules\VideoClipper\Models\VideoClip;
use App\Modules\VideoClipper\Models\VideoClipJob;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VideoClipperService
{
    public function listJobs(string $companyId, ?string $search = null)
    {
        $query = VideoClipJob::where('company_id', $companyId)
            ->with(['clips', 'brand:id,name']);

        if (!empty(trim((string) $search))) {
            $term = '%' . mb_strtolower(trim((string) $search)) . '%';
            $query->whereRaw("LOWER(COALESCE(source_filename, '')) LIKE ?", [$term]);
        }

        return $query->orderByDesc('created_at')->paginate(15);
    }

    public function getJob(string $companyId, string $jobId): VideoClipJob
    {
        return VideoClipJob::where('company_id', $companyId)
            ->with(['clips', 'brand:id,name', 'sourceMedia'])
            ->findOrFail($jobId);
    }

    public function createJob(string $companyId, string $userId, array $data, ?UploadedFile $videoFile = null): VideoClipJob
    {
        $sourceType = $data['source_type'];
        $metadata = [];
        $filename = null;

        if ($sourceType === 'upload') {
            if (!$videoFile || !$videoFile->isValid()) {
                throw new Exception('File video wajib diunggah dengan format valid.');
            }
            $ext = $videoFile->getClientOriginalExtension() ?: 'mp4';
            $filename = $videoFile->getClientOriginalName();
            $localKey = "clipper_sources/{$companyId}/" . Str::uuid() . ".{$ext}";
            Storage::disk('local')->put($localKey, file_get_contents($videoFile->getRealPath()));
            $metadata['local_storage_path'] = $localKey;
        } elseif ($sourceType === 'authorized_url') {
            $url = (string) ($data['source_url'] ?? '');
            $this->validateAuthorizedUrl($url);
            $filename = basename(parse_url($url, PHP_URL_PATH) ?: 'imported_video.mp4');
        } elseif ($sourceType === 'media_library') {
            $asset = MediaAsset::where('company_id', $companyId)->findOrFail($data['source_media_id']);
            if (!$asset->isVideo()) {
                throw new Exception('Aset media terpilih bukan file video.');
            }
            $filename = $asset->original_filename;
        }

        $job = VideoClipJob::create([
            'company_id' => $companyId,
            'user_id' => $userId,
            'brand_id' => $data['brand_id'] ?? null,
            'source_media_id' => $data['source_media_id'] ?? null,
            'source_type' => $sourceType,
            'source_url' => $data['source_url'] ?? null,
            'source_filename' => $filename,
            'status' => 'queued',
            'progress_pct' => 0,
            'clip_count_target' => (int) ($data['clip_count_target'] ?? 3),
            'min_duration_sec' => (int) ($data['min_duration_sec'] ?? 15),
            'max_duration_sec' => (int) ($data['max_duration_sec'] ?? 60),
            'aspect_ratio' => $data['aspect_ratio'] ?? '9:16',
            'subtitle_style' => $data['subtitle_style'] ?? ['enabled' => true, 'font_size' => 22, 'highlight_color' => '#16A34A'],
            'metadata' => $metadata,
            'logs' => [['at' => now()->toIso8601String(), 'level' => 'info', 'message' => 'Job antrean video clipper dibuat.']],
        ]);

        ProcessVideoClipJob::dispatch($job->id, $companyId);

        return $job->load('clips');
    }

    public function updateClip(string $companyId, string $clipId, array $data): VideoClip
    {
        $clip = VideoClip::where('company_id', $companyId)->findOrFail($clipId);
        $start = (float) ($data['start_time_sec'] ?? $clip->start_time_sec);
        $end = (float) ($data['end_time_sec'] ?? $clip->end_time_sec);
        if ($end <= $start) {
            throw new Exception('Waktu selesai klip harus lebih besar dari waktu mulai.');
        }

        $clip->update([
            'title' => $data['title'] ?? $clip->title,
            'summary' => $data['summary'] ?? $clip->summary,
            'hook_text' => $data['hook_text'] ?? $clip->hook_text,
            'start_time_sec' => $start,
            'end_time_sec' => $end,
            'duration_sec' => round($end - $start, 2),
            'subtitle_srt' => $data['subtitle_srt'] ?? $clip->subtitle_srt,
        ]);

        return $clip->fresh();
    }

    public function saveClipToMediaLibrary(string $companyId, string $clipId): MediaAsset
    {
        $clip = VideoClip::where('company_id', $companyId)->findOrFail($clipId);
        if ($clip->savedMediaAsset) {
            return $clip->savedMediaAsset;
        }

        $asset = MediaAsset::create([
            'company_id' => $companyId,
            'original_filename' => Str::slug($clip->title) . '.mp4',
            'file_hash_sha256' => hash('sha256', "clip:{$clip->id}:{$clip->updated_at}"),
            'mime_type' => 'video/mp4',
            'file_size_bytes' => 0,
            'original_file_url' => $clip->file_url ?: '/storage/' . ($clip->file_path ?: "clips/{$clip->id}.mp4"),
            'processed_file_url' => $clip->file_url,
            'thumbnail_url' => $clip->thumbnail_url,
            'duration_seconds' => (int) round($clip->duration_sec),
            'width_px' => $clip->aspect_ratio === '9:16' ? 1080 : 1920,
            'height_px' => $clip->aspect_ratio === '9:16' ? 1920 : 1080,
            'processing_status' => 'ready',
        ]);

        $clip->update(['saved_media_asset_id' => $asset->id]);

        return $asset;
    }

    public function deleteJob(string $companyId, string $jobId): void
    {
        $job = VideoClipJob::where('company_id', $companyId)->findOrFail($jobId);
        $job->delete();
    }

    protected function validateAuthorizedUrl(string $url): void
    {
        $parsed = parse_url($url);
        $scheme = strtolower($parsed['scheme'] ?? '');
        $host = strtolower($parsed['host'] ?? '');

        if (!in_array($scheme, ['http', 'https'], true) || empty($host)) {
            throw new Exception('URL video tidak valid. Gunakan protokol http atau https.');
        }

        if (
            in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true) ||
            str_starts_with($host, '10.') ||
            str_starts_with($host, '192.168.') ||
            preg_match('/^172\.(1[6-9]|2\d|3[0-1])\./', $host)
        ) {
            throw new Exception('Akses ke alamat jaringan internal tidak diizinkan (SSRF guard).');
        }
    }
}
