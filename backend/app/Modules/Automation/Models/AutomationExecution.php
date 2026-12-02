<?php

namespace App\Modules\Automation\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Content\Models\ContentPost;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutomationExecution extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'automation_executions';

    protected $fillable = [
        'company_id',
        'automation_id',
        'content_post_id',
        'idempotency_key',
        'status',
        'current_step',
        'step_logs',
        'recommendations',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'current_step' => 'integer',
        'step_logs' => 'array',
        'recommendations' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function automation(): BelongsTo
    {
        return $this->belongsTo(Automation::class, 'automation_id');
    }

    public function contentPost(): BelongsTo
    {
        return $this->belongsTo(ContentPost::class, 'content_post_id');
    }
}
