<?php

namespace App\Modules\Social\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Company\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class IntegrationCredential extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'integration_credentials';

    const UPDATED_AT = 'updated_at';
    const CREATED_AT = null;

    protected $fillable = [
        'company_id',
        'platform_id',
        'client_id',
        'encrypted_client_secret',
        'app_id',
        'default_scopes',
        'redirect_url',
        'environment',
        'is_active',
    ];

    protected $hidden = [
        'encrypted_client_secret',
    ];

    protected $casts = [
        'default_scopes' => 'array',
        'is_active' => 'boolean',
        'updated_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function platform(): BelongsTo
    {
        return $this->belongsTo(SocialPlatform::class, 'platform_id');
    }

    public function setClientSecret(?string $secret): self
    {
        $this->encrypted_client_secret = $secret ? Crypt::encryptString($secret) : null;
        return $this;
    }

    public function getClientSecret(): ?string
    {
        if (empty($this->encrypted_client_secret)) {
            return null;
        }

        try {
            return Crypt::decryptString($this->encrypted_client_secret);
        } catch (\Exception $e) {
            return null;
        }
    }

    public function getMaskedClientSecret(): ?string
    {
        $plain = $this->getClientSecret();
        if (empty($plain)) {
            return null;
        }

        $len = strlen($plain);
        if ($len <= 6) {
            return str_repeat('•', $len);
        }

        return substr($plain, 0, 3) . str_repeat('•', min(12, $len - 6)) . substr($plain, -3);
    }

    /**
     * Resolve credential with priority: Company-owned app -> Global platform fallback.
     */
    public static function resolveFor(string $platformId, ?string $companyId = null): ?self
    {
        if ($companyId) {
            $companyCred = static::where('platform_id', $platformId)
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->first();

            if ($companyCred && !empty($companyCred->client_id)) {
                return $companyCred;
            }
        }

        return static::where('platform_id', $platformId)
            ->whereNull('company_id')
            ->where('is_active', true)
            ->first();
    }

    /**
     * Resolve effective runtime OAuth configuration:
     * 1) Company DB credential (configured via in-app UI)
     * 2) Global DB credential (Super Admin fallback)
     * 3) Environment / config/services.php fallback
     *
     * @return array{
     *   source: string,
     *   client_id: string,
     *   client_secret: string,
     *   app_id: ?string,
     *   redirect_url: string,
     *   default_scopes: array<int, string>,
     *   environment: string
     * }|null
     */
    public static function resolveRuntimeConfig(string $platformId, string $platformCode, ?string $companyId = null): ?array
    {
        if ($companyId) {
            $companyCred = static::where('platform_id', $platformId)
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->first();

            $companySecret = $companyCred?->getClientSecret();
            if ($companyCred && !empty($companyCred->client_id) && !empty($companySecret)) {
                return [
                    'source' => 'company',
                    'client_id' => $companyCred->client_id,
                    'client_secret' => $companySecret,
                    'app_id' => $companyCred->app_id,
                    'redirect_url' => $companyCred->redirect_url ?: url("/api/v1/social/oauth/{$platformCode}/callback"),
                    'default_scopes' => $companyCred->default_scopes ?? [],
                    'environment' => $companyCred->environment ?: 'production',
                ];
            }
        }

        $globalCred = static::where('platform_id', $platformId)
            ->whereNull('company_id')
            ->where('is_active', true)
            ->first();

        $globalSecret = $globalCred?->getClientSecret();
        if ($globalCred && !empty($globalCred->client_id) && !empty($globalSecret)) {
            return [
                'source' => 'global',
                'client_id' => $globalCred->client_id,
                'client_secret' => $globalSecret,
                'app_id' => $globalCred->app_id,
                'redirect_url' => $globalCred->redirect_url ?: url("/api/v1/social/oauth/{$platformCode}/callback"),
                'default_scopes' => $globalCred->default_scopes ?? [],
                'environment' => $globalCred->environment ?: 'production',
            ];
        }

        $envKeys = match ($platformCode) {
            'instagram', 'facebook' => [$platformCode, 'meta'],
            'youtube' => ['youtube', 'google'],
            'x' => ['x', 'twitter'],
            default => [$platformCode],
        };

        foreach ($envKeys as $serviceKey) {
            $envId = config("services.{$serviceKey}.client_id");
            $envSecret = config("services.{$serviceKey}.client_secret");
            if (!empty($envId) && !empty($envSecret)) {
                return [
                    'source' => 'env',
                    'client_id' => (string) $envId,
                    'client_secret' => (string) $envSecret,
                    'app_id' => null,
                    'redirect_url' => config("services.{$serviceKey}.redirect") ?: url("/api/v1/social/oauth/{$platformCode}/callback"),
                    'default_scopes' => [],
                    'environment' => 'production',
                ];
            }
        }

        return null;
    }
}
