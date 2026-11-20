<?php

namespace App\Modules\CMS\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

class CmsSection extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'cms_sections';

    protected $fillable = [
        'section_key',
        'title',
        'content_payload',
        'display_order',
        'is_active',
    ];

    protected $casts = [
        'content_payload' => 'array',
        'display_order' => 'integer',
        'is_active' => 'boolean',
    ];
}
