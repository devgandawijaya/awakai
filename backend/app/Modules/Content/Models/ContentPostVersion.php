<?php

namespace App\Modules\Content\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Auth\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentPostVersion extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'content_post_versions';

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'post_id',
        'edited_by_user_id',
        'version_number',
        'title',
        'master_caption',
        'master_hashtags',
        'variants_snapshot',
        'change_reason',
        'created_at',
    ];

    protected $casts = [
        'version_number' => 'integer',
        'master_hashtags' => 'array',
        'variants_snapshot' => 'array',
        'created_at' => 'datetime',
    ];

    public function post(): BelongsTo
    {
        return $this->belongsTo(ContentPost::class, 'post_id');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by_user_id');
    }
}
