<?php

namespace App\Modules\Support\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Auth\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportReply extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'support_replies';

    protected $fillable = [
        'ticket_id',
        'user_id',
        'is_staff_reply',
        'message',
        'attachment_urls',
    ];

    protected $casts = [
        'is_staff_reply' => 'boolean',
        'attachment_urls' => 'array',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'ticket_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
