<?php

namespace App\Modules\Publishing\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublishingResult extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'publishing_results';

    public $timestamps = false;

    protected $fillable = [
        'publishing_job_id',
        'platform_post_id',
        'external_post_url',
        'performance_metrics',
        'published_at',
    ];

    protected $casts = [
        'performance_metrics' => 'array',
        'published_at' => 'datetime',
    ];

    public function job(): BelongsTo
    {
        return $this->belongsTo(PublishingJob::class, 'publishing_job_id');
    }
}
