<?php

namespace App\Modules\Billing\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'plans';

    protected $fillable = [
        'code',
        'name',
        'description',
        'price_monthly',
        'price_yearly',
        'max_brands',
        'max_social_accounts',
        'max_team_members',
        'storage_limit_bytes',
        'monthly_post_limit',
        'monthly_ai_credits',
        'features',
        'is_active',
        'display_order',
    ];

    protected $casts = [
        'price_monthly' => 'float',
        'price_yearly' => 'float',
        'max_brands' => 'integer',
        'max_social_accounts' => 'integer',
        'max_team_members' => 'integer',
        'storage_limit_bytes' => 'integer',
        'monthly_post_limit' => 'integer',
        'monthly_ai_credits' => 'integer',
        'features' => 'array',
        'is_active' => 'boolean',
        'display_order' => 'integer',
    ];

    public function planFeatures(): HasMany
    {
        return $this->hasMany(PlanFeature::class, 'plan_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'plan_id');
    }

    public function isFree(): bool
    {
        return $this->code === 'free' || $this->price_monthly == 0;
    }
}
