<?php

namespace App\Modules\Brand\Services;

use App\Modules\Brand\Models\Brand;
use App\Modules\Brand\Models\BrandGuideline;
use App\Modules\Company\Models\UsageQuota;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BrandService
{
    /**
     * Dapatkan daftar seluruh brand milik perusahaan aktif.
     */
    public function getBrands(string $companyId)
    {
        return Brand::with('guidelines')->orderBy('created_at', 'desc')->get();
    }

    /**
     * Buat brand baru dengan penegakan kuota paket.
     */
    public function createBrand(string $companyId, array $data): Brand
    {
        return DB::transaction(function () use ($companyId, $data) {
            // 1. Cek Kuota Brand
            $quota = UsageQuota::where('company_id', $companyId)->first();
            // Default free tier max brands = 2, starter = 5
            $maxBrands = 5; 
            if ($quota && $quota->used_brands >= $maxBrands) {
                throw ValidationException::withMessages([
                    'brand' => ["Batas kuota pembuatan brand telah tercapai ({$quota->used_brands}/{$maxBrands}). Silakan upgrade paket Anda."],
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

            // 4. Update pemakaian kuota
            if ($quota) {
                $quota->increment('used_brands');
            }

            return $brand->load('guidelines');
        });
    }

    /**
     * Perbarui data brand dan guidelines.
     */
    public function updateBrand(string $brandId, array $data): Brand
    {
        return DB::transaction(function () use ($brandId, $data) {
            $brand = Brand::findOrFail($brandId);
            $brand->update($data);

            if (isset($data['guidelines'])) {
                BrandGuideline::updateOrCreate(
                    ['brand_id' => $brand->id],
                    [
                        'tone_of_voice' => $data['guidelines']['tone_of_voice'] ?? $brand->brand_voice,
                        'target_audience' => $data['guidelines']['target_audience'] ?? null,
                        'writing_rules' => $data['guidelines']['writing_rules'] ?? null,
                        'prohibited_words' => $data['guidelines']['prohibited_words'] ?? [],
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
            $brand->delete();

            $quota = UsageQuota::where('company_id', $companyId)->first();
            if ($quota && $quota->used_brands > 0) {
                $quota->decrement('used_brands');
            }
        });
    }
}
