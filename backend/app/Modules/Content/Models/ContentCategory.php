<?php

namespace App\Modules\Content\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

class ContentCategory extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'content_categories';

    protected $fillable = [
        'company_id',
        'name',
        'slug',
    ];
}
