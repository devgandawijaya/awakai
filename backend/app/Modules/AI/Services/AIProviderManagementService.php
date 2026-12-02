<?php

namespace App\Modules\AI\Services;

use App\Modules\AI\Adapters\AIProviderFactory;
use App\Modules\AI\Models\CompanyAiProvider;
use App\Modules\Company\Services\CompanyService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AIProviderManagementService
{
    public function listForCompany(string $companyId): Collection
    {
        return CompanyAiProvider::where('company_id', $companyId)
            ->orderByDesc('is_default')
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function create(string $companyId, ?string $actorUserId, array $data): CompanyAiProvider
    {
        return DB::transaction(function () use ($companyId, $actorUserId, $data) {
            $isDefault = (bool) ($data['is_default'] ?? false);
            if ($isDefault) {
                CompanyAiProvider::where('company_id', $companyId)->update(['is_default' => false]);
            }

            $provider = new CompanyAiProvider([
                'company_id' => $companyId,
                'provider_name' => strtolower($data['provider_name']),
                'label' => $data['label'],
                'default_model_code' => $data['default_model_code'] ?? $this->defaultModelFor($data['provider_name']),
                'is_active' => $data['is_active'] ?? true,
                'is_default' => $isDefault,
                'fallback_provider_id' => $data['fallback_provider_id'] ?? null,
                'connection_status' => 'untested',
                'settings' => $data['settings'] ?? ['timeout_seconds' => 30],
            ]);
            $provider->setApiKey($data['api_key']);
            $provider->save();

            CompanyService::recordAudit(
                companyId: $companyId,
                actorUserId: $actorUserId,
                action: 'ai_provider.created',
                targetEntity: 'company_ai_provider',
                targetId: $provider->id,
                oldValues: null,
                newValues: [
                    'provider_name' => $provider->provider_name,
                    'label' => $provider->label,
                    'is_default' => $provider->is_default,
                ]
            );

            return $provider->fresh();
        });
    }

    public function update(string $companyId, string $id, ?string $actorUserId, array $data): CompanyAiProvider
    {
        return DB::transaction(function () use ($companyId, $id, $actorUserId, $data) {
            $provider = CompanyAiProvider::where('company_id', $companyId)->findOrFail($id);

            if (!empty($data['is_default'])) {
                CompanyAiProvider::where('company_id', $companyId)
                    ->where('id', '!=', $id)
                    ->update(['is_default' => false]);
            }

            if (isset($data['fallback_provider_id']) && $data['fallback_provider_id'] === $id) {
                throw new \InvalidArgumentException('Provider tidak dapat menjadi fallback untuk dirinya sendiri.');
            }

            $provider->fill([
                'label' => $data['label'] ?? $provider->label,
                'default_model_code' => $data['default_model_code'] ?? $provider->default_model_code,
                'is_active' => $data['is_active'] ?? $provider->is_active,
                'is_default' => $data['is_default'] ?? $provider->is_default,
                'fallback_provider_id' => array_key_exists('fallback_provider_id', $data)
                    ? $data['fallback_provider_id']
                    : $provider->fallback_provider_id,
                'settings' => $data['settings'] ?? $provider->settings,
            ]);

            if (!empty($data['api_key'])) {
                $provider->setApiKey($data['api_key']);
                $provider->connection_status = 'untested';
                $provider->last_error_message = null;
            }

            $provider->save();

            CompanyService::recordAudit(
                companyId: $companyId,
                actorUserId: $actorUserId,
                action: 'ai_provider.updated',
                targetEntity: 'company_ai_provider',
                targetId: $provider->id,
                oldValues: null,
                newValues: ['label' => $provider->label, 'is_active' => $provider->is_active, 'is_default' => $provider->is_default]
            );

            return $provider->fresh();
        });
    }

    public function setDefault(string $companyId, string $id): CompanyAiProvider
    {
        return DB::transaction(function () use ($companyId, $id) {
            $provider = CompanyAiProvider::where('company_id', $companyId)->findOrFail($id);
            CompanyAiProvider::where('company_id', $companyId)->update(['is_default' => false]);
            $provider->update(['is_default' => true, 'is_active' => true]);
            return $provider->fresh();
        });
    }

    public function testConnection(string $companyId, string $id): array
    {
        $provider = CompanyAiProvider::where('company_id', $companyId)->findOrFail($id);
        $plainKey = $provider->getApiKey();

        if (empty($plainKey)) {
            $provider->update([
                'connection_status' => 'failed',
                'last_tested_at' => Carbon::now(),
                'last_error_message' => 'API Key tidak dapat didekripsi atau kosong.',
            ]);
            return ['connected' => false, 'message' => 'API Key tidak valid.', 'provider' => $provider->fresh()];
        }

        $adapter = AIProviderFactory::make($provider->provider_name);
        $result = $adapter->testConnection($plainKey, $provider->default_model_code);

        $provider->update([
            'connection_status' => $result['connected'] ? 'connected' : 'failed',
            'last_tested_at' => Carbon::now(),
            'last_error_message' => $result['connected'] ? null : ($result['message'] ?? 'Connection failed'),
        ]);

        return [
            'connected' => (bool) $result['connected'],
            'message' => $result['message'] ?? '',
            'model' => $result['model'] ?? $provider->default_model_code,
            'provider' => $provider->fresh(),
        ];
    }

    public function delete(string $companyId, string $id, ?string $actorUserId): void
    {
        $provider = CompanyAiProvider::where('company_id', $companyId)->findOrFail($id);
        $provider->delete();

        CompanyService::recordAudit(
            companyId: $companyId,
            actorUserId: $actorUserId,
            action: 'ai_provider.deleted',
            targetEntity: 'company_ai_provider',
            targetId: $id
        );
    }

    protected function defaultModelFor(string $providerName): string
    {
        return match (strtolower($providerName)) {
            'openai' => 'gpt-4o-mini',
            'anthropic' => 'claude-3-5-sonnet-latest',
            default => 'gemini-2.0-flash',
        };
    }
}
