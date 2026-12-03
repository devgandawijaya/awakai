<?php

namespace App\Modules\Strategy\Controllers;

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Strategy\Models\ContentStrategy;
use App\Modules\Strategy\Requests\GenerateStrategyRequest;
use App\Modules\Strategy\Services\StrategyService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StrategyController extends Controller
{
    public function __construct(
        protected StrategyService $strategyService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        return ApiResponse::paginated(
            $this->strategyService->listStrategies($companyId, $request->query('search')),
            'Daftar strategi konten berhasil dimuat.'
        );
    }

    public function destroy(string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $strategy = ContentStrategy::where('company_id', $companyId)->findOrFail($id);
        $this->authorize('delete', $strategy);
        $this->strategyService->deleteStrategy($companyId, $id);
        return ApiResponse::success(null, 'Rencana strategi konten berhasil dihapus.');
    }

    public function generate(GenerateStrategyRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');
        try {
            $strategy = $this->strategyService->generateStrategy($companyId, $request->user()->id, $request->validated());
            return ApiResponse::created($strategy, 'Rencana strategi konten AI berhasil disusun.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    public function promoteItem(Request $request, string $itemId): JsonResponse
    {
        $companyId = app('current_company_id');
        try {
            $item = $this->strategyService->promoteItemToDraft($companyId, $request->user()->id, $itemId);
            return ApiResponse::created($item, 'Item strategi berhasil dikonversi menjadi draft konten.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }
}
