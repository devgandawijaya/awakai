<?php

namespace App\Modules\VideoClipper\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Auth\Models\User;
use App\Modules\Brand\Models\Brand;
use App\Modules\Media\Models\MediaAsset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VideoClipJob extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'video_clip_jobs';

    protected $fillable = [
        'company_id',
        'user_id',
        'brand_id',
        'source_media_id',
        'source_type',
        'source_url',
        'source_filename',
        'status',
        'progress_pct',
        'clip_count_target',
        'min_duration_sec',
        'max_duration_sec',
        'aspect_ratio',
        'subtitle_style',
        'metadata',
        'transcript_text',
        'transcript_segments',
        'logs',
        'error_message',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'progress_pct' => 'integer',
        'clip_count_target' => 'integer',
        'min_duration_sec' => 'integer',
        'max_duration_sec' => 'integer',
        'subtitle_style' => 'array',
        'metadata' => 'array',
        'transcript_segments' => 'array',
        'logs' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function sourceMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'source_media_id');
    }

    public function clips(): HasMany
    {
        return $this->hasMany(VideoClip::class, 'clip_job_id')->orderByDesc('virality_score');
    }
}
