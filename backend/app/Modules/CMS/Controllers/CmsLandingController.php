<?php

namespace App\Modules\CMS\Controllers;

use App\Core\Responses\ApiResponse;
use App\Modules\CMS\Models\BlogPost;
use App\Modules\CMS\Services\CmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

    /**
     * Daftar postingan blog & tips media sosial publik.
     */
    public function blogs(): JsonResponse
    {
        $blogs = BlogPost::where('is_published', true)
            ->orderBy('published_at', 'desc')
            ->limit(10)
            ->get();

        return ApiResponse::success($blogs, 'Daftar artikel blog berhasil dimuat.');
    }

    /**
     * Kirim formulir kontak publik (inquiry tim sales/support).
     */
    public function submitContact(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:128',
            'email' => 'required|email|max:255',
            'company' => 'nullable|string|max:128',
            'message' => 'required|string|max:2000',
        ]);

        // Log inquiry terstruktur agar tercatat pada sistem monitoring backend
        \Illuminate\Support\Facades\Log::info('CMS Contact Inquiry received', [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'company' => $validated['company'] ?? null,
            'message' => $validated['message'],
            'ip' => $request->ip(),
        ]);

        return ApiResponse::success([
            'received' => true,
            'name' => $validated['name'],
            'email' => $validated['email'],
        ], 'Pesan Anda telah diterima. Tim AwakAi akan segera menghubungi Anda dalam 1x24 jam.');
    }
}
