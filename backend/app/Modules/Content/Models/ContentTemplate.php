<?php

namespace App\Modules\Content\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Brand\Models\Brand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentTemplate extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'content_templates';

    protected $fillable = [
        'company_id',
        'brand_id',
        'title',
        'template_body',
        'default_hashtags',
    ];

    protected $casts = [
        'default_hashtags' => 'array',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }
}
