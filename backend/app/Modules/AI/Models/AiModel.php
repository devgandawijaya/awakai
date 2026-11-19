<?php

namespace App\Modules\AI\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiModel extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'ai_models';

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    protected $fillable = [
        'provider_id',
        'model_code',
        'display_name',
        'token_credit_ratio',
        'is_active',
        'created_at',
    ];

    protected $casts = [
        'token_credit_ratio' => 'integer',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
    ];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'provider_id');
    }
}
