<?php

namespace App\Modules\Approval\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Auth\Models\User;
use App\Modules\Content\Models\ContentPost;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentApproval extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'content_approvals';

    protected $fillable = [
        'post_id',
        'current_step_id',
        'reviewer_user_id',
        'approval_status',
        'revision_notes',
        'reviewed_at',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];

    public function post(): BelongsTo
    {
        return $this->belongsTo(ContentPost::class, 'post_id');
    }

    public function currentStep(): BelongsTo
    {
        return $this->belongsTo(ApprovalStep::class, 'current_step_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ApprovalHistory::class, 'content_approval_id')->orderBy('created_at', 'desc');
    }

    public function isPending(): bool
    {
        return $this->approval_status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->approval_status === 'approved';
    }

    public function isRevisionRequested(): bool
    {
        return $this->approval_status === 'revision_requested';
    }
}
