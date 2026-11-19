<?php

namespace App\Modules\Brand\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Content\Models\ContentPost;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Brand extends Model
{
    use HasFactory, HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'brands';

    protected $fillable = [
        'company_id',
        'name',
        'slug',
        'logo_url',
        'brand_colors',
        'brand_voice',
        'default_hashtags',
    ];

    protected $casts = [
        'brand_colors' => 'array',
        'default_hashtags' => 'array',
    ];

    public function guidelines(): HasOne
    {
        return $this->hasOne(BrandGuideline::class, 'brand_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(BrandAsset::class, 'brand_id');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(ContentPost::class, 'brand_id');
    }
}
