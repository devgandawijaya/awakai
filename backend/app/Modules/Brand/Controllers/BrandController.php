<?php

namespace App\Modules\Brand\Controllers;

use App\Core\Responses\ApiResponse;
use App\Modules\Brand\Requests\BrandRequest;
use App\Modules\Brand\Services\BrandService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\App;

class BrandController extends Controller
{
    public function __construct(
        protected BrandService $brandService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $companyId = App::make('current_company_id');
        $brands = $this->brandService->getBrands($companyId, $request->query('search'));

        return ApiResponse::success(
            data: $brands,
            message: 'Daftar brand berhasil dimuat.'
        );
    }

    public function store(BrandRequest $request): JsonResponse
    {
        $companyId = App::make('current_company_id');
        $brand = $this->brandService->createBrand($companyId, $request->validated());

        return ApiResponse::success(
            data: $brand,
            message: 'Brand berhasil dibuat.',
            statusCode: 201
        );
    }

    public function update(BrandRequest $request, string $id): JsonResponse
    {
        $companyId = App::make('current_company_id');
        $brand = $this->brandService->updateBrand($id, $request->validated(), $companyId);

        return ApiResponse::success(
            data: $brand,
            message: 'Brand berhasil diperbarui.'
        );
    }

    public function destroy(string $id): JsonResponse
    {
        $companyId = App::make('current_company_id');
        $this->brandService->deleteBrand($id, $companyId);

        return ApiResponse::success(
            data: null,
            message: 'Brand berhasil dihapus.'
        );
    }
}
