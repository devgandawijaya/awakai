<?php

namespace App\Modules\Brand\Services;

use App\Modules\Billing\Services\QuotaEnforcementService;
use App\Modules\Brand\Models\Brand;
use App\Modules\Brand\Models\BrandGuideline;
use App\Modules\Company\Models\UsageQuota;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BrandService
{
    public function __construct(
        protected QuotaEnforcementService $quotaService
    ) {}

    /**
     * Dapatkan daftar seluruh brand milik perusahaan aktif (mendukung pencarian nama/slug/voice).
     */
    public function getBrands(string $companyId, ?string $search = null)
    {
        $query = Brand::where('company_id', $companyId)
            ->with('guidelines')
            ->orderBy('created_at', 'desc');

        if (!empty(trim((string) $search))) {
            $term = '%' . mb_strtolower(trim((string) $search)) . '%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(slug) LIKE ?', [$term])
                    ->orWhereRaw("LOWER(COALESCE(brand_voice, '')) LIKE ?", [$term]);
            });
        }

        return $query->get();
    }

    /**
     * Buat brand baru dengan penegakan kuota paket aktif.
     */
    public function createBrand(string $companyId, array $data): Brand
    {
        return DB::transaction(function () use ($companyId, $data) {
            // 1. Cek Kuota Brand berdasarkan paket langganan aktif
            if (!$this->quotaService->canCreateBrand($companyId)) {
                $plan = $this->quotaService->getActivePlan($companyId);
                $usage = $this->quotaService->getUsage($companyId);
                throw ValidationException::withMessages([
                    'brand' => ["Batas kuota pembuatan brand telah tercapai ({$usage->used_brands}/{$plan->max_brands}). Silakan upgrade paket Anda."],
                ]);
            }

            // 2. Buat Brand
            $slug = Str::slug($data['name']);
            $counter = 1;
            while (Brand::where('company_id', $companyId)->where('slug', $slug)->exists()) {
                $slug = Str::slug($data['name']) . '-' . $counter++;
            }

            $brand = Brand::create([
                'company_id' => $companyId,
                'name' => $data['name'],
                'slug' => $slug,
                'logo_url' => $data['logo_url'] ?? null,
                'brand_colors' => $data['brand_colors'] ?? [],
                'brand_voice' => $data['brand_voice'] ?? null,
                'default_hashtags' => $data['default_hashtags'] ?? [],
            ]);

            // 3. Buat Brand Guidelines jika disertakan
            if (!empty($data['guidelines'])) {
                BrandGuideline::create([
                    'brand_id' => $brand->id,
                    'tone_of_voice' => $data['guidelines']['tone_of_voice'] ?? $brand->brand_voice,
                    'target_audience' => $data['guidelines']['target_audience'] ?? null,
                    'writing_rules' => $data['guidelines']['writing_rules'] ?? null,
                    'prohibited_words' => $data['guidelines']['prohibited_words'] ?? [],
                ]);
            }

            // 4. Update pemakaian kuota + trigger threshold alert jika >= 80%
            $this->quotaService->incrementBrands($companyId);

            \App\Modules\Company\Services\CompanyService::recordAudit(
                companyId: $companyId,
                actorUserId: auth()->id(),
                action: 'brand.created',
                targetEntity: 'brand',
                targetId: $brand->id,
                newValues: ['name' => $brand->name, 'slug' => $brand->slug]
            );

            return $brand->load('guidelines');
        });
    }

    /**
     * Perbarui data brand dan guidelines.
     */
    public function updateBrand(string $brandId, array $data, ?string $companyId = null): Brand
    {
        return DB::transaction(function () use ($brandId, $data, $companyId) {
            $query = Brand::query();
            if ($companyId) {
                $query->where('company_id', $companyId);
            }
            $brand = $query->findOrFail($brandId);
            $brandData = collect($data)->except(['guidelines', 'company_id', 'slug'])->toArray();

            if (!empty($brandData['name']) && $brandData['name'] !== $brand->name) {
                $baseSlug = Str::slug($brandData['name']);
                $slug = $baseSlug;
                $counter = 1;
                while (
                    Brand::where('company_id', $brand->company_id)
                        ->where('slug', $slug)
                        ->where('id', '!=', $brand->id)
                        ->exists()
                ) {
                    $slug = $baseSlug . '-' . $counter++;
                }
                $brandData['slug'] = $slug;
            }

            $brand->update($brandData);

            if (isset($data['guidelines'])) {
                BrandGuideline::updateOrCreate(
                    ['brand_id' => $brand->id],
                    [
                        'tone_of_voice' => $data['guidelines']['tone_of_voice'] ?? $brand->brand_voice,
                        'target_audience' => $data['guidelines']['target_audience'] ?? null,
                        'writing_rules' => $data['guidelines']['writing_rules'] ?? null,
                        'prohibited_words' => $data['guidelines']['prohibited_words'] ?? [],
                        'updated_at' => now(),
                    ]
                );
            }

            return $brand->load('guidelines');
        });
    }

    /**
     * Hapus brand dan sesuaikan kuota.
     */
    public function deleteBrand(string $brandId, string $companyId): void
    {
        DB::transaction(function () use ($brandId, $companyId) {
            $brand = Brand::where('company_id', $companyId)->findOrFail($brandId);
            $cascadedAccounts = \App\Modules\Social\Models\SocialAccount::where('brand_id', $brand->id)->count();
            $brand->delete();

            $this->quotaService->decrementBrands($companyId);
            for ($i = 0; $i < $cascadedAccounts; $i++) {
                $this->quotaService->decrementSocialAccounts($companyId);
            }
            \App\Modules\Company\Services\CompanyService::recordAudit(
                companyId: $companyId,
                actorUserId: auth()->id(),
                action: 'brand.deleted',
                targetEntity: 'brand',
                targetId: $brandId,
                oldValues: ['name' => $brand->name]
            );
        });
    }
}
