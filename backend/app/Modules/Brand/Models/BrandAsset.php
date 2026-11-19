<?php

namespace App\Modules\Brand\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrandAsset extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'brand_assets';

    public $timestamps = false;

    protected $fillable = [
        'brand_id',
        'asset_type',
        'file_url',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }
}
