<?php

namespace App\Modules\Social\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class SocialToken extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'social_tokens';

    public $timestamps = false;

    protected $fillable = [
        'social_account_id',
        'encrypted_access_token',
        'encrypted_refresh_token',
        'token_expires_at',
        'scopes',
        'last_refreshed_at',
    ];

    protected $casts = [
        'token_expires_at' => 'datetime',
        'last_refreshed_at' => 'datetime',
        'scopes' => 'array',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class, 'social_account_id');
    }

    /**
     * Helper to set access token with automatic encryption.
     */
    public function setAccessToken(string $token): self
    {
        $this->encrypted_access_token = Crypt::encryptString($token);
        return $this;
    }

    /**
     * Helper to get decrypted access token.
     */
    public function getAccessToken(): ?string
    {
        if (empty($this->encrypted_access_token)) {
            return null;
        }

        try {
            return Crypt::decryptString($this->encrypted_access_token);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Helper to set refresh token with automatic encryption.
     */
    public function setRefreshToken(?string $token): self
    {
        $this->encrypted_refresh_token = $token ? Crypt::encryptString($token) : null;
        return $this;
    }

    /**
     * Helper to get decrypted refresh token.
     */
    public function getRefreshToken(): ?string
    {
        if (empty($this->encrypted_refresh_token)) {
            return null;
        }

        try {
            return Crypt::decryptString($this->encrypted_refresh_token);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Check if token is already expired.
     */
    public function isExpired(): bool
    {
        if (!$this->token_expires_at) {
            return false; // Lifetime / bot token
        }

        return Carbon::now()->greaterThanOrEqualTo($this->token_expires_at);
    }

    /**
     * Check if token is approaching expiry within X hours.
     */
    public function expiresWithinHours(int $hours = 72): bool
    {
        if (!$this->token_expires_at) {
            return false;
        }

        return Carbon::now()->addHours($hours)->greaterThanOrEqualTo($this->token_expires_at);
    }
}
