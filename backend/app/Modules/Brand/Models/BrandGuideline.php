<?php

namespace App\Modules\Brand\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrandGuideline extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'brand_guidelines';

    public $timestamps = false;

    protected $fillable = [
        'brand_id',
        'tone_of_voice',
        'target_audience',
        'writing_rules',
        'prohibited_words',
        'updated_at',
    ];

    protected $casts = [
        'prohibited_words' => 'array',
        'updated_at' => 'datetime',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }
}
