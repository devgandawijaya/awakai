<?php

namespace App\Modules\Content\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Relations\Pivot;

class ContentPostMedia extends Pivot
{
    use HasUuidPrimaryKey;

    protected $table = 'content_post_media';

    public $timestamps = false;
    public $incrementing = false;

    protected $fillable = [
        'post_id',
        'media_asset_id',
        'display_order',
    ];
}
