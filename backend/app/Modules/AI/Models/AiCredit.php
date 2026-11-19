<?php

namespace App\Modules\AI\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Company\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiCredit extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'ai_credits';

    const CREATED_AT = null;
    const UPDATED_AT = 'updated_at';

    protected $fillable = [
        'company_id',
        'credit_balance',
        'total_used_credits',
        'updated_at',
    ];

    protected $casts = [
        'credit_balance' => 'integer',
        'total_used_credits' => 'integer',
        'updated_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
