<?php

namespace App\Modules\Media\Controllers;

use App\Core\Responses\ApiResponse;
use App\Modules\Media\Models\MediaAsset;
use App\Modules\Media\Models\MediaFolder;
use App\Modules\Media\Services\MediaUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\App;

class MediaController extends Controller
{
    public function __construct(
        protected MediaUploadService $uploadService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = MediaAsset::query()->orderBy('created_at', 'desc');

        if ($request->has('folder_id')) {
            $query->where('folder_id', $request->input('folder_id'));
        }

        if ($request->has('type')) {
            $type = $request->input('type');
            if ($type === 'video') {
                $query->where('mime_type', 'like', 'video/%');
            } elseif ($type === 'image') {
                $query->where('mime_type', 'like', 'image/%');
            }
        }

        if ($request->has('search')) {
            $search = $request->input('search');
            $query->where('original_filename', 'ilike', "%{$search}%");
        }

        $assets = $query->paginate($request->input('per_page', 24));

        return ApiResponse::paginated($assets, 'Pustaka media berhasil dimuat.');
    }

    public function upload(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:512000'], // Maksimal 500 MB
            'folder_id' => ['nullable', 'uuid', 'exists:media_folders,id'],
        ]);

        $companyId = App::make('current_company_id');
        $result = $this->uploadService->uploadMedia(
            companyId: $companyId,
            file: $request->file('file'),
            folderId: $request->input('folder_id')
        );

        return ApiResponse::success(
            data: $result['asset'],
            message: $result['message'],
            statusCode: $result['is_duplicate'] ? 200 : 202
        );
    }

    public function show(string $id): JsonResponse
    {
        $asset = MediaAsset::findOrFail($id);

        return ApiResponse::success(
            data: $asset,
            message: 'Detail aset media berhasil dimuat.'
        );
    }

    public function destroy(string $id): JsonResponse
    {
        $asset = MediaAsset::findOrFail($id);
        $asset->delete();

        return ApiResponse::success(
            data: null,
            message: 'Aset media berhasil dihapus.'
        );
    }

    public function folders(): JsonResponse
    {
        $folders = MediaFolder::withCount('assets')->orderBy('name', 'asc')->get();

        return ApiResponse::success(
            data: $folders,
            message: 'Daftar folder media berhasil dimuat.'
        );
    }

    public function createFolder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'parent_folder_id' => ['nullable', 'uuid', 'exists:media_folders,id'],
        ]);

        $folder = MediaFolder::create([
            'company_id' => App::make('current_company_id'),
            'parent_folder_id' => $validated['parent_folder_id'] ?? null,
            'name' => $validated['name'],
        ]);

        return ApiResponse::success(
            data: $folder,
            message: 'Folder berhasil dibuat.',
            statusCode: 201
        );
    }
}
