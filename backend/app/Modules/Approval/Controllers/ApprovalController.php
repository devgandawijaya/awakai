<?php

namespace App\Modules\Approval\Controllers;

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Approval\Requests\ReviewPostRequest;
use App\Modules\Approval\Requests\StoreCommentRequest;
use App\Modules\Approval\Requests\SubmitApprovalRequest;
use App\Modules\Approval\Services\ApprovalWorkflowService;
use App\Modules\Approval\Services\PostCommentService;
use App\Modules\Content\Models\ContentPost;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApprovalController extends Controller
{
    public function __construct(
        protected ApprovalWorkflowService $approvalService,
        protected PostCommentService $commentService
    ) {}

    /**
     * Submit post for approval.
     * POST /api/v1/content/posts/{id}/submit-approval
     */
    public function submitApproval(SubmitApprovalRequest $request, string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $user = auth()->user();

        $post = ContentPost::where('company_id', $companyId)->findOrFail($id);

        try {
            $approval = $this->approvalService->submitForApproval(
                $post,
                $user,
                $request->input('comments')
            );

            return ApiResponse::success($approval, 'Postingan berhasil diajukan untuk proses approval.', 200);
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Review decision (approved, revision_requested, rejected).
     * POST /api/v1/content/posts/{id}/review
     */
    public function review(ReviewPostRequest $request, string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $reviewer = auth()->user();

        $post = ContentPost::where('company_id', $companyId)->findOrFail($id);

        try {
            $approval = $this->approvalService->reviewPost(
                $post,
                $reviewer,
                $request->input('action'),
                $request->input('notes')
            );

            return ApiResponse::success($approval, "Keputusan review [{$request->input('action')}] berhasil diproses.");
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Get pending approvals list.
     * GET /api/v1/approvals/pending
     */
    public function pending(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $brandId = $request->query('brand_id');

        $pendingList = $this->approvalService->getPendingApprovals($companyId, $brandId);

        return ApiResponse::success($pendingList, 'Daftar antrean approval berhasil diambil.');
    }

    /**
     * Get approval history timeline for a post.
     * GET /api/v1/content/posts/{id}/timeline
     */
    public function timeline(string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $history = $this->approvalService->getTimeline($id, $companyId);
        return ApiResponse::success($history, 'Histori alur approval berhasil diambil.');
    }

    /**
     * Get internal revision comments on a post.
     * GET /api/v1/content/posts/{id}/comments
     */
    public function getComments(string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $comments = $this->commentService->getComments($companyId, $id);

        return ApiResponse::success($comments, 'Komentar konten berhasil diambil.');
    }

    /**
     * Post a comment or revision note.
     * POST /api/v1/content/posts/{id}/comments
     */
    public function storeComment(StoreCommentRequest $request, string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $user = auth()->user();

        try {
            $comment = $this->commentService->addComment($companyId, $id, $user, $request->input('comment'));
            return ApiResponse::success($comment, 'Komentar berhasil ditambahkan.', 201);
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }
}
