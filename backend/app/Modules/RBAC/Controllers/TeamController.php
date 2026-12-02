<?php

namespace App\Modules\RBAC\Controllers;

use App\Core\Responses\ApiResponse;
use App\Modules\RBAC\Services\TeamService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class TeamController extends Controller
{
    public function __construct(
        protected TeamService $teamService
    ) {}

    /**
     * Dapatkan daftar seluruh anggota tim di perusahaan aktif.
     */
    public function index(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $members = $this->teamService->getCompanyMembers($companyId, $request->query('search'));

        return ApiResponse::success(
            data: $members,
            message: 'Daftar anggota tim berhasil dimuat.'
        );
    }

    /**
     * Dapatkan daftar pilihan peran (roles) untuk anggota tim.
     */
    public function roles(): JsonResponse
    {
        $roles = $this->teamService->getAvailableRoles();

        return ApiResponse::success(
            data: $roles,
            message: 'Daftar peran berhasil dimuat.'
        );
    }

    /**
     * Undang anggota tim baru.
     */
    public function invite(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'name' => ['nullable', 'string', 'max:255'],
            'role' => ['required', 'string', 'max:64'],
        ]);

        $companyId = app('current_company_id');
        $currentUserId = $request->user()->id;

        try {
            $member = $this->teamService->inviteMember(
                $companyId,
                $request->only(['email', 'name', 'role']),
                $currentUserId
            );

            return ApiResponse::success(
                data: $member,
                message: "Undangan berhasil dikirim ke {$request->input('email')}.",
                statusCode: 201
            );
        } catch (Exception $e) {
            \Illuminate\Support\Facades\Log::error("Team invite error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
            $statusCode = in_array($e->getCode(), [400, 402, 403, 404, 422]) ? $e->getCode() : 500;
            return ApiResponse::error(
                message: $e->getMessage(),
                statusCode: $statusCode,
                errorCode: $statusCode === 402 ? 'QUOTA_EXCEEDED' : 'TEAM_INVITE_ERROR'
            );
        }
    }

    /**
     * Perbarui peran seorang anggota tim.
     */
    public function updateRole(Request $request, string $userId): JsonResponse
    {
        $request->validate([
            'role' => ['required', 'string', 'max:64'],
        ]);

        $companyId = app('current_company_id');
        $currentUserId = $request->user()->id;

        try {
            $this->teamService->updateMemberRole(
                $companyId,
                $userId,
                $request->input('role'),
                $currentUserId
            );

            return ApiResponse::success(
                data: ['user_id' => $userId, 'role' => $request->input('role')],
                message: 'Peran anggota tim berhasil diperbarui.'
            );
        } catch (Exception $e) {
            $statusCode = in_array($e->getCode(), [400, 403, 404]) ? $e->getCode() : 500;
            return ApiResponse::error(
                message: $e->getMessage(),
                statusCode: $statusCode
            );
        }
    }

    /**
     * Hapus seorang anggota tim dari perusahaan.
     */
    public function remove(Request $request, string $userId): JsonResponse
    {
        $companyId = app('current_company_id');
        $currentUserId = $request->user()->id;

        try {
            $this->teamService->removeMember(
                $companyId,
                $userId,
                $currentUserId
            );

            return ApiResponse::success(
                data: null,
                message: 'Anggota tim berhasil dikeluarkan dari workspace.'
            );
        } catch (Exception $e) {
            $statusCode = in_array($e->getCode(), [400, 403, 404]) ? $e->getCode() : 500;
            return ApiResponse::error(
                message: $e->getMessage(),
                statusCode: $statusCode
            );
        }
    }
}
