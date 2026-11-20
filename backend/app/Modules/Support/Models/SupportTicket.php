<?php

namespace App\Modules\Support\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Auth\Models\User;
use App\Modules\Company\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportTicket extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'support_tickets';

    protected $fillable = [
        'company_id',
        'user_id',
        'ticket_number',
        'subject',
        'category',
        'priority',
        'status',
        'resolved_at',
    ];

    protected $casts = [
        'resolved_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(SupportReply::class, 'ticket_id')->orderBy('created_at', 'asc');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['open', 'in_progress', 'waiting_customer']);
    }
}
