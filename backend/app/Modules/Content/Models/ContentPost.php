<?php

namespace App\Modules\Content\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Auth\Models\User;
use App\Modules\Brand\Models\Brand;
use App\Modules\Media\Models\MediaAsset;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentPost extends Model
{
    use HasFactory, HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'content_posts';

    protected $fillable = [
        'company_id',
        'brand_id',
        'author_user_id',
        'title',
        'master_caption',
        'master_hashtags',
        'status',
        'scheduled_at',
        'published_at',
    ];

    protected $casts = [
        'master_hashtags' => 'array',
        'scheduled_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ContentVariant::class, 'post_id');
    }

    public function mediaAssets(): BelongsToMany
    {
        return $this->belongsToMany(MediaAsset::class, 'content_post_media', 'post_id', 'media_asset_id')
            ->using(ContentPostMedia::class)
            ->withPivot('display_order')
            ->orderByPivot('display_order', 'asc');
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(\App\Modules\Analytics\Models\PostMetric::class, 'content_post_id');
    }
}
