<?php

namespace App\Modules\RBAC\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Relations\Pivot;

class RolePermission extends Pivot
{
    use HasUuidPrimaryKey;

    protected $table = 'role_permissions';

    public $timestamps = false;
    public $incrementing = false;

    protected $fillable = [
        'role_id',
        'permission_id',
    ];
}
