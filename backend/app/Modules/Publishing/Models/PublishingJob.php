<?php

namespace App\Modules\Publishing\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Company\Models\Company;
use App\Modules\Content\Models\ContentPost;
use App\Modules\Social\Models\SocialAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PublishingJob extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'publishing_jobs';

    protected $fillable = [
        'company_id',
        'post_id',
        'social_account_id',
        'queue_name',
        'idempotency_key',
        'attempt_count',
        'scheduled_at',
        'started_at',
        'completed_at',
        'status',
        'error_message',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'attempt_count' => 'integer',
    ];

    public function post(): BelongsTo
    {
        return $this->belongsTo(ContentPost::class, 'post_id');
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class, 'social_account_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(PublishingLog::class, 'publishing_job_id')->orderBy('created_at', 'asc');
    }

    public function result(): HasOne
    {
        return $this->hasOne(PublishingResult::class, 'publishing_job_id');
    }

    public function isQueued(): bool
    {
        return $this->status === 'queued';
    }

    public function isProcessing(): bool
    {
        return $this->status === 'processing';
    }

    public function isSuccess(): bool
    {
        return $this->status === 'success';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }
}
