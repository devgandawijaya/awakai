<?php

namespace App\Modules\Analytics\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Auth\Models\User;
use App\Modules\Brand\Models\Brand;
use App\Modules\Company\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsReport extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'analytics_reports';

    protected $fillable = [
        'company_id',
        'brand_id',
        'user_id',
        'title',
        'report_type',
        'export_format',
        'date_start',
        'date_end',
        'status',
        'file_url',
        'file_path',
        'summary_metrics',
    ];

    protected $casts = [
        'date_start' => 'date',
        'date_end' => 'date',
        'summary_metrics' => 'array',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
