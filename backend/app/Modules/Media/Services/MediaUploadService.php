<?php

namespace App\Modules\Media\Services;

use App\Modules\Company\Models\UsageQuota;
use App\Modules\Media\Jobs\ProcessMediaJob;
use App\Modules\Media\Models\MediaAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MediaUploadService
{
    /**
     * Upload dan proses aset media dengan deduplikasi SHA-256 dan pelacakan kuota.
     */
    public function uploadMedia(string $companyId, UploadedFile $file, ?string $folderId = null): array
    {
        // 1. Validasi Tipe MIME
        $mimeType = $file->getMimeType();
        $allowedMimes = [
            'image/jpeg', 'image/png', 'image/webp',
            'video/mp4', 'video/quicktime'
        ];

        if (!in_array($mimeType, $allowedMimes)) {
            throw ValidationException::withMessages([
                'file' => ['Format file tidak didukung. Format yang diizinkan: JPG, PNG, WebP, MP4, MOV.'],
            ]);
        }

        $fileSize = $file->getSize();

        // 2. Cek Kuota Penyimpanan
        $quota = UsageQuota::where('company_id', $companyId)->first();
        $maxStorageBytes = 20 * 1024 * 1024 * 1024; // 20 GB default
        if ($quota && ($quota->used_storage_bytes + $fileSize) > $maxStorageBytes) {
            throw ValidationException::withMessages([
                'file' => ['Kapasitas penyimpanan perusahaan telah melampaui batas kuota paket.'],
            ]);
        }

        // 3. Hitung SHA-256 Hash untuk Deduplikasi
        $fileHash = hash_file('sha256', $file->getRealPath());

        $existingAsset = MediaAsset::where('company_id', $companyId)
            ->where('file_hash_sha256', $fileHash)
            ->first();

        if ($existingAsset) {
            return [
                'is_duplicate' => true,
                'asset' => $existingAsset,
                'message' => 'File identik sudah ada di pustaka media Anda (Deduplikasi otomatis).',
            ];
        }

        // 4. Simpan File Master Asli ke S3/MinIO
        $extension = $file->getClientOriginalExtension() ?: 'bin';
        $assetId = (string) Str::uuid();
        $s3Path = "originals/{$assetId}.{$extension}";

        $disk = Storage::disk('s3');
        $disk->put($s3Path, file_get_contents($file->getRealPath()));
        $originalUrl = $disk->url($s3Path);

        // 5. Buat Record Media Asset di Database
        $asset = DB::transaction(function () use (
            $assetId, $companyId, $folderId, $file, $fileHash, $mimeType, $fileSize, $originalUrl, $quota
        ) {
            $created = MediaAsset::create([
                'id' => $assetId,
                'company_id' => $companyId,
                'folder_id' => $folderId,
                'original_filename' => $file->getClientOriginalName(),
                'file_hash_sha256' => $fileHash,
                'mime_type' => $mimeType,
                'file_size_bytes' => $fileSize,
                'original_file_url' => $originalUrl,
                'processing_status' => 'processing',
            ]);

            if ($quota) {
                $quota->increment('used_storage_bytes', $fileSize);
            }

            return $created;
        });

        // 6. Jalankan Processing Job Asinkron
        dispatch(new ProcessMediaJob($asset->id));

        return [
            'is_duplicate' => false,
            'asset' => $asset,
            'message' => 'Media berhasil diunggah. Optimasi dan ekstraksi thumbnail sedang diproses.',
        ];
    }
}
