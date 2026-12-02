<?php

namespace App\Modules\AI\Models;

use App\Core\Traits\BelongsToCompany;
use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class CompanyAiProvider extends Model
{
    use HasUuidPrimaryKey, BelongsToCompany;

    protected $table = 'company_ai_providers';

    protected $fillable = [
        'company_id',
        'provider_name',
        'label',
        'encrypted_api_key',
        'default_model_code',
        'is_active',
        'is_default',
        'fallback_provider_id',
        'connection_status',
        'last_tested_at',
        'last_error_message',
        'settings',
    ];

    protected $hidden = [
        'encrypted_api_key',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'last_tested_at' => 'datetime',
        'settings' => 'array',
    ];

    protected $appends = [
        'api_key_masked',
    ];

    public function setApiKey(string $plainKey): self
    {
        $this->encrypted_api_key = Crypt::encryptString($plainKey);
        return $this;
    }

    public function getApiKey(): ?string
    {
        if (empty($this->encrypted_api_key)) {
            return null;
        }
        try {
            return Crypt::decryptString($this->encrypted_api_key);
        } catch (\Throwable) {
            return null;
        }
    }

    public function getApiKeyMaskedAttribute(): ?string
    {
        $key = $this->getApiKey();
        if (empty($key)) {
            return null;
        }
        if (strlen($key) <= 10) {
            return str_repeat('*', max(4, strlen($key) - 2)) . substr($key, -2);
        }
        return substr($key, 0, 6) . '...' . substr($key, -4);
    }

    public function fallbackProvider(): BelongsTo
    {
        return $this->belongsTo(self::class, 'fallback_provider_id');
    }
}
