<?php

namespace App\Modules\Strategy\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\AI\Models\AiAgent;
use App\Modules\Brand\Models\Brand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentStrategy extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'content_strategies';

    protected $fillable = [
        'company_id',
        'brand_id',
        'ai_agent_id',
        'title',
        'period_type',
        'period_start',
        'period_end',
        'goals',
        'topic_recommendations',
        'keyword_recommendations',
        'trend_signals',
        'audience_insights',
        'competitor_research',
        'content_gaps',
        'performance_evaluation',
        'ai_recommendations',
        'status',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'goals' => 'array',
        'topic_recommendations' => 'array',
        'keyword_recommendations' => 'array',
        'trend_signals' => 'array',
        'audience_insights' => 'array',
        'competitor_research' => 'array',
        'content_gaps' => 'array',
        'performance_evaluation' => 'array',
        'ai_recommendations' => 'array',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(AiAgent::class, 'ai_agent_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StrategyItem::class, 'strategy_id')->orderBy('planned_date');
    }
}
