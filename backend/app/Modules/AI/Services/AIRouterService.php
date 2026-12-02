<?php

namespace App\Modules\AI\Services;

use App\Modules\AI\Adapters\AIProviderFactory;
use App\Modules\AI\DTOs\AIPromptPayloadDTO;
use App\Modules\AI\DTOs\AITextResultDTO;
use App\Modules\AI\Models\AiAgent;
use App\Modules\AI\Models\CompanyAiProvider;
use Exception;

class AIRouterService
{
    public function __construct(
        protected AICreditMeteringService $meteringService
    ) {}

    /**
     * Execute an AI prompt with tenant BYOK resolution, optional AI Agent context,
     * explicit-only fallback routing, and atomic metering + USD cost tracking.
     */
    public function execute(
        string $companyId,
        string $userId,
        string $featureType,
        string $systemInstruction,
        string $userPrompt,
        ?string $requestedModel = null,
        ?AiAgent $agent = null,
        bool $requireJson = true,
        float $temperature = 0.7,
        int $maxTokens = 2048,
        ?array $inlineMedia = null
    ): array {
        $primaryConfig = $this->resolvePrimaryConfig($companyId, $requestedModel, $agent);

        $payload = new AIPromptPayloadDTO(
            systemInstruction: $systemInstruction,
            userPrompt: $userPrompt,
            modelCode: $primaryConfig['model_code'],
            temperature: $agent?->temperature ?? $temperature,
            maxTokens: $maxTokens,
            requireJson: $requireJson,
            companyId: $companyId,
            inlineMedia: $inlineMedia,
            explicitApiKey: $primaryConfig['api_key'],
            explicitIsByok: $primaryConfig['is_byok'],
            timeoutSeconds: $primaryConfig['timeout_seconds']
        );

        $adapter = AIProviderFactory::make($primaryConfig['provider_name'] ?: $primaryConfig['model_code']);
        $result = $adapter->generateText($payload);

        // Explicit fallback ONLY if configured on the tenant's CompanyAiProvider
        if (!$result->success && $primaryConfig['fallback_provider'] instanceof CompanyAiProvider) {
            $fallback = $primaryConfig['fallback_provider'];
            if ($fallback->is_active && ($fallbackKey = $fallback->getApiKey())) {
                $fallbackModel = $fallback->default_model_code ?: $primaryConfig['model_code'];
                $fallbackPayload = new AIPromptPayloadDTO(
                    systemInstruction: $systemInstruction,
                    userPrompt: $userPrompt,
                    modelCode: $fallbackModel,
                    temperature: $agent?->temperature ?? $temperature,
                    maxTokens: $maxTokens,
                    requireJson: $requireJson,
                    companyId: $companyId,
                    inlineMedia: $inlineMedia,
                    explicitApiKey: $fallbackKey,
                    explicitIsByok: true,
                    timeoutSeconds: (int) ($fallback->settings['timeout_seconds'] ?? 30)
                );

                $fallbackAdapter = AIProviderFactory::make($fallback->provider_name);
                $fallbackResult = $fallbackAdapter->generateText($fallbackPayload);
                if ($fallbackResult->success) {
                    $result = $fallbackResult;
                    $adapter = $fallbackAdapter;
                }
            }
        }

        if (!$result->success) {
            throw new Exception($result->errorMessage ?: 'Permintaan ke AI provider gagal diproses.');
        }

        $executedModel = $result->modelUsed ?: $primaryConfig['model_code'];
        $creditsCost = $result->isByok
            ? 0
            : $adapter->calculateCost($result->promptTokens, $result->completionTokens, $executedModel);
        $usdCost = $adapter->estimateUsdCost($result->promptTokens, $result->completionTokens, $executedModel);

        $metering = $this->meteringService->deductCredits(
            companyId: $companyId,
            userId: $userId,
            featureKey: $featureType,
            promptTokens: $result->promptTokens,
            completionTokens: $result->completionTokens,
            creditsToDeduct: $creditsCost,
            modelCode: $executedModel,
            aiAgentId: $agent?->id,
            providerName: $result->providerName ?: $primaryConfig['provider_name'],
            isByok: $result->isByok,
            estimatedCostUsd: $usdCost
        );

        return [
            'result' => $result,
            'metering' => $metering,
            'estimated_cost_usd' => $usdCost,
            'provider_name' => $result->providerName ?: $primaryConfig['provider_name'],
            'model_used' => $executedModel,
        ];
    }

    protected function resolvePrimaryConfig(string $companyId, ?string $requestedModel, ?AiAgent $agent): array
    {
        $tenantProvider = null;

        if ($agent && $agent->company_ai_provider_id) {
            $tenantProvider = CompanyAiProvider::where('company_id', $companyId)
                ->where('id', $agent->company_ai_provider_id)
                ->where('is_active', true)
                ->with('fallbackProvider')
                ->first();
        }

        if (!$tenantProvider && $requestedModel) {
            $providerGuess = $this->guessProviderFromModel($requestedModel);
            $tenantProvider = CompanyAiProvider::where('company_id', $companyId)
                ->where('provider_name', $providerGuess)
                ->where('is_active', true)
                ->with('fallbackProvider')
                ->orderByDesc('is_default')
                ->first();
        }

        if (!$tenantProvider && !$requestedModel) {
            $tenantProvider = CompanyAiProvider::where('company_id', $companyId)
                ->where('is_default', true)
                ->where('is_active', true)
                ->with('fallbackProvider')
                ->first();
        }

        $modelCode = $requestedModel
            ?: $agent?->model_code
            ?: $tenantProvider?->default_model_code
            ?: 'gemini-2.0-flash';

        $providerName = $tenantProvider?->provider_name ?: $this->guessProviderFromModel($modelCode);
        $apiKey = $tenantProvider?->getApiKey();

        // Fallback to legacy company custom_ai_enabled keys if CompanyAiProvider record is absent
        if (empty($apiKey)) {
            $company = \App\Modules\Company\Models\Company::find($companyId);
            if ($company && $company->custom_ai_enabled && in_array($providerName, ['gemini', 'openai'], true)) {
                $legacyKey = $company->getCustomApiKey($providerName);
                if (!empty($legacyKey)) {
                    $apiKey = $legacyKey;
                }
            }
        }

        return [
            'model_code' => $modelCode,
            'provider_name' => $providerName,
            'api_key' => $apiKey,
            'is_byok' => !empty($apiKey),
            'timeout_seconds' => (int) ($tenantProvider?->settings['timeout_seconds'] ?? 30),
            'fallback_provider' => $tenantProvider?->fallbackProvider,
        ];
    }

    protected function guessProviderFromModel(string $modelCode): string
    {
        $code = strtolower($modelCode);
        if (str_starts_with($code, 'claude') || str_contains($code, 'anthropic')) {
            return 'anthropic';
        }
        if (str_starts_with($code, 'gpt') || str_starts_with($code, 'o1') || str_starts_with($code, 'o3') || str_contains($code, 'openai')) {
            return 'openai';
        }
        return 'gemini';
    }
}
