<?php

namespace App\Modules\Publishing\Controllers;

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Publishing\Requests\PublishNowRequest;
use App\Modules\Publishing\Services\PublishingService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublishingController extends Controller
{
    public function __construct(
        protected PublishingService $publishingService
    ) {}

    /**
     * Trigger immediate publishing (Publish Now).
     * POST /api/v1/publishing/publish-now
     */
    public function publishNow(PublishNowRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');

        try {
            $result = $this->publishingService->publishNow(
                companyId: $companyId,
                postId: $request->input('post_id'),
                targetAccountIds: $request->input('target_account_ids')
            );

            return ApiResponse::success(
                $result,
                "Publishing jobs queued across {$result['dispatched_count']} social media platform(s).",
                202
            );
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Manually retry a failed job.
     * POST /api/v1/publishing/jobs/{jobId}/retry
     */
    public function retry(string $jobId): JsonResponse
    {
        $companyId = app('current_company_id');

        try {
            $job = $this->publishingService->retryJob($companyId, $jobId);

            return ApiResponse::success(
                $job,
                "Publishing job [{$jobId}] has been re-queued for execution.",
                202
            );
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Cancel a queued publishing job.
     * POST /api/v1/publishing/jobs/{jobId}/cancel
     */
    public function cancel(string $jobId): JsonResponse
    {
        $companyId = app('current_company_id');

        try {
            $job = $this->publishingService->cancelJob($companyId, $jobId);

            return ApiResponse::success(
                $job,
                "Publishing job [{$jobId}] has been cancelled."
            );
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * List paginated publishing jobs with filtering.
     * GET /api/v1/publishing/jobs
     */
    public function index(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $postId = $request->query('post_id');
        $status = $request->query('status');
        $perPage = (int)($request->query('per_page', 20));

        $jobs = $this->publishingService->getJobs($companyId, $postId, $status, $perPage);

        return ApiResponse::paginated($jobs, 'Publishing jobs retrieved successfully.');
    }

    /**
     * Get detail and logs for a specific publishing job.
     * GET /api/v1/publishing/jobs/{id}
     */
    public function show(string $id): JsonResponse
    {
        $companyId = app('current_company_id');

        try {
            $job = $this->publishingService->getJobDetails($companyId, $id);
            return ApiResponse::success($job, 'Publishing job details retrieved successfully.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 404);
        }
    }

    /**
     * Get publishing monitor metrics and statistics.
     * GET /api/v1/publishing/stats
     */
    public function stats(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $stats = $this->publishingService->getStats($companyId);

        return ApiResponse::success($stats, 'Publishing statistics retrieved successfully.');
    }
}
