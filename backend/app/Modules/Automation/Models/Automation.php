<?php

namespace App\Modules\Automation\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\AI\Models\AiAgent;
use App\Modules\AI\Models\CompanyAiProvider;
use App\Modules\Brand\Models\Brand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Automation extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'automations';

    protected $fillable = [
        'company_id',
        'brand_id',
        'ai_agent_id',
        'company_ai_provider_id',
        'name',
        'status',
        'approval_mode',
        'categories',
        'topics',
        'target_account_ids',
        'content_formats',
        'language',
        'target_audience',
        'brand_voice',
        'frequency_type',
        'daily_limit',
        'timezone',
        'preferred_times',
        'monthly_credit_budget',
        'credits_spent_this_month',
        'emergency_stop_reason',
        'last_run_at',
        'next_run_at',
    ];

    protected $casts = [
        'categories' => 'array',
        'topics' => 'array',
        'target_account_ids' => 'array',
        'content_formats' => 'array',
        'preferred_times' => 'array',
        'daily_limit' => 'integer',
        'monthly_credit_budget' => 'integer',
        'credits_spent_this_month' => 'integer',
        'last_run_at' => 'datetime',
        'next_run_at' => 'datetime',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(AiAgent::class, 'ai_agent_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(CompanyAiProvider::class, 'company_ai_provider_id');
    }

    public function executions(): HasMany
    {
        return $this->hasMany(AutomationExecution::class, 'automation_id')->orderByDesc('created_at');
    }
}
