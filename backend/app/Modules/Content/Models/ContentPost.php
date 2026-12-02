<?php

namespace App\Modules\Content\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\AI\Models\AiAgent;
use App\Modules\Auth\Models\User;
use App\Modules\Brand\Models\Brand;
use App\Modules\Media\Models\MediaAsset;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ContentPost extends Model
{
    use HasFactory, HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'content_posts';

    protected $fillable = [
        'company_id',
        'brand_id',
        'author_user_id',
        'category_id',
        'ai_agent_id',
        'content_format',
        'title',
        'master_caption',
        'master_hashtags',
        'provenance_metadata',
        'content_fingerprint',
        'status',
        'scheduled_at',
        'published_at',
    ];

    protected $casts = [
        'master_hashtags' => 'array',
        'provenance_metadata' => 'array',
        'scheduled_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $post) {
            if (!empty($post->master_caption)) {
                $normalized = preg_replace('/\s+/', ' ', mb_strtolower(trim($post->master_caption)));
                $post->content_fingerprint = hash('sha256', $normalized);
            }
        });
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ContentCategory::class, 'category_id');
    }

    public function aiAgent(): BelongsTo
    {
        return $this->belongsTo(AiAgent::class, 'ai_agent_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ContentVariant::class, 'post_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ContentPostVersion::class, 'post_id')->orderByDesc('version_number');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(ContentTag::class, 'content_post_tags', 'post_id', 'tag_id')
            ->using(new class extends \Illuminate\Database\Eloquent\Relations\Pivot {
                public $incrementing = false;
                protected $keyType = 'string';
                protected static function booted(): void
                {
                    static::creating(function ($pivot) {
                        if (empty($pivot->id)) {
                            $pivot->id = (string) Str::uuid();
                        }
                        if (empty($pivot->company_id) && app()->bound('current_company_id')) {
                            $pivot->company_id = app('current_company_id');
                        }
                    });
                }
            });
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
