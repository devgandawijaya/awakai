<?php

namespace App\Modules\Analytics\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Company\Models\Company;
use App\Modules\Social\Models\SocialAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialAccountMetric extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'social_account_metrics';

    protected $fillable = [
        'company_id',
        'social_account_id',
        'followers_count',
        'following_count',
        'posts_count',
        'engagement_rate',
        'raw_data',
        'recorded_date',
    ];

    protected $casts = [
        'followers_count' => 'integer',
        'following_count' => 'integer',
        'posts_count' => 'integer',
        'engagement_rate' => 'float',
        'raw_data' => 'array',
        'recorded_date' => 'date',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class, 'social_account_id');
    }
}
