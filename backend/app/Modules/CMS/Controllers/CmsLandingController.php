<?php

namespace App\Modules\CMS\Controllers;

use App\Core\Responses\ApiResponse;
use App\Modules\CMS\Services\CmsService;
use Illuminate\Http\JsonResponse;

class CmsLandingController
{
    public function __construct(
        protected CmsService $cmsService
    ) {}

    /**
     * Endpoint publik data CMS dinamis untuk Landing Page & Pricing.
     */
    public function index(): JsonResponse
    {
        $data = $this->cmsService->getLandingPageData();

        return ApiResponse::success($data, 'Data konten landing page CMS berhasil dimuat.');
    }
}
