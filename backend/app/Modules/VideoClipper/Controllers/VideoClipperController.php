<?php

namespace App\Modules\VideoClipper\Controllers;

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\VideoClipper\Requests\StoreVideoClipJobRequest;
use App\Modules\VideoClipper\Requests\UpdateVideoClipRequest;
use App\Modules\VideoClipper\Services\VideoClipperService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VideoClipperController extends Controller
{
    public function __construct(
        protected VideoClipperService $clipperService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        return ApiResponse::paginated(
            $this->clipperService->listJobs($companyId, $request->query('search')),
            'Daftar job AI Video Clipper berhasil dimuat.'
        );
    }

    public function store(StoreVideoClipJobRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');
        try {
            $job = $this->clipperService->createJob(
                $companyId,
                $request->user()->id,
                $request->validated(),
                $request->file('video')
            );
            return ApiResponse::created($job, 'Job AI Video Clipper masuk antrean pemrosesan asinkron.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    public function show(string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        return ApiResponse::success(
            $this->clipperService->getJob($companyId, $id),
            'Detail job AI Video Clipper berhasil dimuat.'
        );
    }

    public function updateClip(UpdateVideoClipRequest $request, string $clipId): JsonResponse
    {
        $companyId = app('current_company_id');
        try {
            $clip = $this->clipperService->updateClip($companyId, $clipId, $request->validated());
            return ApiResponse::success($clip, 'Detail klip video berhasil diperbarui.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    public function saveToLibrary(string $clipId): JsonResponse
    {
        $companyId = app('current_company_id');
        $asset = $this->clipperService->saveClipToMediaLibrary($companyId, $clipId);
        return ApiResponse::created($asset, 'Klip video berhasil disimpan ke Pustaka Media.');
    }

    public function destroy(string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $this->clipperService->deleteJob($companyId, $id);
        return ApiResponse::success(null, 'Job AI Video Clipper berhasil dihapus.');
    }
}
