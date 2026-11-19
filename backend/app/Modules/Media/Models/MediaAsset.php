<?php

namespace App\Modules\Media\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MediaAsset extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'media_assets';

    protected $fillable = [
        'company_id',
        'folder_id',
        'original_filename',
        'file_hash_sha256',
        'mime_type',
        'file_size_bytes',
        'original_file_url',
        'processed_file_url',
        'thumbnail_url',
        'duration_seconds',
        'width_px',
        'height_px',
        'processing_status',
        'error_message',
    ];

    protected $casts = [
        'file_size_bytes' => 'integer',
        'duration_seconds' => 'integer',
        'width_px' => 'integer',
        'height_px' => 'integer',
    ];

    public function folder(): BelongsTo
    {
        return $this->belongsTo(MediaFolder::class, 'folder_id');
    }

    public function isVideo(): bool
    {
        return str_starts_with($this->mime_type, 'video/');
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    public function isReady(): bool
    {
        return $this->processing_status === 'ready';
    }
}
