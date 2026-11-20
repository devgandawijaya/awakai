<?php

namespace App\Modules\Admin\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'system_settings';

    protected $fillable = [
        'key',
        'value',
        'description',
    ];

    protected $casts = [
        'value' => 'array',
    ];
}
