<?php

namespace App\Modules\Company\Controllers;

use App\Core\Responses\ApiResponse;
use App\Modules\Company\Services\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\App;

class CompanyController extends Controller
{
    public function __construct(
        protected CompanyService $companyService
    ) {}

    /**
     * Dapatkan detail profil workspace perusahaan yang sedang aktif.
     */
    public function profile(Request $request): JsonResponse
    {
        $companyId = App::make('current_company_id');
        $profile = $this->companyService->getCompanyProfile($companyId);

        return ApiResponse::success(
            data: $profile,
            message: 'Profil perusahaan berhasil dimuat.'
        );
    }

    /**
     * Perbarui pengaturan profil perusahaan aktif.
     */
    public function update(Request $request): JsonResponse
    {
        $companyId = App::make('current_company_id');

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'logo_url' => ['nullable', 'string', 'max:1024'],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'default_language' => ['sometimes', 'string', 'max:10'],
        ]);

        $updated = $this->companyService->updateCompanyProfile($companyId, $validated);

        return ApiResponse::success(
            data: $updated,
            message: 'Profil perusahaan berhasil diperbarui.'
        );
    }

    /**
     * Dapatkan daftar seluruh perusahaan yang dapat diakses oleh user login.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            $companies = \App\Modules\Company\Models\Company::where('status', 'active')
                ->orderBy('created_at', 'asc')
                ->get(['id', 'name', 'slug', 'logo_url', 'timezone']);
        } else {
            $companies = $user->companies()
                ->where('companies.status', 'active')
                ->wherePivot('status', 'active')
                ->get(['companies.id', 'companies.name', 'companies.slug', 'companies.logo_url', 'companies.timezone']);
        }

        return ApiResponse::success(
            data: $companies,
            message: 'Daftar perusahaan berhasil dimuat.'
        );
    }

    /**
     * Dapatkan daftar log aktivitas audit perusahaan.
     */
    public function auditLogs(Request $request): JsonResponse
    {
        $companyId = App::make('current_company_id');
        $logs = $this->companyService->getCompanyAuditLogs($companyId);

        return ApiResponse::success(
            data: $logs,
            message: 'Audit log aktivitas perusahaan berhasil dimuat.'
        );
    }
}
