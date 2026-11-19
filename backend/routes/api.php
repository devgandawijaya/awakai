<?php

use App\Core\Responses\ApiResponse;
use App\Modules\AI\Controllers\AIController;
use App\Modules\Analytics\Controllers\AnalyticsController;
use App\Modules\Approval\Controllers\ApprovalController;
use App\Modules\Auth\Controllers\AuthController;
use App\Modules\Brand\Controllers\BrandController;
use App\Modules\Calendar\Controllers\CalendarController;
use App\Modules\Company\Controllers\CompanyController;
use App\Modules\Content\Controllers\ContentPostController;
use App\Modules\Media\Controllers\MediaController;
use App\Modules\Notification\Controllers\NotificationController;
use App\Modules\Publishing\Controllers\PublishingController;
use App\Modules\Social\Controllers\SocialAccountController;
use App\Modules\Social\Controllers\SocialOAuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| AwakAi SaaS REST API Routes (Version 1)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {

    // Healthcheck endpoint
    Route::get('/health', function () {
        return ApiResponse::success([
            'status' => 'healthy',
            'timestamp' => now()->toIso8601String(),
            'version' => '1.0.0',
        ], 'AwakAi API Gateway is running smoothly.');
    });

    // Public Authentication Endpoints
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
    });

    // Public OAuth Callback from third-party social providers
    Route::get('/social/oauth/{platform}/callback', [SocialOAuthController::class, 'callback']);

    // Authenticated Global Routes (Stateless Sanctum Bearer Token)
    Route::middleware('auth:sanctum')->group(function () {
        Route::prefix('auth')->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::post('/switch-workspace', [AuthController::class, 'switchWorkspace']);
        });

        // Daftar perusahaan yang dapat diakses oleh user yang sedang login
        Route::get('/companies', [CompanyController::class, 'index']);

        // Tenant-Scoped Routes (Wajib Header: X-Company-ID & Terverifikasi Keanggotaan)
        Route::middleware('tenant.context')->group(function () {
            // Company & Quota Management
            Route::prefix('company')->group(function () {
                Route::get('/profile', [CompanyController::class, 'profile']);
                Route::put('/profile', [CompanyController::class, 'update']);
            });

            // Brand Management (Phase 2)
            Route::prefix('brands')->group(function () {
                Route::get('/', [BrandController::class, 'index']);
                Route::post('/', [BrandController::class, 'store']);
                Route::put('/{id}', [BrandController::class, 'update']);
                Route::delete('/{id}', [BrandController::class, 'destroy']);
            });

            // Media Asset Management & Pipeline (Phase 2)
            Route::prefix('media')->group(function () {
                Route::get('/assets', [MediaController::class, 'index']);
                Route::post('/upload', [MediaController::class, 'upload']);
                Route::get('/assets/{id}', [MediaController::class, 'show']);
                Route::delete('/{id}', [MediaController::class, 'destroy']);
                Route::get('/folders', [MediaController::class, 'folders']);
                Route::post('/folders', [MediaController::class, 'createFolder']);
            });

            Route::prefix('content')->group(function () {
                Route::get('/posts', [ContentPostController::class, 'index']);
                Route::post('/posts', [ContentPostController::class, 'store']);
                Route::get('/posts/{id}', [ContentPostController::class, 'show']);
                Route::delete('/posts/{id}', [ContentPostController::class, 'destroy']);
                Route::post('/posts/{id}/submit-approval', [ApprovalController::class, 'submitApproval']);
                Route::post('/posts/{id}/review', [ApprovalController::class, 'review']);
                Route::get('/posts/{id}/timeline', [ApprovalController::class, 'timeline']);
                Route::get('/posts/{id}/comments', [ApprovalController::class, 'getComments']);
                Route::post('/posts/{id}/comments', [ApprovalController::class, 'storeComment']);
            });

            // Approval Center Queue (Phase 6)
            Route::get('/approvals/pending', [ApprovalController::class, 'pending']);

            // Content Calendar & Drag-and-Drop Reschedule (Phase 2)
            Route::prefix('calendar')->group(function () {
                Route::get('/events', [CalendarController::class, 'events']);
                Route::patch('/posts/{id}/reschedule', [CalendarController::class, 'reschedule']);
            });

            // Social Media Integration Engine (Phase 3)
            Route::prefix('social')->group(function () {
                Route::get('/oauth/{platform}/redirect', [SocialOAuthController::class, 'redirect']);
                Route::get('/accounts', [SocialAccountController::class, 'index']);
                Route::post('/accounts/telegram', [SocialAccountController::class, 'connectTelegram']);
                Route::post('/accounts/{id}/health-check', [SocialAccountController::class, 'healthCheck']);
                Route::delete('/accounts/{id}', [SocialAccountController::class, 'destroy']);
                Route::get('/guides', [SocialAccountController::class, 'guides']);
            });

            // Publishing Engine & Queue Execution (Phase 4)
            Route::prefix('publishing')->group(function () {
                Route::post('/publish-now', [PublishingController::class, 'publishNow']);
                Route::post('/jobs/{jobId}/retry', [PublishingController::class, 'retry']);
                Route::post('/jobs/{jobId}/cancel', [PublishingController::class, 'cancel']);
                Route::get('/jobs', [PublishingController::class, 'index']);
                Route::get('/jobs/{id}', [PublishingController::class, 'show']);
                Route::get('/stats', [PublishingController::class, 'stats']);
            });

            // AI Content Studio (Phase 5)
            Route::prefix('ai')->group(function () {
                Route::post('/generate/caption', [AIController::class, 'generateCaption']);
                Route::post('/generate/hashtags', [AIController::class, 'generateHashtags']);
                Route::post('/generate/ideas', [AIController::class, 'generateIdeas']);
                Route::post('/generate/script', [AIController::class, 'generateScript']);
                Route::post('/generate/repurpose', [AIController::class, 'repurpose']);
                Route::get('/models', [AIController::class, 'models']);
                Route::get('/credits', [AIController::class, 'credits']);
            });

            // Multi-Channel Notifications (Phase 6)
            Route::prefix('notifications')->group(function () {
                Route::get('/', [NotificationController::class, 'index']);
                Route::post('/{id}/read', [NotificationController::class, 'markAsRead']);
                Route::post('/read-all', [NotificationController::class, 'markAllAsRead']);
                Route::get('/preferences', [NotificationController::class, 'getPreferences']);
                Route::put('/preferences', [NotificationController::class, 'updatePreferences']);
            });

            // Analytics & Reporting Engine (Phase 7)
            Route::prefix('analytics')->group(function () {
                Route::get('/overview', [AnalyticsController::class, 'overview']);
                Route::get('/platforms', [AnalyticsController::class, 'platforms']);
                Route::get('/time-series', [AnalyticsController::class, 'timeSeries']);
                Route::get('/top-posts', [AnalyticsController::class, 'topPosts']);
                Route::get('/reports', [AnalyticsController::class, 'reports']);
                Route::post('/reports/generate', [AnalyticsController::class, 'generateReport']);
                Route::get('/reports/{id}/download', [AnalyticsController::class, 'downloadReport']);
                Route::post('/export/pdf', [AnalyticsController::class, 'exportPdf']);
                Route::post('/export/excel', [AnalyticsController::class, 'exportExcel']);
                Route::post('/sync-now', [AnalyticsController::class, 'syncNow']);
            });
        });
    });
});
