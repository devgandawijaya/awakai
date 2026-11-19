<?php

namespace App\Core\Middleware;

use App\Core\Responses\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class RoleOrPermissionMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  $permissionOrRole  Nama permission (contoh: "content.create") atau role ("manager")
     */
    public function handle(Request $request, Closure $next, string $permissionOrRole): Response
    {
        $user = $request->user();

        if (!$user) {
            return ApiResponse::error(
                message: 'Pengguna belum terautentikasi.',
                statusCode: 401,
                errorCode: 'ERR_UNAUTHENTICATED'
            );
        }

        // Super Admin memiliki akses mutlak
        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        $companyId = App::bound('current_company_id') ? App::make('current_company_id') : null;

        if (!$companyId) {
            return ApiResponse::error(
                message: 'Konteks workspace perusahaan belum ditentukan.',
                statusCode: 400,
                errorCode: 'ERR_MISSING_COMPANY_CONTEXT'
            );
        }

        // Periksa apakah user memiliki permission atau role tersebut di company aktif
        if (!$user->hasPermissionOrRole($permissionOrRole, $companyId)) {
            return ApiResponse::error(
                message: "Akses ditolak. Anda tidak memiliki wewenang: {$permissionOrRole}.",
                statusCode: 403,
                errorCode: 'ERR_FORBIDDEN_INSUFFICIENT_PERMISSIONS'
            );
        }

        return $next($request);
    }
}
