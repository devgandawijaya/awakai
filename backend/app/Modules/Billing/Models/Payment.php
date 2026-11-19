<?php

namespace App\Modules\Billing\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Company\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'payments';

    protected $fillable = [
        'invoice_id',
        'company_id',
        'gateway_name',
        'payment_method',
        'external_transaction_id',
        'amount',
        'status',
        'raw_gateway_response',
        'completed_at',
    ];

    protected $casts = [
        'amount' => 'float',
        'raw_gateway_response' => 'array',
        'completed_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function isSettled(): bool
    {
        return in_array($this->status, ['settlement', 'success', 'paid']);
    }
}
