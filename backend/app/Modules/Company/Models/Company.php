<?php

namespace App\Modules\Company\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Auth\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Company extends Model
{
    use HasFactory, HasUuidPrimaryKey;

    protected $table = 'companies';

    protected $fillable = [
        'name',
        'slug',
        'logo_url',
        'timezone',
        'default_language',
        'status',
    ];

    /**
     * Anggota pengguna di perusahaan ini.
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_users', 'company_id', 'user_id')
            ->withPivot('status', 'joined_at');
    }

    /**
     * Snapshot kuota penggunaan aktif perusahaan.
     */
    public function quota(): HasOne
    {
        return $this->hasOne(UsageQuota::class, 'company_id');
    }
}
