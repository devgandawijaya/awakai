<?php

namespace App\Modules\AI\Services;

use App\Modules\AI\Models\AiCredit;
use App\Modules\AI\Models\AiModel;
use App\Modules\AI\Models\AiPrompt;
use App\Modules\AI\Models\AiUsageLog;
use App\Modules\AI\Models\CompanyAiProvider;
use App\Modules\Billing\Services\QuotaEnforcementService;
use App\Modules\Company\Models\Company;
use Exception;
use Illuminate\Support\Facades\DB;

class AICreditMeteringService
{
    public function __construct(
        protected QuotaEnforcementService $quotaService
    ) {}

    /**
     * Ensure company has an ai_credits row initialized at 0 until connected to AI.
     */
    protected function ensureCreditRecord(string $companyId, bool $lockForUpdate = false): AiCredit
    {
        $query = AiCredit::where('company_id', $companyId);
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $credit = $query->first();
        if ($credit) {
            return $credit;
        }

        return AiCredit::create([
            'company_id' => $companyId,
            'credit_balance' => 0,
            'total_used_credits' => 0,
        ]);
    }

    /**
     * Atomically check and deduct AI credits for a company tenant.
     * BYOK executions deduct 0 platform credits and always record real token & USD usage.
     *
     * @throws Exception if platform credit balance is insufficient on non-BYOK usage
     */
    public function deductCredits(
        string $companyId,
        string $userId,
        string $featureKey,
        int $promptTokens,
        int $completionTokens,
        int $creditsToDeduct,
        ?string $modelCode = null,
        ?string $aiAgentId = null,
        ?string $providerName = null,
        bool $isByok = false,
        float $estimatedCostUsd = 0.0
    ): array {
        return DB::transaction(function () use (
            $companyId,
            $userId,
            $featureKey,
            $promptTokens,
            $completionTokens,
            $creditsToDeduct,
            $modelCode,
            $aiAgentId,
            $providerName,
            $isByok,
            $estimatedCostUsd
        ) {
            $credit = $this->ensureCreditRecord($companyId, true);
            $effectiveDeduction = $isByok ? 0 : max(0, $creditsToDeduct);

            if ($effectiveDeduction > 0 && $credit->credit_balance < $effectiveDeduction) {
                throw new Exception("Saldo kredit AI tidak mencukupi (Tersisa: {$credit->credit_balance}, Dibutuhkan: {$effectiveDeduction}). Hubungkan AI Provider perusahaan Anda di menu AI Providers & Agents.");
            }

            if ($effectiveDeduction > 0) {
                $credit->credit_balance -= $effectiveDeduction;
                $credit->total_used_credits += $effectiveDeduction;
                $credit->updated_at = now();
                $credit->save();
            }

            $model = $modelCode ? AiModel::where('model_code', $modelCode)->first() : null;
            $prompt = AiPrompt::where('feature_key', $featureKey)->first();

            AiUsageLog::create([
                'company_id' => $companyId,
                'user_id' => $userId,
                'model_id' => $model?->id,
                'prompt_id' => $prompt?->id,
                'ai_agent_id' => $aiAgentId,
                'feature_key' => $featureKey,
                'provider_name' => $providerName,
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'credits_deducted' => $effectiveDeduction,
                'is_byok' => $isByok,
                'estimated_cost_usd' => $estimatedCostUsd,
            ]);

            $balanceState = $this->getBalance($companyId);

            return [
                'credits_used' => $effectiveDeduction,
                'remaining_credits' => $isByok ? $balanceState['credit_balance'] : (int) $credit->credit_balance,
                'estimated_cost_usd' => $estimatedCostUsd,
                'is_byok' => $isByok,
            ];
        });
    }

