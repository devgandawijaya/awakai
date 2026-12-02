<?php

namespace App\Modules\Social\Controllers;

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Social\Requests\UpsertOAuthCredentialRequest;
use App\Modules\Social\Services\SocialOAuthCredentialService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class SocialOAuthCredentialController extends Controller
{
    public function __construct(
        protected SocialOAuthCredentialService $credentialService
    ) {}

    /**
     * List OAuth App credentials status per platform for the active company.
     * GET /api/v1/social/oauth-credentials
     */
    public function index(): JsonResponse
    {
        $companyId = app('current_company_id');
        $items = $this->credentialService->listForCompany($companyId);

        return ApiResponse::success($items, 'Konfigurasi OAuth platform sosial berhasil dimuat.');
    }

    /**
     * Save or update company-owned OAuth App credentials for a social platform.
     * PUT /api/v1/social/oauth-credentials/{platform}
     */
    public function upsert(UpsertOAuthCredentialRequest $request, string $platform): JsonResponse
    {
        $companyId = app('current_company_id');

        try {
            $item = $this->credentialService->upsertForCompany($companyId, $platform, $request->validated());

            return ApiResponse::success($item, "Kredensial OAuth [{$platform}] perusahaan berhasil disimpan.");
        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Delete company-owned OAuth App credentials for a social platform.
     * DELETE /api/v1/social/oauth-credentials/{platform}
     */
    public function destroy(string $platform): JsonResponse
    {
        $companyId = app('current_company_id');

        try {
            $this->credentialService->deleteForCompany($companyId, $platform);

            return ApiResponse::success(null, "Kredensial OAuth perusahaan untuk [{$platform}] berhasil dihapus.");
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 404);
        }
    }
}
