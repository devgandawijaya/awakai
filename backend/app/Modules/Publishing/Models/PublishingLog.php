<?php

namespace App\Modules\Publishing\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublishingLog extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'publishing_logs';

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    protected $fillable = [
        'publishing_job_id',
        'level',
        'message',
        'raw_request_payload',
        'raw_response_payload',
        'created_at',
    ];

    protected $casts = [
        'raw_request_payload' => 'array',
        'raw_response_payload' => 'array',
        'created_at' => 'datetime',
    ];

    public function job(): BelongsTo
    {
        return $this->belongsTo(PublishingJob::class, 'publishing_job_id');
    }
}
