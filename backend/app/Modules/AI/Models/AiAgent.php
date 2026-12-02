<?php

namespace App\Modules\AI\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Brand\Models\Brand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiAgent extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'ai_agents';

    protected $fillable = [
        'company_id',
        'brand_id',
        'company_ai_provider_id',
        'name',
        'role_type',
        'model_code',
        'system_instructions',
        'prompt_template',
        'language',
        'brand_voice',
        'responsibilities',
        'output_format',
        'temperature',
        'is_active',
    ];

    protected $casts = [
        'responsibilities' => 'array',
        'temperature' => 'float',
        'is_active' => 'boolean',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(CompanyAiProvider::class, 'company_ai_provider_id');
    }
}
