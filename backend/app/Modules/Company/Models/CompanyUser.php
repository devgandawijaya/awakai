<?php

namespace App\Modules\Company\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Auth\Models\User;
use Illuminate\Database\Eloquent\Relations\Pivot;

class CompanyUser extends Pivot
{
    use HasUuidPrimaryKey;

    protected $table = 'company_users';

    public $timestamps = false;
    public $incrementing = false;

    protected $fillable = [
        'company_id',
        'user_id',
        'status',
        'joined_at',
    ];

    protected $casts = [
        'joined_at' => 'datetime',
    ];
}
