<?php

namespace App\Modules\AI\Controllers;

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\AI\Models\AiUsageLog;
use App\Modules\AI\Requests\StoreAiProviderRequest;
use App\Modules\AI\Requests\UpdateAiProviderRequest;
use App\Modules\AI\Services\AIProviderManagementService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AIProviderController extends Controller
{
    public function __construct(
        protected AIProviderManagementService $providerService
    ) {}

    public function index(): JsonResponse
    {
        $companyId = app('current_company_id');
        return ApiResponse::success(
            $this->providerService->listForCompany($companyId),
            'Daftar BYOK AI provider berhasil dimuat.'
        );
    }

    public function store(StoreAiProviderRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $provider = $this->providerService->create($companyId, $request->user()?->id, $request->validated());
        return ApiResponse::created($provider, 'BYOK AI provider berhasil didaftarkan.');
    }

    public function update(UpdateAiProviderRequest $request, string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        try {
            $provider = $this->providerService->update($companyId, $id, $request->user()?->id, $request->validated());
            return ApiResponse::success($provider, 'BYOK AI provider berhasil diperbarui.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    public function setDefault(string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $provider = $this->providerService->setDefault($companyId, $id);
        return ApiResponse::success($provider, 'Default AI provider berhasil diperbarui.');
    }

    public function testConnection(string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $result = $this->providerService->testConnection($companyId, $id);
        $status = $result['connected'] ? 200 : 422;

        return $result['connected']
            ? ApiResponse::success($result, $result['message'])
            : ApiResponse::error($result['message'], $result, $status);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $this->providerService->delete($companyId, $id, $request->user()?->id);
        return ApiResponse::success(null, 'BYOK AI provider berhasil dihapus.');
    }

    public function usageLogs(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $logs = AiUsageLog::where('company_id', $companyId)
            ->with(['user:id,name,email', 'model:id,model_code,display_name', 'agent:id,name,role_type'])
            ->orderByDesc('created_at')
            ->paginate((int) $request->input('per_page', 20));

        $totals = AiUsageLog::where('company_id', $companyId)
            ->selectRaw('COALESCE(SUM(prompt_tokens), 0) as total_prompt_tokens, COALESCE(SUM(completion_tokens), 0) as total_completion_tokens, COALESCE(SUM(credits_deducted), 0) as total_credits, COALESCE(SUM(estimated_cost_usd), 0) as total_estimated_cost_usd')
            ->first();

        return ApiResponse::success([
            'logs' => $logs,
            'summary' => [
                'total_prompt_tokens' => (int) ($totals->total_prompt_tokens ?? 0),
                'total_completion_tokens' => (int) ($totals->total_completion_tokens ?? 0),
                'total_credits' => (int) ($totals->total_credits ?? 0),
                'total_estimated_cost_usd' => round((float) ($totals->total_estimated_cost_usd ?? 0), 6),
            ],
        ], 'Riwayat penggunaan dan estimasi biaya AI berhasil dimuat.');
    }
}