    /**
     * Get AI credit & active AI provider summary tied strictly to whether the company has connected its AI.
     * Unconnected companies always show 0 credits.
     */
    public function getBalance(string $companyId): array
    {
        $credit = $this->ensureCreditRecord($companyId, false);
        $plan = $this->quotaService->getActivePlan($companyId);

        $activeProviders = CompanyAiProvider::where('company_id', $companyId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('created_at', 'desc')
            ->get();

        $defaultProvider = $activeProviders->first();
        $activeProviderInfo = null;
        $byokCount = $activeProviders->count();

        if ($defaultProvider) {
            $activeProviderInfo = [
                'id' => $defaultProvider->id,
                'provider_name' => $defaultProvider->provider_name,
                'label' => $defaultProvider->label,
                'default_model_code' => $defaultProvider->default_model_code,
                'connection_status' => $defaultProvider->connection_status,
                'credit_quota' => isset($defaultProvider->settings['credit_quota']) ? (int) $defaultProvider->settings['credit_quota'] : null,
            ];
        } else {
            $company = Company::find($companyId);
            if ($company && $company->custom_ai_enabled) {
                $hasGemini = !empty($company->getCustomApiKey('gemini'));
                $hasOpenAi = !empty($company->getCustomApiKey('openai'));
                if ($hasGemini || $hasOpenAi) {
                    $byokCount = ($hasGemini ? 1 : 0) + ($hasOpenAi ? 1 : 0);
                    $provName = $hasGemini ? 'gemini' : 'openai';
                    $activeProviderInfo = [
                        'id' => null,
                        'provider_name' => $provName,
                        'label' => $provName === 'gemini' ? 'Company Gemini Key' : 'Company OpenAI Key',
                        'default_model_code' => $provName === 'gemini' ? 'gemini-2.0-flash' : 'gpt-4o-mini',
                        'connection_status' => 'connected',
                        'credit_quota' => null,
                    ];
                }
            }
        }

        $usageAgg = AiUsageLog::where('company_id', $companyId)
            ->selectRaw('COALESCE(SUM(prompt_tokens), 0) as prompt_tokens, COALESCE(SUM(completion_tokens), 0) as completion_tokens, COALESCE(SUM(estimated_cost_usd), 0) as estimated_cost_usd')
            ->first();

        $hasConnectedAi = $activeProviderInfo !== null;
        $totalTokensUsed = (int) ($usageAgg->prompt_tokens ?? 0) + (int) ($usageAgg->completion_tokens ?? 0);

        if (!$hasConnectedAi) {
            $displayedBalance = (int) $credit->credit_balance; // 0 for unconnected tenants
            $displayedAllowance = $displayedBalance > 0 ? (int) ($plan->monthly_ai_credits ?? $displayedBalance) : 0;
            $mode = $displayedBalance > 0 ? 'platform' : 'unconnected';
        } else {
            $customProviderQuota = (int) ($activeProviderInfo['credit_quota'] ?? 0);
            if ($customProviderQuota > 0) {
                $byokCreditsConsumed = (int) ceil($totalTokensUsed / 100);
                $displayedAllowance = $customProviderQuota;
                $displayedBalance = max(0, $customProviderQuota - $byokCreditsConsumed);
            } else {
                $displayedAllowance = (int) ($plan->monthly_ai_credits ?? 5000);
                $displayedBalance = $credit->credit_balance > 0 ? (int) $credit->credit_balance : $displayedAllowance;
            }
            $mode = 'byok';
        }

        return [
            'has_connected_ai' => $hasConnectedAi,
            'mode' => $mode,
            'active_provider' => $activeProviderInfo,
            'byok_providers_count' => $byokCount,
            'credit_balance' => $displayedBalance,
            'monthly_allowance' => $displayedAllowance,
            'total_used_credits' => (int) $credit->total_used_credits,
            'total_prompt_tokens' => (int) ($usageAgg->prompt_tokens ?? 0),
            'total_completion_tokens' => (int) ($usageAgg->completion_tokens ?? 0),
            'total_estimated_cost_usd' => round((float) ($usageAgg->estimated_cost_usd ?? 0), 6),
        ];
    }
}
