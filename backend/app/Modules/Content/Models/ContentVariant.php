<?php

namespace App\Modules\Content\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Social\Models\SocialPlatform;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentVariant extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'content_variants';

    protected $fillable = [
        'post_id',
        'platform_id',
        'platform_caption',
        'platform_hashtags',
        'platform_specific_metadata',
    ];

    protected $casts = [
        'platform_hashtags' => 'array',
        'platform_specific_metadata' => 'array',
    ];

    public function post(): BelongsTo
    {
        return $this->belongsTo(ContentPost::class, 'post_id');
    }

    public function platform(): BelongsTo
    {
        return $this->belongsTo(SocialPlatform::class, 'platform_id');
    }
}
