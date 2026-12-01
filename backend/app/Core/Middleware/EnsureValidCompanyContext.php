<?php

namespace App\Core\Middleware;

use App\Core\Responses\ApiResponse;
use App\Modules\Company\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class EnsureValidCompanyContext
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $companyId = $request->header('X-Company-ID');

        if (empty($companyId)) {
            return ApiResponse::error(
                message: 'Header X-Company-ID wajib disertakan untuk mengakses sumber daya workspace perusahaan.',
                statusCode: 400,
                errorCode: 'ERR_MISSING_COMPANY_CONTEXT'
            );
        }

        $user = $request->user();

        if (!$user) {
            return ApiResponse::error(
                message: 'Pengguna belum terautentikasi.',
                statusCode: 401,
                errorCode: 'ERR_UNAUTHENTICATED'
            );
        }

        // Cek apakah user adalah Super Admin (dapat mengakses konteks company apa pun)
        if ($user->isSuperAdmin()) {
            $company = Company::find($companyId);
            if (!$company) {
                return ApiResponse::error(
                    message: 'Perusahaan dengan ID tersebut tidak ditemukan.',
                    statusCode: 404,
                    errorCode: 'ERR_COMPANY_NOT_FOUND'
                );
            }

            App::instance('current_company_id', $companyId);
            $request->attributes->set('current_company', $company);
            return $next($request);
        }

        // Cek keanggotaan aktif user dan status aktif perusahaan
        $membership = $user->companies()
            ->where('companies.id', $companyId)
            ->where('companies.status', 'active')
            ->wherePivot('status', 'active')
            ->first();

        if (!$membership) {
            $isSuspended = Company::where('id', $companyId)->where('status', '!=', 'active')->exists();
            if ($isSuspended) {
                return ApiResponse::error(
                    message: 'Workspace perusahaan ini sedang ditangguhkan (suspended). Hubungi administrator.',
                    statusCode: 403,
                    errorCode: 'ERR_COMPANY_SUSPENDED'
                );
            }

            return ApiResponse::error(
                message: 'Akses ditolak. Anda tidak memiliki izin untuk mengakses workspace perusahaan ini.',
                statusCode: 403,
                errorCode: 'ERR_UNAUTHORIZED_COMPANY_ACCESS'
            );
        }

        // Bind company_id ke Service Container agar terbaca oleh CompanyScope dan Model Traits
        App::instance('current_company_id', $companyId);
        $request->attributes->set('current_company', $membership);

        return $next($request);
    }
}
