<?php

namespace App\Modules\Social\Services;

use App\Modules\Billing\Services\QuotaEnforcementService;
use App\Modules\Social\Adapters\SocialPublisherFactory;
use App\Modules\Social\Models\IntegrationGuide;
use App\Modules\Social\Models\SocialAccount;
use App\Modules\Social\Models\SocialPlatform;
use App\Modules\Social\Models\SocialToken;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Http;

class SocialAccountService
{
    /**
     * Get list of connected social accounts for a brand or company.
     */
    public function getAccounts(string $companyId, ?string $brandId = null)
    {
        $query = SocialAccount::where('company_id', $companyId)
            ->with(['platform', 'token', 'brand']);

        if ($brandId) {
            $query->where('brand_id', $brandId);
        }

        $accounts = $query->orderBy('connected_at', 'desc')->get();

        return $accounts->map(function (SocialAccount $account) {
            $expiresAt = $account->token?->token_expires_at;
            $daysLeft = $expiresAt ? max(0, Carbon::now()->diffInDays($expiresAt, false)) : null;

            return [
                'id' => $account->id,
                'brand_id' => $account->brand_id,
                'brand_name' => $account->brand?->name,
                'platform_id' => $account->platform_id,
                'platform_code' => $account->platform?->code,
                'platform_name' => $account->platform?->name,
                'platform_icon' => $account->platform?->logo_icon,
                'platform_account_id' => $account->platform_account_id,
                'account_name' => $account->account_name,
                'username' => $account->username,
                'profile_picture_url' => $account->profile_picture_url,
                'account_type' => $account->account_type,
                'connection_status' => $account->connection_status,
                'connected_at' => $account->connected_at?->toIso8601String(),
                'token_expires_at' => $expiresAt?->toIso8601String(),
                'expires_in_days' => $daysLeft,
                'is_token_expired' => $account->token ? $account->token->isExpired() : true,
            ];
        });
    }

    /**
     * Connect Telegram Bot manually using Bot Token and Channel/Group Chat ID.
     */
    public function connectTelegramBot(string $companyId, string $brandId, string $botToken, string $chatId, ?string $accountName = null): SocialAccount
    {
        // 1. Verify Bot Token with Telegram getMe API
        $meRes = Http::get("https://api.telegram.org/bot{$botToken}/getMe");
        if (!$meRes->successful() || !$meRes->json('ok')) {
            throw new Exception('Invalid Telegram Bot Token. Could not authenticate with Telegram API.');
        }

        $botData = $meRes->json('result');
        $botUsername = $botData['username'] ?? 'bot';
        $botDisplayName = $accountName ?: ($botData['first_name'] ?? 'Telegram Bot Channel');

        $platform = SocialPlatform::where('code', 'telegram')->firstOrFail();

        // 2. Save SocialAccount
        $account = SocialAccount::updateOrCreate(
            [
                'brand_id' => $brandId,
                'platform_id' => $platform->id,
                'platform_account_id' => $chatId,
            ],
            [
                'company_id' => $companyId,
                'account_name' => $botDisplayName,
                'username' => "@{$botUsername}",
                'account_type' => 'bot',
                'connection_status' => 'connected',
                'connected_at' => Carbon::now(),
            ]
        );

        // 3. Save SocialToken
        $socialToken = SocialToken::firstOrNew(['social_account_id' => $account->id]);
        $socialToken->setAccessToken($botToken);
        $socialToken->token_expires_at = null; // Telegram Bot tokens do not expire
        $socialToken->last_refreshed_at = Carbon::now();
        $socialToken->save();

        if ($account->wasRecentlyCreated) {
            app(QuotaEnforcementService::class)->incrementSocialAccounts($companyId);
        }

        return $account->load(['platform', 'token']);
    }

    /**
     * Run health check on social account connection.
     */
    public function healthCheck(SocialAccount $account): array
    {
        $platformCode = $account->platform?->code;
        if (!$platformCode) {
            return [
                'account_id' => $account->id,
                'connection_status' => 'error',
                'token_valid' => false,
                'message' => 'Platform not associated with account.',
            ];
        }

        $adapter = SocialPublisherFactory::make($platformCode);
        $token = $account->token;

        $isValid = false;
        if ($token && !$token->isExpired()) {
            $isValid = true;
        }

        // If expired or near expiry, try refresh
        if ($token && $token->expiresWithinHours(24)) {
            $refreshed = $adapter->refreshToken($account);
            if ($refreshed) {
                $isValid = true;
            }
        }

        $expiresAt = $account->token?->token_expires_at;
        $daysLeft = $expiresAt ? max(0, Carbon::now()->diffInDays($expiresAt, false)) : null;

        $status = $isValid ? 'connected' : 'expired';
        $account->update(['connection_status' => $status]);

        return [
            'account_id' => $account->id,
            'connection_status' => $status,
            'token_valid' => $isValid,
            'expires_in_days' => $daysLeft,
        ];
    }

    /**
     * Disconnect a social account.
     */
    public function disconnect(SocialAccount $account): bool
    {
        $companyId = $account->company_id;
        $deleted = $account->delete();
        if ($deleted && $companyId) {
            app(QuotaEnforcementService::class)->decrementSocialAccounts($companyId);
        }
        return $deleted;
    }

    /**
     * Get platform integration guides.
     */
    public function getGuides(?string $platformCode = null)
    {
        $query = IntegrationGuide::with('platform');

        if ($platformCode) {
            $query->whereHas('platform', function ($q) use ($platformCode) {
                $q->where('code', $platformCode);
            });
        }

        return $query->get();
    }

    /**
     * Get list of supported active social platforms from database.
     */
    public function getPlatforms()
    {
        return SocialPlatform::where('is_active', true)
            ->orderBy('name', 'asc')
            ->get(['id', 'code', 'name', 'logo_icon', 'is_active']);
    }
}
