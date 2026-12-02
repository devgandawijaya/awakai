<?php

namespace App\Core\Policies;

use App\Modules\Auth\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\App;

abstract class TenantResourcePolicy
{
    protected function belongsToCurrentTenant(User $user, Model $model): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        $companyId = App::bound('current_company_id') ? App::make('current_company_id') : null;
        if (empty($companyId) || !isset($model->company_id)) {
            return false;
        }

        if ((string) $model->company_id !== (string) $companyId) {
            return false;
        }

        return $user->companies()
            ->where('companies.id', $companyId)
            ->wherePivot('status', 'active')
            ->exists();
    }

    public function view(User $user, Model $model): bool
    {
        return $this->belongsToCurrentTenant($user, $model);
    }

    public function update(User $user, Model $model): bool
    {
        return $this->belongsToCurrentTenant($user, $model);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->belongsToCurrentTenant($user, $model);
    }
}
