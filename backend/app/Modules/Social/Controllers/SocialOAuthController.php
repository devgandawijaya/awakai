<?php

namespace App\Modules\Social\Controllers;

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Social\Services\OAuthManagerService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SocialOAuthController extends Controller
{
    public function __construct(
        protected OAuthManagerService $oauthService
    ) {}

    /**
     * Inisiasi OAuth redirect URL.
     * GET /api/v1/social/oauth/{platform}/redirect?brand_id=<uuid>
     */
    public function redirect(Request $request, string $platform): JsonResponse
    {
        $companyId = app('current_company_id');
        if (!$companyId) {
            return ApiResponse::error('Company context missing.', null, 403);
        }

        $request->validate([
            'brand_id' => ['required', 'uuid', \Illuminate\Validation\Rule::exists('brands', 'id')->where('company_id', $companyId)],
            'redirect_uri' => 'nullable|url',
        ]);

        try {
            $authUrl = $this->oauthService->getAuthorizationUrl(
                platformCode: $platform,
                companyId: $companyId,
                brandId: $request->input('brand_id'),
                customRedirectUri: $request->input('redirect_uri')
            );

            return ApiResponse::success([
                'auth_url' => $authUrl,
            ], 'OAuth authorization URL generated successfully.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * OAuth Callback endpoint.
     * GET /api/v1/social/oauth/{platform}/callback?code=...&state=...
     */
    public function callback(Request $request, string $platform): JsonResponse|RedirectResponse
    {
        $request->validate([
            'code' => 'required|string',
            'state' => 'required|string',
        ]);

        try {
            $account = $this->oauthService->handleCallback(
                platformCode: $platform,
                code: $request->input('code'),
                state: $request->input('state')
            );

            if ($request->wantsJson()) {
                return ApiResponse::success($account, 'Social account successfully connected.', 200);
            }

            // Redirect back to frontend dashboard with platform code
            $frontendUrl = rtrim(config('app.frontend_url', 'http://localhost:3000'), '/');
            return redirect("{$frontendUrl}/dashboard?tab=social&connected=" . urlencode($platform));
        } catch (Exception $e) {
            if ($request->wantsJson()) {
                return ApiResponse::error($e->getMessage(), null, 400);
            }

            $frontendUrl = rtrim(config('app.frontend_url', 'http://localhost:3000'), '/');
            return redirect("{$frontendUrl}/dashboard?tab=social&error=" . urlencode($e->getMessage()));
        }
    }
}
