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
        $payload = $request->validated();
        $payload['ip_address'] = $request->ip();
        $payload['user_agent'] = $request->userAgent();

        $result = $this->authService->register($payload);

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
        $companies = $this->authService->getUserCompanies($user);

        return ApiResponse::success(
            data: [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar_url' => $user->avatar_url,
                'is_super_admin' => $user->isSuperAdmin(),
                'companies' => $companies,
            ],
            message: 'Data profil pengguna berhasil dimuat.',
            statusCode: 200
        );
    }

    /**
     * Logout dan cabut token aktif beserta sesi terkait.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentToken = $user->currentAccessToken();

        if ($currentToken) {
            if (!empty($currentToken->token)) {
                \App\Modules\Auth\Models\UserSession::where('user_id', $user->id)
                    ->where('token_hash', $currentToken->token)
                    ->delete();
            }
            $currentToken->delete();
        }

        return ApiResponse::success(
            data: null,
            message: 'Logout berhasil. Sesi telah diakhiri.',
            statusCode: 200
        );
    }

    /**
     * Minta link/token pemulihan kata sandi.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        $result = $this->authService->forgotPassword($request->input('email'));

        return ApiResponse::success(
            data: $result,
            message: $result['message'],
            statusCode: 200
        );
    }

    /**
     * Reset kata sandi dengan token.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $this->authService->resetPassword(
            $request->input('email'),
            $request->input('token'),
            $request->input('password')
        );

        return ApiResponse::success(
            data: null,
            message: 'Kata sandi berhasil direset. Silakan login kembali dengan sandi baru.',
            statusCode: 200
        );
    }

    /**
     * Dapatkan daftar sesi aktif perangkat pengguna.
     */
    public function sessions(Request $request): JsonResponse
    {
        $sessions = $this->authService->getUserSessions($request->user()->id);

        return ApiResponse::success(
            data: $sessions,
            message: 'Daftar sesi aktif berhasil dimuat.'
        );
    }

    /**
     * Cabut satu sesi aktif.
     */
    public function revokeSession(Request $request, string $sessionId): JsonResponse
    {
        $revoked = $this->authService->revokeSession($request->user()->id, $sessionId);

        return ApiResponse::success(
            data: ['revoked' => $revoked],
            message: $revoked ? 'Sesi berhasil dicabut.' : 'Sesi tidak ditemukan.'
        );
    }

    /**
     * Dapatkan riwayat aktivitas login akun pengguna.
     */
    public function loginHistory(Request $request): JsonResponse
    {
        $history = $this->authService->getLoginHistory($request->user()->id);

        return ApiResponse::success(
            data: $history,
            message: 'Riwayat login berhasil dimuat.'
        );
    }

    /**
     * Perbarui profil pengguna login (nama, avatar, kata sandi).
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'avatar_url' => ['nullable', 'string', 'max:1024'],
            'current_password' => ['nullable', 'string'],
            'new_password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $this->authService->updateProfile($request->user(), $validated);

        return ApiResponse::success(
            data: [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar_url' => $user->avatar_url,
            ],
            message: 'Profil berhasil diperbarui.'
        );
    }

    /**
     * Dapatkan konfigurasi AI kustom (BYOK) untuk workspace perusahaan saat ini.
     */
    public function getAiSettings(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $company = \App\Modules\Company\Models\Company::findOrFail($companyId);

        $geminiKey = $company->getCustomApiKey('gemini');
        $openaiKey = $company->getCustomApiKey('openai');

        return ApiResponse::success([
            'custom_ai_enabled' => (bool) $company->custom_ai_enabled,
            'has_gemini_key' => !empty($geminiKey),
            'gemini_key_masked' => !empty($geminiKey) ? substr($geminiKey, 0, 6) . '...' . substr($geminiKey, -4) : null,
            'has_openai_key' => !empty($openaiKey),
            'openai_key_masked' => !empty($openaiKey) ? substr($openaiKey, 0, 6) . '...' . substr($openaiKey, -4) : null,
        ], 'Konfigurasi AI kustom workspace berhasil dimuat.');
    }

    /**
     * Perbarui konfigurasi AI kustom (BYOK) untuk workspace perusahaan saat ini.
     */
    public function updateAiSettings(Request $request): JsonResponse
    {
        $request->validate([
            'custom_ai_enabled' => ['required', 'boolean'],
            'gemini_api_key' => ['nullable', 'string', 'max:255'],
            'openai_api_key' => ['nullable', 'string', 'max:255'],
            'gemini_key' => ['nullable', 'string', 'max:255'],
            'openai_key' => ['nullable', 'string', 'max:255'],
        ]);

        $companyId = app('current_company_id');
        $company = \App\Modules\Company\Models\Company::findOrFail($companyId);

        $company->custom_ai_enabled = (bool) $request->input('custom_ai_enabled');

        $rawPayload = json_decode($request->getContent(), true);
        $isRawJson = is_array($rawPayload);

        if ($request->has('gemini_api_key') || $request->has('gemini_key')) {
            $rawGemini = $isRawJson ? ($rawPayload['gemini_api_key'] ?? $rawPayload['gemini_key'] ?? null) : null;
            if (!($isRawJson && $rawGemini === '')) {
                $company->setCustomApiKey('gemini', $request->input('gemini_api_key') ?? $request->input('gemini_key'));
            }
        }

        if ($request->has('openai_api_key') || $request->has('openai_key')) {
            $rawOpenai = $isRawJson ? ($rawPayload['openai_api_key'] ?? $rawPayload['openai_key'] ?? null) : null;
            if (!($isRawJson && $rawOpenai === '')) {
                $company->setCustomApiKey('openai', $request->input('openai_api_key') ?? $request->input('openai_key'));
            }
        }

        $company->save();

        \App\Modules\Company\Services\CompanyService::recordAudit(
            companyId: $companyId,
            actorUserId: $request->user()?->id,
            action: 'company.ai_settings_updated',
            targetEntity: 'company',
            targetId: $companyId,
            oldValues: null,
            newValues: ['custom_ai_enabled' => (bool) $company->custom_ai_enabled]
        );

        $geminiKey = $company->getCustomApiKey('gemini');
        $openaiKey = $company->getCustomApiKey('openai');

        return ApiResponse::success([
            'custom_ai_enabled' => (bool) $company->custom_ai_enabled,
            'has_gemini_key' => !empty($geminiKey),
            'gemini_key_masked' => !empty($geminiKey) ? substr($geminiKey, 0, 6) . '...' . substr($geminiKey, -4) : null,
            'has_openai_key' => !empty($openaiKey),
            'openai_key_masked' => !empty($openaiKey) ? substr($openaiKey, 0, 6) . '...' . substr($openaiKey, -4) : null,
        ], 'Pengaturan API Key AI kustom workspace berhasil disimpan.');
    }
}
