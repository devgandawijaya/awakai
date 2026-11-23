<?php

namespace App\Modules\Support\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

class KnowledgeArticle extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'knowledge_articles';

    protected $fillable = [
        'title',
        'slug',
        'category',
        'content',
        'video_url',
        'is_published',
        'display_order',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'display_order' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
