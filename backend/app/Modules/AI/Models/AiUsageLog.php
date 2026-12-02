<?php

namespace App\Modules\AI\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Auth\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiUsageLog extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'ai_usage_logs';

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'user_id',
        'model_id',
        'prompt_id',
        'ai_agent_id',
        'feature_key',
        'provider_name',
        'prompt_tokens',
        'completion_tokens',
        'credits_deducted',
        'is_byok',
        'estimated_cost_usd',
        'created_at',
    ];

    protected $casts = [
        'prompt_tokens' => 'integer',
        'completion_tokens' => 'integer',
        'credits_deducted' => 'integer',
        'is_byok' => 'boolean',
        'estimated_cost_usd' => 'float',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'model_id');
    }

    public function prompt(): BelongsTo
    {
        return $this->belongsTo(AiPrompt::class, 'prompt_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(AiAgent::class, 'ai_agent_id');
    }
}
