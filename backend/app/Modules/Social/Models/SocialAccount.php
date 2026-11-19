<?php

namespace App\Modules\Social\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Brand\Models\Brand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SocialAccount extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'social_accounts';

    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'brand_id',
        'platform_id',
        'platform_account_id',
        'account_name',
        'username',
        'profile_picture_url',
        'account_type',
        'connection_status',
        'connected_at',
    ];

    protected $casts = [
        'connected_at' => 'datetime',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function platform(): BelongsTo
    {
        return $this->belongsTo(SocialPlatform::class, 'platform_id');
    }

    public function token(): HasOne
    {
        return $this->hasOne(SocialToken::class, 'social_account_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(IntegrationLog::class, 'social_account_id');
    }

    public function isConnected(): bool
    {
        return $this->connection_status === 'connected';
    }
}
