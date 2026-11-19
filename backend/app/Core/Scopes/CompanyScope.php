<?php

namespace App\Core\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\App;

class CompanyScope implements Scope
{
    /**
     * Terapkan scope untuk memfilter record hanya untuk company yang aktif.
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (App::bound('current_company_id')) {
            $companyId = App::make('current_company_id');
            if (!empty($companyId)) {
                $builder->where($model->getTable() . '.company_id', '=', $companyId);
            }
        }
    }
}
