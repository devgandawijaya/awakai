<?php

namespace App\Modules\RBAC\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Company\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamInvitation extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'team_invitations';

    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'email',
        'role',
        'token',
        'expires_at',
        'status',
        'created_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
