<?php

namespace App\Modules\Social\Controllers;

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Social\Adapters\PinterestAdapter;
use App\Modules\Social\Models\SocialAccount;
use App\Modules\Social\Requests\ConnectTelegramRequest;
use App\Modules\Social\Services\SocialAccountService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SocialAccountController extends Controller
{
    public function __construct(
        protected SocialAccountService $accountService
    ) {}

    /**
     * List all connected social accounts for the tenant/brand.
     * GET /api/v1/social/accounts
     */
    public function index(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $brandId = $request->query('brand_id');

        $accounts = $this->accountService->getAccounts($companyId, $brandId);

        return ApiResponse::success($accounts, 'Social accounts retrieved successfully.');
    }

    /**
     * Connect Telegram Bot account.
     * POST /api/v1/social/accounts/telegram
     */
    public function connectTelegram(ConnectTelegramRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');

        try {
            $account = $this->accountService->connectTelegramBot(
                companyId: $companyId,
                brandId: $request->input('brand_id'),
                botToken: $request->input('bot_token'),
                chatId: $request->input('chat_id'),
                accountName: $request->input('account_name')
            );

            return ApiResponse::success($account, 'Telegram Bot connected successfully.', 201);
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Run health check on social account connection.
     * POST /api/v1/social/accounts/{id}/health-check
     */
    public function healthCheck(string $id): JsonResponse
    {
        $account = SocialAccount::findOrFail($id);
        $this->authorize('view', $account);
        $result = $this->accountService->healthCheck($account);

        return ApiResponse::success($result, 'Account connection health check completed.');
    }

    /**
     * List Pinterest boards for a connected Pinterest account.
     * GET /api/v1/social/accounts/{id}/boards
     */
    public function boards(string $id): JsonResponse
    {
        $account = SocialAccount::with('platform')->findOrFail($id);
        $this->authorize('view', $account);

        if (strtolower($account->platform?->code ?? '') !== 'pinterest') {
            return ApiResponse::success([], 'Platform tidak menggunakan board.');
        }

        $boards = (new PinterestAdapter())->listBoards($account);
        return ApiResponse::success($boards, 'Daftar board Pinterest berhasil dimuat.');
    }

    /**
     * Disconnect a social account.
     * DELETE /api/v1/social/accounts/{id}
     */
    public function destroy(string $id): JsonResponse
    {
        $account = SocialAccount::findOrFail($id);
        $this->authorize('delete', $account);
        $this->accountService->disconnect($account);

        return ApiResponse::success(null, 'Social account disconnected successfully.');
    }

    /**
     * Get platform integration guides.
     * GET /api/v1/social/guides
     */
    public function guides(Request $request): JsonResponse
    {
        $platformCode = $request->query('platform');
        $guides = $this->accountService->getGuides($platformCode);

        return ApiResponse::success($guides, 'Platform guides retrieved successfully.');
    }

    /**
     * Get active social platforms from database.
     * GET /api/v1/social/platforms
     */
    public function platforms(): JsonResponse
    {
        $platforms = $this->accountService->getPlatforms();

        return ApiResponse::success($platforms, 'Social platforms retrieved successfully.');
    }
}
