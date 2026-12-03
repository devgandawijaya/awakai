<?php

namespace App\Modules\Media\Controllers;

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Billing\Services\QuotaEnforcementService;
use App\Modules\Media\Models\MediaAsset;
use App\Modules\Media\Models\MediaFolder;
use App\Modules\Media\Services\MediaUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class MediaController extends Controller
{
    public function __construct(
        protected MediaUploadService $uploadService,
        protected QuotaEnforcementService $quotaService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = MediaAsset::query()->orderBy('created_at', 'desc');

        if ($request->filled('folder_id')) {
            $query->where('folder_id', $request->input('folder_id'));
        }

        if ($request->filled('type')) {
            $type = $request->input('type');
            if ($type === 'video') {
                $query->where('mime_type', 'like', 'video/%');
            } elseif ($type === 'image') {
                $query->where('mime_type', 'like', 'image/%');
            }
        }

        if ($request->filled('search')) {
            $search = strtolower(trim((string) $request->input('search')));
            $query->whereRaw('LOWER(original_filename) LIKE ?', ["%{$search}%"]);
        }

        $assets = $query->paginate($request->input('per_page', 24));

        return ApiResponse::paginated($assets, 'Pustaka media berhasil dimuat.');
    }

    public function upload(Request $request): JsonResponse
    {
        $companyId = App::make('current_company_id');

        $request->validate([
            'file' => ['required', 'file', 'max:512000'], // Maksimal 500 MB
            'folder_id' => [
                'nullable',
                'uuid',
                Rule::exists('media_folders', 'id')->where('company_id', $companyId),
            ],
        ]);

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
        $this->authorize('view', $asset);

        return ApiResponse::success(
            data: $asset,
            message: 'Detail aset media berhasil dimuat.'
        );
    }

    public function destroy(string $id): JsonResponse
    {
        $companyId = App::make('current_company_id');
        $asset = MediaAsset::findOrFail($id);
        $this->authorize('delete', $asset);

        if (DB::table('content_post_media')->where('media_asset_id', $asset->id)->exists()) {
            return ApiResponse::error(
                'Aset media tidak dapat dihapus karena masih dilampirkan pada postingan konten.',
                null,
                409,
                'ERR_MEDIA_IN_USE'
            );
        }

        $fileSize = (int) $asset->file_size_bytes;
        $urlsToDelete = array_unique(array_filter([
            $asset->original_file_url,
            $asset->processed_file_url,
            $asset->thumbnail_url,
        ]));

        $asset->delete();

        // Bersihkan file di S3/MinIO setelah record DB terhapus
        try {
            $disk = Storage::disk('s3');
            $bucket = config('filesystems.disks.s3.bucket');
            foreach ($urlsToDelete as $fileUrl) {
                $path = ltrim((string) parse_url($fileUrl, PHP_URL_PATH), '/');
                if ($bucket && str_starts_with($path, $bucket . '/')) {
                    $path = substr($path, strlen($bucket) + 1);
                }
                if ($path && $disk->exists($path)) {
                    $disk->delete($path);
                }
            }
        } catch (\Throwable) {
            // Jangan gagalkan respon delete bila S3 sementara tidak terjangkau
        }

        if ($fileSize > 0) {
            $this->quotaService->removeStorageBytes($companyId, $fileSize);
        }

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
        $companyId = App::make('current_company_id');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'parent_folder_id' => [
                'nullable',
                'uuid',
                Rule::exists('media_folders', 'id')->where('company_id', $companyId),
            ],
        ]);

        $folder = MediaFolder::create([
            'company_id' => $companyId,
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
