<?php

namespace App\Modules\Admin\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

class FeatureFlag extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'feature_flags';

    protected $fillable = [
        'name',
        'description',
        'is_globally_enabled',
        'enabled_company_ids',
    ];

    protected $casts = [
        'is_globally_enabled' => 'boolean',
        'enabled_company_ids' => 'array',
    ];

    public function isEnabledForCompany(?string $companyId): bool
    {
        if ($this->is_globally_enabled) {
            return true;
        }

        if ($companyId && is_array($this->enabled_company_ids)) {
            return in_array($companyId, $this->enabled_company_ids, true);
        }

        return false;
    }
}
