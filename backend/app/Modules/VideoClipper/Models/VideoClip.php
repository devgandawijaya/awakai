<?php

namespace App\Modules\VideoClipper\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Media\Models\MediaAsset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VideoClip extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'video_clips';

    protected $fillable = [
        'company_id',
        'clip_job_id',
        'saved_media_asset_id',
        'title',
        'summary',
        'hook_text',
        'start_time_sec',
        'end_time_sec',
        'duration_sec',
        'virality_score',
        'aspect_ratio',
        'subtitle_srt',
        'file_path',
        'file_url',
        'thumbnail_url',
        'status',
    ];

    protected $casts = [
        'start_time_sec' => 'float',
        'end_time_sec' => 'float',
        'duration_sec' => 'float',
        'virality_score' => 'float',
    ];

    public function job(): BelongsTo
    {
        return $this->belongsTo(VideoClipJob::class, 'clip_job_id');
    }

    public function savedMediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'saved_media_asset_id');
    }
}
