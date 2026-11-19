<?php

namespace App\Modules\Social\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationGuide extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'integration_guides';

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    protected $fillable = [
        'platform_id',
        'title',
        'step_instructions',
        'troubleshooting_notes',
        'created_at',
    ];

    protected $casts = [
        'step_instructions' => 'array',
        'created_at' => 'datetime',
    ];

    public function platform(): BelongsTo
    {
        return $this->belongsTo(SocialPlatform::class, 'platform_id');
    }
}
