<?php

namespace App\Modules\AI\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

class AiPrompt extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'ai_prompts';

    const CREATED_AT = null;
    const UPDATED_AT = 'updated_at';

    protected $fillable = [
        'feature_key',
        'title',
        'system_prompt_template',
        'user_prompt_template',
        'updated_at',
    ];

    protected $casts = [
        'updated_at' => 'datetime',
    ];
}
