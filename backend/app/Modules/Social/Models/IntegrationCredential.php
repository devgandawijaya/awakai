<?php

namespace App\Modules\Social\Models;

use App\Core\Traits\HasUuidPrimaryKey;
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
        'platform_id',
        'client_id',
        'encrypted_client_secret',
        'app_id',
        'default_scopes',
        'redirect_url',
        'environment',
    ];

    protected $casts = [
        'default_scopes' => 'array',
        'updated_at' => 'datetime',
    ];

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
}
