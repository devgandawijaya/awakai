<?php

namespace App\Modules\Automation\Controllers;

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Automation\Models\Automation;
use App\Modules\Automation\Requests\StoreAutomationRequest;
use App\Modules\Automation\Services\AutomationService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AutomationController extends Controller
{
    public function __construct(
        protected AutomationService $automationService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        return ApiResponse::success(
            $this->automationService->listForCompany($companyId, $request->query('search')),
            'Daftar otomatisasi AI berhasil dimuat.'
        );
    }

    public function store(StoreAutomationRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $automation = $this->automationService->create($companyId, $request->user()->id, $request->validated());
        return ApiResponse::created($automation, 'Otomatisasi AI berhasil dibuat.');
    }

    public function update(StoreAutomationRequest $request, string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $existing = Automation::where('company_id', $companyId)->findOrFail($id);
        $this->authorize('update', $existing);
        $automation = $this->automationService->update($companyId, $id, $request->user()?->id, $request->validated());
        return ApiResponse::success($automation, 'Otomatisasi AI berhasil diperbarui.');
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $existing = Automation::where('company_id', $companyId)->findOrFail($id);
        $this->authorize('delete', $existing);
        $this->automationService->delete($companyId, $id, $request->user()?->id);
        return ApiResponse::success(null, 'Otomatisasi AI berhasil dihapus.');
    }

    public function pause(Request $request, string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        return ApiResponse::success(
            $this->automationService->setStatus($companyId, $id, 'paused', $request->user()?->id),
            'Otomatisasi dijeda.'
        );
    }

    public function resume(Request $request, string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        return ApiResponse::success(
            $this->automationService->setStatus($companyId, $id, 'active', $request->user()?->id),
            'Otomatisasi diaktifkan kembali.'
        );
    }

    public function stop(Request $request, string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        return ApiResponse::success(
            $this->automationService->setStatus($companyId, $id, 'stopped', $request->user()?->id),
            'Otomatisasi dihentikan.'
        );
    }

    public function emergencyStopAll(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $stopped = $this->automationService->emergencyStopAll($companyId, $request->user()?->id, $request->input('reason'));
        return ApiResponse::success(['stopped_count' => $stopped], "Emergency stop berhasil menghentikan {$stopped} otomatisasi.");
    }

    public function trigger(Request $request, string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        try {
            $execution = $this->automationService->triggerNow($companyId, $id, $request->input('window_key'));
            return ApiResponse::created($execution, 'Eksekusi otomatisasi dikirim ke antrean.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    public function executions(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        return ApiResponse::paginated(
            $this->automationService->listExecutions($companyId, $request->query('automation_id')),
            'Riwayat eksekusi otomatisasi berhasil dimuat.'
        );
    }
}
