<?php

namespace App\Modules\Strategy\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Content\Models\ContentPost;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StrategyItem extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'strategy_items';

    protected $fillable = [
        'company_id',
        'strategy_id',
        'content_post_id',
        'planned_date',
        'platform_code',
        'content_format',
        'topic',
        'keywords',
        'brief',
        'status',
    ];

    protected $casts = [
        'planned_date' => 'date',
        'keywords' => 'array',
    ];

    public function strategy(): BelongsTo
    {
        return $this->belongsTo(ContentStrategy::class, 'strategy_id');
    }

    public function contentPost(): BelongsTo
    {
        return $this->belongsTo(ContentPost::class, 'content_post_id');
    }
}
