<?php

namespace App\Core\Middleware;

use App\Modules\Billing\Services\QuotaEnforcementService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckTenantQuota
{
    public function __construct(
        protected QuotaEnforcementService $quotaService
    ) {}

    /**
     * Memvalidasi kepatuhan kuota fitur paket langganan sebelum mengizinkan aksi.
     */
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $companyId = app()->bound('current_company_id') ? app('current_company_id') : null;

        if (!$companyId) {
            return response()->json([
                'success' => false,
                'message' => 'Konteks workspace perusahaan tidak valid.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $uploadBytes = $request->file('file')?->getSize() ?? 0;

        $isAllowed = match ($feature) {
            'brands' => $this->quotaService->canCreateBrand($companyId),
            'social_accounts' => $this->quotaService->canConnectSocialAccount($companyId),
            'posts' => $this->quotaService->canPublishPost($companyId),
            'members' => $this->quotaService->canAddTeamMember($companyId),
            'storage' => $this->quotaService->canUseStorage($companyId, (int) $uploadBytes),
            default => true,
        };

        if (!$isAllowed) {
            return response()->json([
                'success' => false,
                'message' => "Batas kuota [{$feature}] untuk paket langganan Anda telah tercapai. Tingkatkan paket langganan Anda untuk menambah kapasitas.",
                'error_code' => 'QUOTA_EXCEEDED',
                'feature' => $feature,
                'upgrade_url' => '/billing',
            ], Response::HTTP_PAYMENT_REQUIRED);
        }

        return $next($request);
    }
}
