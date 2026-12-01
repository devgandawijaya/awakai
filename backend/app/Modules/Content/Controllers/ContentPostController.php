<?php

namespace App\Modules\Content\Controllers;

use App\Core\Responses\ApiResponse;
use App\Modules\Content\Requests\ContentPostRequest;
use App\Modules\Content\Services\ContentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\App;

class ContentPostController extends Controller
{
    public function __construct(
        protected ContentService $contentService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $companyId = App::make('current_company_id');
        $posts = $this->contentService->getPosts(
            companyId: $companyId,
            filters: $request->only(['brand_id', 'status', 'start_date', 'end_date']),
            perPage: $request->input('per_page', 15)
        );

        return ApiResponse::paginated($posts, 'Daftar konten berhasil dimuat.');
    }

    public function store(ContentPostRequest $request): JsonResponse
    {
        $companyId = App::make('current_company_id');
        $post = $this->contentService->createPost(
            companyId: $companyId,
            userId: $request->user()->id,
            data: $request->validated()
        );

        return ApiResponse::success(
            data: $post,
            message: 'Konten postingan berhasil dibuat.',
            statusCode: 201
        );
    }

    public function show(string $id): JsonResponse
    {
        $post = $this->contentService->getPostById($id);

        return ApiResponse::success(
            data: $post,
            message: 'Detail postingan berhasil dimuat.'
        );
    }

    public function update(ContentPostRequest $request, string $id): JsonResponse
    {
        $post = $this->contentService->updatePost($id, $request->validated());

        return ApiResponse::success(
            data: $post,
            message: 'Konten postingan berhasil diperbarui.'
        );
    }

    public function submitApproval(string $id): JsonResponse
    {
        $post = $this->contentService->submitApproval($id);

        return ApiResponse::success(
            data: $post,
            message: 'Konten berhasil diajukan untuk persetujuan (Pending Approval).'
        );
    }

    public function approve(string $id): JsonResponse
    {
        $post = $this->contentService->approvePost($id);

        return ApiResponse::success(
            data: $post,
            message: 'Konten berhasil disetujui (Approved).'
        );
    }

    public function destroy(string $id): JsonResponse
    {
        $this->contentService->deletePost($id);

        return ApiResponse::success(
            data: null,
            message: 'Konten postingan berhasil dihapus.'
        );
    }
}
