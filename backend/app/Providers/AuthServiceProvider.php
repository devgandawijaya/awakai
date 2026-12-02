<?php

namespace App\Providers;

use App\Core\Policies\BrandPolicy;
use App\Core\Policies\ContentPostPolicy;
use App\Core\Policies\MediaAssetPolicy;
use App\Modules\Brand\Models\Brand;
use App\Modules\Content\Models\ContentPost;
use App\Modules\Media\Models\MediaAsset;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     */
    protected $policies = [
        Brand::class => BrandPolicy::class,
        ContentPost::class => ContentPostPolicy::class,
        MediaAsset::class => MediaAssetPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();

        // Super Admin memiliki otorisasi bypass global
        Gate::before(function ($user, $ability) {
            if ($user->isSuperAdmin()) {
                return true;
            }
        });
    }
}
