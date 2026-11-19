<?php

namespace App\Modules\Auth\Controllers;

use App\Core\Responses\ApiResponse;
use App\Modules\Auth\Requests\LoginRequest;
use App\Modules\Auth\Requests\RegisterRequest;
use App\Modules\Auth\Requests\SwitchWorkspaceRequest;
use App\Modules\Auth\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AuthController extends Controller
{
    public function __construct(
        protected AuthService $authService
    ) {}

    /**
     * Registrasi pengguna baru dan pembuatan company perdana.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $result = $this->authService->register($request->validated());

        return ApiResponse::success(
            data: $result,
            message: 'Registrasi berhasil. Selamat datang di AwakAi!',
            statusCode: 201
        );
    }

    /**
     * Otentikasi login pengguna.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login(
            email: $request->input('email'),
            password: $request->input('password'),
            deviceName: $request->input('device_name', 'Web Browser'),
            ip: $request->ip(),
            userAgent: $request->userAgent()
        );

        return ApiResponse::success(
            data: $result,
            message: 'Login berhasil.',
            statusCode: 200
        );
    }

    /**
     * Beralih ke workspace perusahaan tertentu.
     */
    public function switchWorkspace(SwitchWorkspaceRequest $request): JsonResponse
    {
        $result = $this->authService->switchWorkspace(
            user: $request->user(),
            companyId: $request->input('company_id')
        );

        return ApiResponse::success(
            data: $result,
            message: 'Berhasil beralih ke workspace terpilih.',
            statusCode: 200
        );
    }

    /**
     * Ambil data profil pengguna yang sedang login.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success(
            data: [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar_url' => $user->avatar_url,
                'is_super_admin' => $user->isSuperAdmin(),
            ],
            message: 'Data profil pengguna berhasil dimuat.',
            statusCode: 200
        );
    }

    /**
     * Logout dan cabut token aktif.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::success(
            data: null,
            message: 'Logout berhasil. Sesi telah diakhiri.',
            statusCode: 200
        );
    }
}
