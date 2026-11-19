<?php

namespace App\Core\Traits;

use App\Core\Scopes\CompanyScope;
use App\Modules\Company\Models\Company;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\App;

trait BelongsToCompany
{
    /**
     * Boot the BelongsToCompany trait for a model.
     */
    protected static function bootBelongsToCompany(): void
    {
        // Pasang Global Scope untuk isolasi data otomatis
        static::addGlobalScope(new CompanyScope());

        // Otomatis isi company_id saat membuat data baru jika belum ditentukan
        static::creating(function ($model) {
            if (empty($model->company_id) && App::bound('current_company_id')) {
                $model->company_id = App::make('current_company_id');
            }
        });
    }

    /**
     * Relasi ke entitas perusahaan pemilik.
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
