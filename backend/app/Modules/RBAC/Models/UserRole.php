<?php

namespace App\Modules\RBAC\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Relations\Pivot;

class UserRole extends Pivot
{
    use HasUuidPrimaryKey;

    protected $table = 'user_roles';

    public $timestamps = false;
    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'role_id',
        'company_id',
    ];
}
