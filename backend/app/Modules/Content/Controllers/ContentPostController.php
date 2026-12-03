<?php

namespace App\Modules\Content\Controllers;

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Content\Models\ContentPost;
use App\Modules\Content\Requests\ContentPostRequest;
use App\Modules\Content\Services\ContentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
            filters: $request->only(['brand_id', 'status', 'category_id', 'tag_id', 'content_format', 'search', 'start_date', 'end_date']),
            perPage: (int) $request->input('per_page', 15)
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
        $this->authorize('view', $post);

        return ApiResponse::success(
            data: $post,
            message: 'Detail postingan berhasil dimuat.'
        );
    }

    public function update(ContentPostRequest $request, string $id): JsonResponse
    {
        $existing = ContentPost::findOrFail($id);
        $this->authorize('update', $existing);
        $post = $this->contentService->updatePost($id, $request->validated(), $request->user()?->id);

        return ApiResponse::success(
            data: $post,
            message: 'Konten postingan berhasil diperbarui.'
        );
    }

    public function versions(string $id): JsonResponse
    {
        $post = ContentPost::findOrFail($id);
        $this->authorize('view', $post);
        return ApiResponse::success(
            $this->contentService->getVersions($id),
            'Riwayat versi konten berhasil dimuat.'
        );
    }

    public function restoreVersion(Request $request, string $id, string $versionId): JsonResponse
    {
        $existing = ContentPost::findOrFail($id);
        $this->authorize('update', $existing);
        $post = $this->contentService->restoreVersion($id, $versionId, $request->user()?->id);
        return ApiResponse::success($post, 'Versi konten berhasil dipulihkan.');
    }

    public function categories(): JsonResponse
    {
        $companyId = App::make('current_company_id');
        return ApiResponse::success($this->contentService->listCategories($companyId), 'Daftar kategori konten berhasil dimuat.');
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate(['name' => ['required', 'string', 'max:128']]);
        $companyId = App::make('current_company_id');
        return ApiResponse::created($this->contentService->createCategory($companyId, $validated['name']), 'Kategori konten berhasil dibuat.');
    }

    public function tags(): JsonResponse
    {
        $companyId = App::make('current_company_id');
        return ApiResponse::success($this->contentService->listTags($companyId), 'Daftar tag konten berhasil dimuat.');
    }

    public function storeTag(Request $request): JsonResponse
    {
        $validated = $request->validate(['name' => ['required', 'string', 'max:64']]);
        $companyId = App::make('current_company_id');
        return ApiResponse::created($this->contentService->createTag($companyId, $validated['name']), 'Tag konten berhasil dibuat.');
    }

    public function templates(Request $request): JsonResponse
    {
        $companyId = App::make('current_company_id');
        return ApiResponse::success(
            $this->contentService->listTemplates($companyId, $request->query('brand_id')),
            'Daftar template konten berhasil dimuat.'
        );
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'brand_id' => ['nullable', 'uuid'],
            'title' => ['required', 'string', 'max:255'],
            'template_body' => ['required', 'string'],
            'default_hashtags' => ['nullable', 'array'],
        ]);
        $companyId = App::make('current_company_id');
        return ApiResponse::created($this->contentService->createTemplate($companyId, $validated), 'Template konten berhasil disimpan.');
    }

    public function destroyTemplate(string $id): JsonResponse
    {
        $companyId = App::make('current_company_id');
        $this->contentService->deleteTemplate($companyId, $id);
        return ApiResponse::success(null, 'Template konten berhasil dihapus.');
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
        $post = ContentPost::findOrFail($id);
        $this->authorize('delete', $post);
        $this->contentService->deletePost($id);

        return ApiResponse::success(
            data: null,
            message: 'Konten postingan berhasil dihapus.'
        );
    }
}
