<?php

namespace App\Modules\Company\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

class UsageQuota extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'usage_quotas';

    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'used_brands',
        'used_social_accounts',
        'used_team_members',
        'used_storage_bytes',
        'used_monthly_posts',
        'reset_at',
    ];

    protected $casts = [
        'used_brands' => 'integer',
        'used_social_accounts' => 'integer',
        'used_team_members' => 'integer',
        'used_storage_bytes' => 'integer',
        'used_monthly_posts' => 'integer',
        'reset_at' => 'datetime',
    ];
}
