<?php

namespace App\Modules\RBAC\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Auth\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'roles';

    public $timestamps = false;

    protected $fillable = [
        'name',
        'display_name',
        'description',
        'is_system_built_in',
        'created_at',
    ];

    protected $casts = [
        'is_system_built_in' => 'boolean',
        'created_at' => 'datetime',
    ];

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions', 'role_id', 'permission_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_roles', 'role_id', 'user_id')
            ->withPivot('company_id');
    }
}
