<?php

namespace App\Modules\Social\Services;

use App\Modules\Social\Models\IntegrationCredential;
use App\Modules\Social\Models\SocialPlatform;
use Exception;
use Illuminate\Validation\ValidationException;

class SocialOAuthCredentialService
{
    /**
     * Default OAuth scopes suggested per platform inside the in-app configuration UI.
     */
    public const DEFAULT_SCOPES = [
        'instagram' => ['instagram_basic', 'instagram_content_publish', 'pages_show_list', 'pages_read_engagement'],
        'facebook' => ['pages_manage_posts', 'pages_read_engagement', 'pages_show_list'],
        'youtube' => ['https://www.googleapis.com/auth/youtube.upload', 'https://www.googleapis.com/auth/youtube.readonly'],
        'tiktok' => ['video.upload', 'video.publish', 'user.info.basic'],
        'linkedin' => ['w_organization_social', 'r_organization_social', 'w_member_social', 'openid', 'profile'],
        'x' => ['tweet.read', 'tweet.write', 'users.read', 'offline.access'],
        'pinterest' => ['boards:read', 'pins:read', 'pins:write', 'user_accounts:read'],
    ];

    /**
     * List all OAuth platforms and their configuration status for a specific company.
     */
    public function listForCompany(string $companyId): array
    {
        $platforms = SocialPlatform::where('is_active', true)
            ->orderBy('name')
            ->get();

        $companyCredentials = IntegrationCredential::where('company_id', $companyId)
            ->get()
            ->keyBy('platform_id');

        $globalCredentials = IntegrationCredential::whereNull('company_id')
            ->where('is_active', true)
            ->get()
            ->keyBy('platform_id');

        return $platforms
            ->filter(fn (SocialPlatform $platform) => $platform->code !== 'telegram')
            ->values()
            ->map(function (SocialPlatform $platform) use ($companyId, $companyCredentials, $globalCredentials) {
                $companyCred = $companyCredentials->get($platform->id);
                $globalCred = $globalCredentials->get($platform->id);
                $runtime = IntegrationCredential::resolveRuntimeConfig($platform->id, $platform->code, $companyId);
                $defaultCallbackUrl = url("/api/v1/social/oauth/{$platform->code}/callback");

                $source = $runtime['source'] ?? 'none';

                return [
                    'platform_id' => $platform->id,
                    'platform_code' => $platform->code,
                    'platform_name' => $platform->name,
                    'is_configured' => $runtime !== null,
                    'source' => $source,
                    'has_company_credential' => $companyCred !== null,
                    'is_active' => $companyCred ? (bool) $companyCred->is_active : ($globalCred ? (bool) $globalCred->is_active : false),
                    'client_id' => $companyCred?->client_id,
                    'has_client_secret' => $companyCred ? !empty($companyCred->encrypted_client_secret) : false,
                    'client_secret_masked' => $companyCred?->getMaskedClientSecret(),
                    'app_id' => $companyCred?->app_id,
                    'redirect_url' => $companyCred?->redirect_url ?: $defaultCallbackUrl,
                    'default_callback_url' => $defaultCallbackUrl,
                    'default_scopes' => !empty($companyCred?->default_scopes)
                        ? $companyCred->default_scopes
                        : (self::DEFAULT_SCOPES[$platform->code] ?? []),
                    'suggested_scopes' => self::DEFAULT_SCOPES[$platform->code] ?? [],
                    'environment' => $companyCred?->environment ?: 'production',
                    'updated_at' => $companyCred?->updated_at?->toIso8601String(),
                ];
            })
            ->all();
    }

    /**
     * Save or update company-owned OAuth app credentials (AES-256 encrypted client secret).
     */
    public function upsertForCompany(string $companyId, string $platformCode, array $data): array
    {
        if ($platformCode === 'telegram') {
            throw new Exception('Telegram menggunakan Bot Token langsung, bukan OAuth 2.0 App credentials.');
        }

        $platform = SocialPlatform::where('code', $platformCode)->where('is_active', true)->firstOrFail();

        $credential = IntegrationCredential::firstOrNew([
            'company_id' => $companyId,
            'platform_id' => $platform->id,
        ]);

        $incomingSecret = isset($data['client_secret']) ? trim((string) $data['client_secret']) : '';
        if (!$credential->exists && $incomingSecret === '') {
            throw ValidationException::withMessages([
                'client_secret' => ['Client Secret wajib diisi saat pertama kali mengonfigurasi platform ini.'],
            ]);
        }

        if (!$credential->exists && empty($credential->id)) {
            // Handled automatically by HasUuidPrimaryKey boot hook on save.
        }

        $credential->client_id = trim((string) $data['client_id']);
        if ($incomingSecret !== '') {
            $credential->setClientSecret($incomingSecret);
        }
        $credential->app_id = isset($data['app_id']) && trim((string) $data['app_id']) !== ''
            ? trim((string) $data['app_id'])
            : null;
        $credential->redirect_url = isset($data['redirect_url']) && trim((string) $data['redirect_url']) !== ''
            ? trim((string) $data['redirect_url'])
            : url("/api/v1/social/oauth/{$platform->code}/callback");
        $credential->default_scopes = !empty($data['default_scopes'])
            ? array_values(array_filter(array_map('trim', $data['default_scopes'])))
            : (self::DEFAULT_SCOPES[$platform->code] ?? []);
        $credential->environment = $data['environment'] ?? ($credential->environment ?: 'production');
        $credential->is_active = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;
        $credential->save();

        $defaultCallbackUrl = url("/api/v1/social/oauth/{$platform->code}/callback");

        return [
            'platform_id' => $platform->id,
            'platform_code' => $platform->code,
            'platform_name' => $platform->name,
            'is_configured' => $credential->is_active && !empty($credential->client_id) && !empty($credential->encrypted_client_secret),
            'source' => 'company',
            'has_company_credential' => true,
            'is_active' => (bool) $credential->is_active,
            'client_id' => $credential->client_id,
            'has_client_secret' => !empty($credential->encrypted_client_secret),
            'client_secret_masked' => $credential->getMaskedClientSecret(),
            'app_id' => $credential->app_id,
            'redirect_url' => $credential->redirect_url ?: $defaultCallbackUrl,
            'default_callback_url' => $defaultCallbackUrl,
            'default_scopes' => $credential->default_scopes ?? (self::DEFAULT_SCOPES[$platform->code] ?? []),
            'suggested_scopes' => self::DEFAULT_SCOPES[$platform->code] ?? [],
            'environment' => $credential->environment,
            'updated_at' => $credential->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Delete company-specific OAuth app credential for a platform.
     */
    public function deleteForCompany(string $companyId, string $platformCode): void
    {
        $platform = SocialPlatform::where('code', $platformCode)->firstOrFail();

        $deleted = IntegrationCredential::where('company_id', $companyId)
            ->where('platform_id', $platform->id)
            ->delete();

        if ($deleted === 0) {
            throw new Exception("Kredensial OAuth perusahaan untuk platform [{$platformCode}] tidak ditemukan.");
        }
    }
}
