<?php

namespace App\Modules\Billing\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Company\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'invoices';

    protected $fillable = [
        'company_id',
        'subscription_id',
        'invoice_number',
        'subtotal',
        'tax_amount',
        'total_amount',
        'currency',
        'status',
        'billing_name',
        'billing_email',
        'due_date',
        'paid_at',
        'pdf_path',
        'pdf_url',
        'items',
    ];

    protected $casts = [
        'subtotal' => 'float',
        'tax_amount' => 'float',
        'total_amount' => 'float',
        'due_date' => 'date',
        'paid_at' => 'datetime',
        'items' => 'array',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'subscription_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'invoice_id');
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid' && !empty($this->paid_at);
    }
}
