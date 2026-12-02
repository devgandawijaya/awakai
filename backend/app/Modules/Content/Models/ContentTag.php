<?php

namespace App\Modules\Content\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

class ContentTag extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'content_tags';

    protected $fillable = [
        'company_id',
        'name',
        'slug',
    ];
}
