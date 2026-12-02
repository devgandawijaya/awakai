<?php

namespace App\Core;

use Illuminate\Foundation\Http\Kernel as BaseHttpKernel;

class HttpKernel extends BaseHttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     */
    protected $middleware = [
        \Illuminate\Http\Middleware\HandleCors::class,
        \App\Core\Middleware\SecurityHeadersMiddleware::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
    ];

    /**
     * The application's route middleware groups.
     */
    protected $middlewareGroups = [
        'web' => [
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],

        'api' => [
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],
    ];

    /**
     * The application's middleware aliases.
     */
    protected $middlewareAliases = [
        'auth' => \Illuminate\Auth\Middleware\Authenticate::class,
        'auth.sanctum' => \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'tenant.context' => \App\Core\Middleware\EnsureValidCompanyContext::class,
        'tenant.quota' => \App\Core\Middleware\CheckTenantQuota::class,
        'super.admin' => \App\Core\Middleware\EnsureSuperAdmin::class,
        'role.permission' => \App\Core\Middleware\RoleOrPermissionMiddleware::class,
    ];
}
