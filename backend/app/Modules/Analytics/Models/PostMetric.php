<?php

namespace App\Modules\Analytics\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Company\Models\Company;
use App\Modules\Content\Models\ContentPost;
use App\Modules\Publishing\Models\PublishingResult;
use App\Modules\Social\Models\SocialAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostMetric extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'post_metrics';

    protected $fillable = [
        'company_id',
        'content_post_id',
        'publishing_result_id',
        'social_account_id',
        'platform_post_id',
        'platform',
        'views_count',
        'watch_time_seconds',
        'likes_count',
        'comments_count',
        'shares_count',
        'saves_count',
        'clicks_count',
        'reach_count',
        'impressions_count',
        'engagement_rate',
        'raw_data',
        'metric_availability',
        'recorded_date',
    ];

    protected $casts = [
        'views_count' => 'integer',
        'watch_time_seconds' => 'integer',
        'likes_count' => 'integer',
        'comments_count' => 'integer',
        'shares_count' => 'integer',
        'saves_count' => 'integer',
        'clicks_count' => 'integer',
        'reach_count' => 'integer',
        'impressions_count' => 'integer',
        'engagement_rate' => 'float',
        'raw_data' => 'array',
        'metric_availability' => 'array',
        'recorded_date' => 'date',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function contentPost(): BelongsTo
    {
        return $this->belongsTo(ContentPost::class, 'content_post_id');
    }

    public function publishingResult(): BelongsTo
    {
        return $this->belongsTo(PublishingResult::class, 'publishing_result_id');
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class, 'social_account_id');
    }

    /**
     * Hitung total interaksi (likes + comments + shares).
     */
    public function getTotalInteractionsAttribute(): int
    {
        return (int) ($this->likes_count + $this->comments_count + $this->shares_count);
    }

    /**
     * Hitung formula resmi engagement rate.
     */
    public static function calculateEngagementRate(int $likes, int $comments, int $shares, int $reach, int $impressions = 0): float
    {
        $interactions = $likes + $comments + $shares;
        $denominator = $reach > 0 ? $reach : ($impressions > 0 ? $impressions : 0);

        if ($denominator === 0) {
            return 0.00;
        }

        return round(($interactions / $denominator) * 100, 2);
    }
}
