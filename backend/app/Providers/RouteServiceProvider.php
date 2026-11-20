<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // Throttle login attempts to mitigate brute-force attacks (5 per minute)
        RateLimiter::for('login', function (Request $request) {
            $key = ($request->input('email') ?: 'guest') . '|' . $request->ip();
            return Limit::perMinute(5)->by($key);
        });

        // Throttle AI generation requests per company to prevent quota draining / abuse (20 per minute)
        RateLimiter::for('ai_generation', function (Request $request) {
            $companyId = $request->header('X-Company-ID') ?: ($request->user()?->id ?: $request->ip());
            return Limit::perMinute(20)->by($companyId);
        });

        // Rate limiter for payment webhooks
        RateLimiter::for('webhooks', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip());
        });

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
