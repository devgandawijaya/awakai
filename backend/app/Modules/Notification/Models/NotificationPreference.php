<?php

namespace App\Modules\Notification\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Auth\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationPreference extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'notification_preferences';

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'event_key',
        'in_app_enabled',
        'email_enabled',
        'telegram_enabled',
        'created_at',
    ];

    protected $casts = [
        'in_app_enabled' => 'boolean',
        'email_enabled' => 'boolean',
        'telegram_enabled' => 'boolean',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
