<?php

namespace App\Modules\Approval\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalStep extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'approval_steps';

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    protected $fillable = [
        'workflow_id',
        'step_order',
        'step_name',
        'required_role',
        'created_at',
    ];

    protected $casts = [
        'step_order' => 'integer',
        'created_at' => 'datetime',
    ];

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(ApprovalWorkflow::class, 'workflow_id');
    }
}
