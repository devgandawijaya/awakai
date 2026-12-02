<?php

namespace App\Modules\Social\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

class SocialPlatform extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'social_platforms';

    public $timestamps = false;

    protected $fillable = [
        'code',
        'name',
        'logo_icon',
        'is_active',
        'capabilities',
        'created_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'capabilities' => 'array',
        'created_at' => 'datetime',
    ];
}
