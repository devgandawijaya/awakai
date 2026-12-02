<?php

namespace App\Modules\AI\Controllers;

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\AI\Models\AiAgent;
use App\Modules\AI\Requests\ExecuteAiAgentRequest;
use App\Modules\AI\Requests\StoreAiAgentRequest;
use App\Modules\AI\Services\AIAgentService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AIAgentController extends Controller
{
    public function __construct(
        protected AIAgentService $agentService
    ) {}

    public function index(): JsonResponse
    {
        $companyId = app('current_company_id');
        return ApiResponse::success(
            $this->agentService->listForCompany($companyId),
            'Daftar AI Agent berhasil dimuat.'
        );
    }

    public function store(StoreAiAgentRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $agent = $this->agentService->create($companyId, $request->user()?->id, $request->validated());
        return ApiResponse::created($agent, 'AI Agent berhasil dibuat.');
    }

    public function show(string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $agent = AiAgent::where('company_id', $companyId)
            ->with(['brand:id,name', 'provider:id,provider_name,label,default_model_code'])
            ->findOrFail($id);

        return ApiResponse::success($agent, 'Detail AI Agent berhasil dimuat.');
    }

    public function update(StoreAiAgentRequest $request, string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $agent = $this->agentService->update($companyId, $id, $request->user()?->id, $request->validated());
        return ApiResponse::success($agent, 'AI Agent berhasil diperbarui.');
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $this->agentService->delete($companyId, $id, $request->user()?->id);
        return ApiResponse::success(null, 'AI Agent berhasil dihapus.');
    }

    public function execute(ExecuteAiAgentRequest $request, string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        try {
            $result = $this->agentService->executeAgent(
                $companyId,
                $request->user()->id,
                $id,
                $request->validated()
            );
            return ApiResponse::success($result, 'AI Agent berhasil dijalankan.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }
}
