<?php

namespace App\Modules\Company\Models;

use App\Core\Traits\HasUuidPrimaryKey;
use App\Modules\Auth\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Company extends Model
{
    use HasFactory, HasUuidPrimaryKey;

    protected $table = 'companies';

    protected $fillable = [
        'name',
        'slug',
        'logo_url',
        'timezone',
        'default_language',
        'status',
        'custom_ai_enabled',
        'custom_gemini_key',
        'custom_openai_key',
    ];

    protected $casts = [
        'custom_ai_enabled' => 'boolean',
    ];

    protected $hidden = [
        'custom_gemini_key',
        'custom_openai_key',
    ];

    public function setCustomApiKey(string $provider, ?string $key): self
    {
        $encrypted = $key ? \Illuminate\Support\Facades\Crypt::encryptString($key) : null;
        if (strtolower($provider) === 'openai') {
            $this->custom_openai_key = $encrypted;
        } else {
            $this->custom_gemini_key = $encrypted;
        }
        return $this;
    }

    public function getCustomApiKey(string $provider): ?string
    {
        $raw = strtolower($provider) === 'openai' ? $this->custom_openai_key : $this->custom_gemini_key;
        if (empty($raw)) {
            return null;
        }
        try {
            return \Illuminate\Support\Facades\Crypt::decryptString($raw);
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * Anggota pengguna di perusahaan ini.
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_users', 'company_id', 'user_id')
            ->withPivot('status', 'joined_at');
    }

    /**
     * Snapshot kuota penggunaan aktif perusahaan.
     */
    public function quota(): HasOne
    {
        return $this->hasOne(UsageQuota::class, 'company_id');
    }
}
