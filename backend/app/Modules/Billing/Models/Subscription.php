<?php

namespace App\Modules\Billing\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Company\Models\Company;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'subscriptions';

    protected $fillable = [
        'company_id',
        'plan_id',
        'billing_cycle',
        'status',
        'current_period_starts_at',
        'current_period_ends_at',
        'trial_ends_at',
        'cancelled_at',
    ];

    protected $casts = [
        'current_period_starts_at' => 'datetime',
        'current_period_ends_at' => 'datetime',
        'trial_ends_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'subscription_id');
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['active', 'trialing'])
            && Carbon::now()->lte($this->current_period_ends_at);
    }

    public function isTrialing(): bool
    {
        return $this->status === 'trialing'
            && $this->trial_ends_at
            && Carbon::now()->lte($this->trial_ends_at);
    }

    public function isPastDue(): bool
    {
        return $this->status === 'past_due' || Carbon::now()->gt($this->current_period_ends_at);
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled' || !empty($this->cancelled_at);
    }
}
