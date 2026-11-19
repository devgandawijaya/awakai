<?php

namespace App\Modules\AI\Services;

use App\Modules\AI\Models\AiCredit;
use App\Modules\AI\Models\AiModel;
use App\Modules\AI\Models\AiPrompt;
use App\Modules\AI\Models\AiUsageLog;
use Exception;
use Illuminate\Support\Facades\DB;

class AICreditMeteringService
{
    /**
     * Atomically check and deduct AI credits for a company tenant.
     *
     * @throws Exception if credit balance is insufficient
     */
    public function deductCredits(
        string $companyId,
        string $userId,
        string $featureKey,
        int $promptTokens,
        int $completionTokens,
        int $creditsToDeduct,
        ?string $modelCode = null
    ): array {
        return DB::transaction(function () use (
            $companyId,
            $userId,
            $featureKey,
            $promptTokens,
            $completionTokens,
            $creditsToDeduct,
            $modelCode
        ) {
            // Lock tenant balance row for atomic update
            $credit = AiCredit::where('company_id', $companyId)->lockForUpdate()->first();

            if (!$credit) {
                // If not found, create starting balance
                $credit = AiCredit::create([
                    'company_id' => $companyId,
                    'credit_balance' => 10000,
                    'total_used_credits' => 0,
                ]);
            }

            if ($credit->credit_balance < $creditsToDeduct) {
                throw new Exception("Saldo kredit AI tidak mencukupi (Tersisa: {$credit->credit_balance}, Dibutuhkan: {$creditsToDeduct}). Silakan lakukan top-up kredit.");
            }

            $credit->credit_balance -= $creditsToDeduct;
            $credit->total_used_credits += $creditsToDeduct;
            $credit->updated_at = now();
            $credit->save();

            $model = $modelCode ? AiModel::where('model_code', $modelCode)->first() : null;
            $prompt = AiPrompt::where('feature_key', $featureKey)->first();

            AiUsageLog::create([
                'company_id' => $companyId,
                'user_id' => $userId,
                'model_id' => $model?->id,
                'prompt_id' => $prompt?->id,
                'feature_key' => $featureKey,
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'credits_deducted' => $creditsToDeduct,
            ]);

            return [
                'credits_used' => $creditsToDeduct,
                'remaining_credits' => $credit->credit_balance,
            ];
        });
    }

    /**
     * Get credit balance for a company.
     */
    public function getBalance(string $companyId): array
    {
        $credit = AiCredit::firstOrCreate(
            ['company_id' => $companyId],
            [
                'credit_balance' => 10000,
                'total_used_credits' => 0,
            ]
        );

        return [
            'credit_balance' => (int)$credit->credit_balance,
            'total_used_credits' => (int)$credit->total_used_credits,
        ];
    }
}
