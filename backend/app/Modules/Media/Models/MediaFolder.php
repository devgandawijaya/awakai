<?php

namespace App\Modules\Media\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MediaFolder extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'media_folders';

    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'parent_folder_id',
        'name',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function parentFolder(): BelongsTo
    {
        return $this->belongsTo(MediaFolder::class, 'parent_folder_id');
    }

    public function subFolders(): HasMany
    {
        return $this->hasMany(MediaFolder::class, 'parent_folder_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(MediaAsset::class, 'folder_id');
    }
}
