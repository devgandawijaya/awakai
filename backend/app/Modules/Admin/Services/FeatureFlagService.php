<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Models\FeatureFlag;
use Illuminate\Database\Eloquent\Collection;

class FeatureFlagService
{
    /**
     * Mendapatkan seluruh daftar feature flags.
     */
    public function getAllFlags(): Collection
    {
        return FeatureFlag::orderBy('name', 'asc')->get();
    }

    /**
     * Mengubah status toggle atau whitelist tenant untuk feature flag tertentu.
     */
    public function toggleFlag(string $name, bool $isGloballyEnabled, ?array $enabledCompanyIds = null): FeatureFlag
    {
        $flag = FeatureFlag::firstOrCreate(
            ['name' => $name],
            ['description' => "Feature toggle for [{$name}]"]
        );

        $flag->update(array_filter([
            'is_globally_enabled' => $isGloballyEnabled,
            'enabled_company_ids' => !is_null($enabledCompanyIds) ? array_values(array_unique($enabledCompanyIds)) : $flag->enabled_company_ids,
        ], fn($v) => !is_null($v)));

        return $flag;
    }

    /**
     * Evaluasi apakah suatu fitur aktif untuk perusahaan / secara global.
     */
    public function isFeatureEnabled(string $name, ?string $companyId = null): bool
    {
        $flag = FeatureFlag::where('name', $name)->first();

        if (!$flag) {
            return false;
        }

        return $flag->isEnabledForCompany($companyId);
    }
}
