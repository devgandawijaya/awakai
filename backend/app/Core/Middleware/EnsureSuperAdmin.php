<?php

namespace App\Core\Middleware;

use App\Core\Responses\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    /**
     * Memastikan hanya akun dengan peran 'super_admin' yang dapat mengakses rute Control Plane.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return ApiResponse::error(
                message: 'Autentikasi diperlukan.',
                statusCode: 401,
                errorCode: 'ERR_UNAUTHENTICATED'
            );
        }

        if (!$user->isSuperAdmin()) {
            return ApiResponse::error(
                message: 'Akses ditolak. Fitur ini khusus untuk Super Administrator platform.',
                statusCode: 403,
                errorCode: 'ERR_FORBIDDEN_SUPER_ADMIN_ONLY'
            );
        }

        return $next($request);
    }
}
