<?php

namespace App\Modules\AI\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

class AiProvider extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'ai_providers';

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    protected $fillable = [
        'name',
        'api_base_url',
        'encrypted_api_key',
        'is_active',
        'created_at',
    ];

    protected $hidden = [
        'encrypted_api_key',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'created_at' => 'datetime',
    ];

    public function models(): HasMany
    {
        return $this->hasMany(AiModel::class, 'provider_id');
    }

    public function setApiKey(?string $apiKey): self
    {
        $this->encrypted_api_key = $apiKey ? Crypt::encryptString($apiKey) : null;
        return $this;
    }

    public function getApiKey(): ?string
    {
        if (empty($this->encrypted_api_key)) {
            return null;
        }

        try {
            return Crypt::decryptString($this->encrypted_api_key);
        } catch (\Exception $e) {
            return null;
        }
    }
}
