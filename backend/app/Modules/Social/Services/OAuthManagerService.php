<?php

namespace App\Modules\Social\Services;

use App\Modules\Billing\Services\QuotaEnforcementService;
use App\Modules\Social\Models\IntegrationCredential;
use App\Modules\Social\Models\SocialAccount;
use App\Modules\Social\Models\SocialPlatform;
use App\Modules\Social\Models\SocialToken;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OAuthManagerService
{
    /**
     * Generate OAuth authorization URL with encrypted state.
     */
    public function getAuthorizationUrl(string $platformCode, string $companyId, string $brandId, ?string $customRedirectUri = null): string
    {
        if ($platformCode === 'telegram') {
            throw new Exception('Telegram does not use OAuth redirect flow. Use Bot Token connection endpoint.');
        }

        $platform = SocialPlatform::where('code', $platformCode)->firstOrFail();
        $config = IntegrationCredential::resolveRuntimeConfig($platform->id, $platformCode, $companyId);

        if (!$config) {
            throw new Exception("Kredensial OAuth untuk {$platform->name} belum dikonfigurasi. Silakan atur Client ID dan Client Secret pada halaman Integrasi Media Sosial.");
        }

        $clientId = $config['client_id'];
        $redirectUri = $customRedirectUri ?? $config['redirect_url'];
        $defaultScopes = !empty($config['default_scopes']) ? $config['default_scopes'] : null;

        $statePayload = json_encode([
            'company_id' => $companyId,
            'brand_id' => $brandId,
            'platform_code' => $platformCode,
            'redirect_uri' => $redirectUri,
            'timestamp' => now()->timestamp,
        ]);
        $state = urlencode(Crypt::encryptString($statePayload));

        return match ($platformCode) {
            'instagram' => $this->getInstagramAuthUrl($clientId, $redirectUri, $state, $defaultScopes),
            'facebook' => $this->getFacebookAuthUrl($clientId, $redirectUri, $state, $defaultScopes),
            'youtube' => $this->getYouTubeAuthUrl($clientId, $redirectUri, $state, $defaultScopes),
            'tiktok' => $this->getTikTokAuthUrl($clientId, $redirectUri, $state, $defaultScopes),
            'linkedin' => $this->getLinkedInAuthUrl($clientId, $redirectUri, $state, $defaultScopes),
            'x' => $this->getXAuthUrl($clientId, $redirectUri, $state, $defaultScopes),
            'pinterest' => $this->getPinterestAuthUrl($clientId, $redirectUri, $state, $defaultScopes),
            default => throw new Exception("Unsupported platform for OAuth: [{$platformCode}]"),
        };
    }

    protected function getInstagramAuthUrl(string $clientId, string $redirectUri, string $state, ?array $scopes): string
    {
        $scopeStr = implode(',', $scopes ?: ['instagram_basic', 'instagram_content_publish', 'pages_show_list', 'pages_read_engagement']);
        return "https://www.facebook.com/v19.0/dialog/oauth?client_id={$clientId}&redirect_uri=" . urlencode($redirectUri) . "&scope={$scopeStr}&state={$state}&response_type=code";
    }

    protected function getFacebookAuthUrl(string $clientId, string $redirectUri, string $state, ?array $scopes): string
    {
        $scopeStr = implode(',', $scopes ?: ['pages_manage_posts', 'pages_read_engagement', 'pages_show_list']);
        return "https://www.facebook.com/v19.0/dialog/oauth?client_id={$clientId}&redirect_uri=" . urlencode($redirectUri) . "&scope={$scopeStr}&state={$state}&response_type=code";
    }

    protected function getYouTubeAuthUrl(string $clientId, string $redirectUri, string $state, ?array $scopes): string
    {
        $scopeStr = implode(' ', $scopes ?: ['https://www.googleapis.com/auth/youtube.upload', 'https://www.googleapis.com/auth/youtube.readonly']);
        return "https://accounts.google.com/o/oauth2/v2/auth?client_id={$clientId}&redirect_uri=" . urlencode($redirectUri) . "&response_type=code&scope=" . urlencode($scopeStr) . "&access_type=offline&prompt=consent&state={$state}";
    }

    protected function getTikTokAuthUrl(string $clientId, string $redirectUri, string $state, ?array $scopes): string
    {
        $scopeStr = implode(',', $scopes ?: ['video.upload', 'video.publish', 'user.info.basic']);
        return "https://www.tiktok.com/v2/auth/authorize/?client_key={$clientId}&scope=" . urlencode($scopeStr) . "&response_type=code&redirect_uri=" . urlencode($redirectUri) . "&state={$state}";
    }

    protected function getLinkedInAuthUrl(string $clientId, string $redirectUri, string $state, ?array $scopes): string
    {
        $scopeStr = implode(' ', $scopes ?: ['w_organization_social', 'r_organization_social', 'w_member_social', 'openid', 'profile']);
        return "https://www.linkedin.com/oauth/v2/authorization?response_type=code&client_id={$clientId}&redirect_uri=" . urlencode($redirectUri) . "&state={$state}&scope=" . urlencode($scopeStr);
    }

    protected function getXAuthUrl(string $clientId, string $redirectUri, string $state, ?array $scopes): string
    {
        $scopeStr = implode(' ', $scopes ?: ['tweet.read', 'tweet.write', 'users.read', 'offline.access']);
        return "https://twitter.com/i/oauth2/authorize?response_type=code&client_id={$clientId}&redirect_uri=" . urlencode($redirectUri) . "&scope=" . urlencode($scopeStr) . "&state={$state}&code_challenge=challenge&code_challenge_method=plain";
    }

    protected function getPinterestAuthUrl(string $clientId, string $redirectUri, string $state, ?array $scopes): string
    {
        $scopeStr = implode(',', $scopes ?: ['boards:read', 'pins:read', 'pins:write', 'user_accounts:read']);
        return "https://www.pinterest.com/oauth/?client_id={$clientId}&redirect_uri=" . urlencode($redirectUri) . "&response_type=code&scope=" . urlencode($scopeStr) . "&state={$state}";
    }

    /**
     * Handle OAuth callback: verify state, exchange code, fetch profile, save token and account.
     */
    public function handleCallback(string $platformCode, string $code, string $state, ?string $customRedirectUri = null): SocialAccount
    {
        // 1. Verify state
        try {
            $decrypted = Crypt::decryptString(urldecode($state));
            $stateData = json_decode($decrypted, true);
        } catch (\Exception $e) {
            throw new Exception('Invalid or tampered OAuth state parameter.');
        }

        if (!isset($stateData['company_id'], $stateData['brand_id'])) {
            throw new Exception('Invalid state payload data.');
        }

        // Validate timestamp (within 30 minutes)
        if (isset($stateData['timestamp']) && (now()->timestamp - $stateData['timestamp']) > 1800) {
            throw new Exception('OAuth state has expired. Please initiate connection again.');
        }

        $companyId = $stateData['company_id'];
        $brandId = $stateData['brand_id'];
        $platform = SocialPlatform::where('code', $platformCode)->firstOrFail();
        $config = IntegrationCredential::resolveRuntimeConfig($platform->id, $platformCode, $companyId);

        if (!$config) {
            throw new Exception("Kredensial OAuth untuk {$platform->name} tidak ditemukan atau belum dikonfigurasi.");
        }

        $clientId = $config['client_id'];
        $clientSecret = $config['client_secret'];
        $redirectUri = $customRedirectUri ?? ($stateData['redirect_uri'] ?? $config['redirect_url']);

        // 2. Exchange token according to platform
        $tokenData = match ($platformCode) {
            'instagram' => $this->exchangeMetaToken($clientId, $clientSecret, $redirectUri, $code, true),
            'facebook' => $this->exchangeMetaToken($clientId, $clientSecret, $redirectUri, $code, false),
            'youtube' => $this->exchangeGoogleToken($clientId, $clientSecret, $redirectUri, $code),
            'tiktok' => $this->exchangeTikTokToken($clientId, $clientSecret, $redirectUri, $code),
            'linkedin' => $this->exchangeLinkedInToken($clientId, $clientSecret, $redirectUri, $code),
            'x' => $this->exchangeXToken($clientId, $clientSecret, $redirectUri, $code),
            'pinterest' => $this->exchangePinterestToken($clientId, $clientSecret, $redirectUri, $code),
            default => throw new Exception("Platform {$platformCode} code exchange not supported."),
        };

        $existingAccount = SocialAccount::where([
            'brand_id' => $brandId,
            'platform_id' => $platform->id,
            'platform_account_id' => $tokenData['platform_account_id'],
        ])->first();

        if (!$existingAccount && !app(QuotaEnforcementService::class)->hasQuotaAvailable($companyId, 'social_accounts')) {
            throw new Exception('Kuota akun media sosial telah mencapai batas paket Anda.');
        }

        // 3. Save or update SocialAccount
        $account = SocialAccount::updateOrCreate(
            [
                'brand_id' => $brandId,
                'platform_id' => $platform->id,
                'platform_account_id' => $tokenData['platform_account_id'],
            ],
            [
                'company_id' => $companyId,
                'account_name' => $tokenData['account_name'],
                'username' => $tokenData['username'] ?? null,
                'profile_picture_url' => $tokenData['profile_picture_url'] ?? null,
                'account_type' => $tokenData['account_type'] ?? 'page',
                'connection_status' => 'connected',
                'connected_at' => Carbon::now(),
            ]
        );

        // 4. Save or update SocialToken
        $socialToken = SocialToken::firstOrNew(['social_account_id' => $account->id]);
        $socialToken->setAccessToken($tokenData['access_token']);
        if (!empty($tokenData['refresh_token'])) {
            $socialToken->setRefreshToken($tokenData['refresh_token']);
        }
        $socialToken->token_expires_at = $tokenData['expires_at'] ?? null;
        $socialToken->scopes = $tokenData['scopes'] ?? [];
        $socialToken->last_refreshed_at = Carbon::now();
        $socialToken->save();

        if ($account->wasRecentlyCreated) {
            app(QuotaEnforcementService::class)->incrementSocialAccounts($companyId);
        }

        return $account->load(['platform', 'token']);
    }

    protected function exchangeMetaToken(string $clientId, string $clientSecret, string $redirectUri, string $code, bool $isInstagram): array
    {
        $res = Http::get('https://graph.facebook.com/v19.0/oauth/access_token', [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ]);

        if (!$res->successful()) {
            throw new Exception('Meta OAuth token exchange failed: ' . $res->json('error.message', 'Unknown error'));
        }

        $userToken = $res->json('access_token');

        // Exchange for 60-day long-lived token
        $longLivedRes = Http::get('https://graph.facebook.com/v19.0/oauth/access_token', [
            'grant_type' => 'fb_exchange_token',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'fb_exchange_token' => $userToken,
        ]);

        $longLivedToken = $longLivedRes->successful() ? $longLivedRes->json('access_token') : $userToken;
        $expiresIn = $longLivedRes->successful() ? ($longLivedRes->json('expires_in') ?? 5184000) : 5184000;

        // Fetch user pages and connected accounts
        $accountsRes = Http::get('https://graph.facebook.com/v19.0/me/accounts', [
            'fields' => 'id,name,access_token,instagram_business_account{id,username,name,profile_picture_url}',
            'access_token' => $longLivedToken,
        ]);

        $page = $accountsRes->json('data.0') ?? [];

        if ($isInstagram) {
            $igAccount = $page['instagram_business_account'] ?? null;
            if (empty($igAccount['id'])) {
                throw new Exception('Akun Instagram Business/Creator yang tertaut ke Facebook Page Anda tidak ditemukan.');
            }
            $platformAccountId = $igAccount['id'];
            $accountName = $igAccount['name'] ?? ($igAccount['username'] ?? 'Instagram Business Account');
            $username = $igAccount['username'] ?? null;
            $picture = $igAccount['profile_picture_url'] ?? null;
            $tokenToStore = $page['access_token'] ?? $longLivedToken;

            return [
                'platform_account_id' => $platformAccountId,
                'account_name' => $accountName,
                'username' => $username,
                'profile_picture_url' => $picture,
                'account_type' => 'business',
                'access_token' => $tokenToStore,
                'expires_at' => Carbon::now()->addSeconds($expiresIn),
                'scopes' => ['instagram_basic', 'instagram_content_publish'],
            ];
        }

        if (empty($page['id'])) {
            throw new Exception('Facebook Page yang Anda kelola tidak ditemukan atau izin pages_show_list ditolak.');
        }

        return [
            'platform_account_id' => $page['id'],
            'account_name' => $page['name'] ?? 'Facebook Page',
            'username' => null,
            'profile_picture_url' => null,
            'account_type' => 'page',
            'access_token' => $page['access_token'] ?? $longLivedToken,
            'expires_at' => Carbon::now()->addSeconds($expiresIn),
            'scopes' => ['pages_manage_posts', 'pages_read_engagement'],
        ];
    }

    protected function exchangeGoogleToken(string $clientId, string $clientSecret, string $redirectUri, string $code): array
    {
        $res = Http::post('https://oauth2.googleapis.com/token', [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
            'code' => $code,
            'grant_type' => 'authorization_code',
        ]);

        if (!$res->successful()) {
            throw new Exception('Google OAuth token exchange failed: ' . $res->json('error_description', 'Unknown error'));
        }

        $accessToken = $res->json('access_token');
        $refreshToken = $res->json('refresh_token');
        $expiresIn = $res->json('expires_in') ?? 3600;

        // Fetch channel info
        $channelRes = Http::withHeaders([
            'Authorization' => "Bearer {$accessToken}",
        ])->get('https://www.googleapis.com/youtube/v3/channels', [
            'part' => 'snippet',
            'mine' => 'true',
        ]);

        $channel = $channelRes->json('items.0') ?? [];
        if (empty($channel['id'])) {
            throw new Exception('Channel YouTube tidak ditemukan pada akun Google yang dipilih.');
        }
        $channelId = $channel['id'];
        $title = $channel['snippet']['title'] ?? 'YouTube Channel';
        $customUrl = $channel['snippet']['customUrl'] ?? null;
        $thumbnail = $channel['snippet']['thumbnails']['default']['url'] ?? null;

        return [
            'platform_account_id' => $channelId,
            'account_name' => $title,
            'username' => $customUrl,
            'profile_picture_url' => $thumbnail,
            'account_type' => 'channel',
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_at' => Carbon::now()->addSeconds($expiresIn),
            'scopes' => ['youtube.upload', 'youtube.readonly'],
        ];
    }

    protected function exchangeTikTokToken(string $clientId, string $clientSecret, string $redirectUri, string $code): array
    {
        $res = Http::asForm()->post('https://open.tiktokapis.com/v2/oauth/token/', [
            'client_key' => $clientId,
            'client_secret' => $clientSecret,
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
        ]);

        if (!$res->successful()) {
            throw new Exception('TikTok OAuth token exchange failed: ' . $res->json('error.message', 'Unknown error'));
        }

        $data = $res->json('data') ?? $res->json();
        if (empty($data['access_token']) || empty($data['open_id'])) {
            throw new Exception('Data otorisasi TikTok tidak lengkap dari API.');
        }
        $accessToken = $data['access_token'];
        $refreshToken = $data['refresh_token'] ?? null;
        $openId = $data['open_id'];
        $expiresIn = $data['expires_in'] ?? 86400;

        return [
            'platform_account_id' => $openId,
            'account_name' => $data['display_name'] ?? 'TikTok Account',
            'username' => $data['username'] ?? null,
            'profile_picture_url' => $data['avatar_url'] ?? null,
            'account_type' => 'creator',
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_at' => Carbon::now()->addSeconds($expiresIn),
            'scopes' => ['video.upload', 'video.publish'],
        ];
    }

    protected function exchangeLinkedInToken(string $clientId, string $clientSecret, string $redirectUri, string $code): array
    {
        $res = Http::asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
        ]);

        if (!$res->successful()) {
            throw new Exception('LinkedIn OAuth token exchange failed: ' . $res->json('error_description', 'Unknown error'));
        }

        $accessToken = $res->json('access_token');
        $refreshToken = $res->json('refresh_token');
        $expiresIn = $res->json('expires_in') ?? 5184000;

        // Fetch User Info
        $userRes = Http::withHeaders([
            'Authorization' => "Bearer {$accessToken}",
        ])->get('https://api.linkedin.com/v2/userinfo');

        $user = $userRes->json() ?? [];
        if (empty($user['sub'])) {
            throw new Exception('Profil LinkedIn tidak dapat diambil dari API.');
        }
        $sub = $user['sub'];
        $name = $user['name'] ?? 'LinkedIn Member';
        $picture = $user['picture'] ?? null;

        return [
            'platform_account_id' => $sub,
            'account_name' => $name,
            'username' => $sub,
            'profile_picture_url' => $picture,
            'account_type' => 'page',
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_at' => Carbon::now()->addSeconds($expiresIn),
            'scopes' => ['w_organization_social', 'r_organization_social'],
        ];
    }

    protected function exchangeXToken(string $clientId, string $clientSecret, string $redirectUri, string $code): array
    {
        $res = Http::asForm()
            ->withBasicAuth($clientId, $clientSecret)
            ->post('https://api.twitter.com/2/oauth2/token', [
                'code' => $code,
                'grant_type' => 'authorization_code',
                'client_id' => $clientId,
                'redirect_uri' => $redirectUri,
                'code_verifier' => 'challenge',
            ]);

        if (!$res->successful()) {
            throw new Exception('X OAuth token exchange failed: ' . $res->json('error_description', 'Unknown error'));
        }

        $accessToken = $res->json('access_token');
        $refreshToken = $res->json('refresh_token');
        $expiresIn = $res->json('expires_in') ?? 7200;

        $meRes = Http::withToken($accessToken)->get('https://api.twitter.com/2/users/me', [
            'user.fields' => 'profile_image_url,username,name',
        ]);
        $user = $meRes->json('data') ?? [];
        if (empty($user['id'])) {
            throw new Exception('Profil X tidak dapat diambil dari API.');
        }

        return [
            'platform_account_id' => $user['id'],
            'account_name' => $user['name'] ?? ($user['username'] ?? 'X Account'),
            'username' => $user['username'] ?? null,
            'profile_picture_url' => $user['profile_image_url'] ?? null,
            'account_type' => 'profile',
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_at' => Carbon::now()->addSeconds($expiresIn),
            'scopes' => ['tweet.read', 'tweet.write', 'offline.access'],
        ];
    }

    protected function exchangePinterestToken(string $clientId, string $clientSecret, string $redirectUri, string $code): array
    {
        $res = Http::asForm()
            ->withBasicAuth($clientId, $clientSecret)
            ->post('https://api.pinterest.com/v5/oauth/token', [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
            ]);

        if (!$res->successful()) {
            throw new Exception('Pinterest OAuth token exchange failed: ' . $res->json('message', 'Unknown error'));
        }

        $accessToken = $res->json('access_token');
        $refreshToken = $res->json('refresh_token');
        $expiresIn = $res->json('expires_in') ?? 2592000;

        $meRes = Http::withToken($accessToken)->get('https://api.pinterest.com/v5/user_account');
        $user = $meRes->json() ?? [];
        $username = $user['username'] ?? 'pinterest_user';

        return [
            'platform_account_id' => $user['id'] ?? $username,
            'account_name' => $user['business_name'] ?? $username,
            'username' => $username,
            'profile_picture_url' => $user['profile_image'] ?? null,
            'account_type' => 'business',
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_at' => Carbon::now()->addSeconds($expiresIn),
            'scopes' => ['boards:read', 'pins:read', 'pins:write'],
        ];
    }
}
