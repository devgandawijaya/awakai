<?php

namespace App\Modules\Auth\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Company\Models\Company;
use App\Modules\RBAC\Models\Permission;
use App\Modules\RBAC\Models\Role;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasUuidPrimaryKey;

    protected static function newFactory()
    {
        return \Database\Factories\UserFactory::new();
    }

    protected $table = 'users';

    protected $fillable = [
        'name',
        'email',
        'password_hash',
        'avatar_url',
        'phone_number',
        'email_verified_at',
        'status',
    ];

    protected $hidden = [
        'password_hash',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    public function getAuthPassword()
    {
        return $this->password_hash;
    }

    /**
     * Relasi ke perusahaan (Many-to-Many).
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_users', 'user_id', 'company_id')
            ->withPivot('status', 'joined_at');
    }

    /**
     * Relasi ke roles.
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles', 'user_id', 'role_id')
            ->withPivot('company_id');
    }

    /**
     * Relasi ke riwayat login.
     */
    public function loginHistories(): HasMany
    {
        return $this->hasMany(LoginHistory::class, 'user_id');
    }

    /**
     * Relasi ke sesi aktif.
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(UserSession::class, 'user_id');
    }

    /**
     * Cek apakah user adalah Super Admin sistem.
     */
    public function isSuperAdmin(): bool
    {
        return $this->roles()->where('roles.name', 'super_admin')->exists();
    }

    /**
     * Cek apakah user memiliki peran spesifik di perusahaan tertentu.
     */
    public function hasRole(string|array $roles, ?string $companyId = null): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $roles = (array) $roles;

        $query = $this->roles()->whereIn('roles.name', $roles);

        if (!empty($companyId)) {
            $query->where('user_roles.company_id', $companyId);
        }

        return $query->exists();
    }

    /**
     * Cek apakah user memiliki permission di perusahaan tertentu.
     */
    public function hasPermission(string $permissionName, ?string $companyId = null): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $query = $this->roles();

        if (!empty($companyId)) {
            $query->where('user_roles.company_id', $companyId);
        }

        $roles = $query->with('permissions')->get();

        foreach ($roles as $role) {
            if ($role->permissions->contains('name', $permissionName)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cek apakah user memiliki permission ATAU role.
     */
    public function hasPermissionOrRole(string $permissionOrRole, ?string $companyId = null): bool
    {
        if ($this->hasRole($permissionOrRole, $companyId)) {
            return true;
        }

        return $this->hasPermission($permissionOrRole, $companyId);
    }
}
