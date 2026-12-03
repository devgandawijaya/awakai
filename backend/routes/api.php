<?php

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\OpenApiController;
use App\Modules\Admin\Controllers\AdminController;
use App\Modules\AI\Controllers\AIController;
use App\Modules\AI\Controllers\AIAgentController;
use App\Modules\AI\Controllers\AIProviderController;
use App\Modules\Analytics\Controllers\AnalyticsController;
use App\Modules\Approval\Controllers\ApprovalController;
use App\Modules\Automation\Controllers\AutomationController;
use App\Modules\Auth\Controllers\AuthController;
use App\Modules\Billing\Controllers\BillingController;
use App\Modules\Billing\Controllers\PaymentWebhookController;
use App\Modules\Brand\Controllers\BrandController;
use App\Modules\Calendar\Controllers\CalendarController;
use App\Modules\CMS\Controllers\CmsLandingController;
use App\Modules\Company\Controllers\CompanyController;
use App\Modules\Content\Controllers\ContentPostController;
use App\Modules\Media\Controllers\MediaController;
use App\Modules\Notification\Controllers\NotificationController;
use App\Modules\Publishing\Controllers\PublishingController;
use App\Modules\RBAC\Controllers\TeamController;
use App\Modules\Social\Controllers\SocialAccountController;
use App\Modules\Social\Controllers\SocialOAuthController;
use App\Modules\Social\Controllers\SocialOAuthCredentialController;
use App\Modules\Strategy\Controllers\StrategyController;
use App\Modules\Support\Controllers\TenantTicketController;
use App\Modules\VideoClipper\Controllers\VideoClipperController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| AwakAi SaaS REST API Routes (Version 1)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {

    // Healthcheck & OpenAPI Specification
    Route::get('/health', function () {
        return ApiResponse::success([
            'status' => 'healthy',
            'timestamp' => now()->toIso8601String(),
            'version' => '1.0.0',
        ], 'AwakAi API Gateway is running smoothly.');
    });
    Route::get('/openapi.json', [OpenApiController::class, 'spec']);

    // Public Authentication Endpoints
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('/reset-password', [AuthController::class, 'resetPassword']);
    });

    // Public OAuth Callback from third-party social providers
    Route::get('/social/oauth/{platform}/callback', [SocialOAuthController::class, 'callback']);

    // Public Payment Gateway Webhooks (Midtrans, Xendit, Stripe)
    Route::post('/billing/webhook/{gateway}', [PaymentWebhookController::class, 'handle'])->middleware('throttle:webhooks');

    // Public Dynamic Landing Page CMS & Blogs
    Route::get('/cms/landing', [CmsLandingController::class, 'index']);
    Route::get('/cms/blogs', [CmsLandingController::class, 'blogs']);
    Route::post('/cms/contact', [CmsLandingController::class, 'submitContact']);

    // Authenticated Global Routes (Stateless Sanctum Bearer Token)
    Route::middleware('auth:sanctum')->group(function () {
        Route::prefix('auth')->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
            Route::put('/profile', [AuthController::class, 'updateProfile']);
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::post('/switch-workspace', [AuthController::class, 'switchWorkspace']);
            Route::get('/sessions', [AuthController::class, 'sessions']);
            Route::delete('/sessions/{id}', [AuthController::class, 'revokeSession']);
            Route::get('/login-history', [AuthController::class, 'loginHistory']);
        });

        // Daftar perusahaan yang dapat diakses oleh user yang sedang login
        Route::get('/companies', [CompanyController::class, 'index']);

        // Tenant-Scoped Routes (Wajib Header: X-Company-ID & Terverifikasi Keanggotaan)
        Route::middleware('tenant.context')->group(function () {
            // Company & Quota Management
            Route::prefix('company')->group(function () {
                Route::get('/profile', [CompanyController::class, 'profile']);
                Route::put('/profile', [CompanyController::class, 'update'])->middleware('role.permission:company.update');
                Route::get('/audit-logs', [CompanyController::class, 'auditLogs'])->middleware('role.permission:company.view_audit_logs');
                Route::get('/ai-settings', [AuthController::class, 'getAiSettings']);
                Route::put('/ai-settings', [AuthController::class, 'updateAiSettings'])->middleware('role.permission:company.update');
            });

            // Team & Member Management (RBAC)
            Route::prefix('team')->group(function () {
                Route::get('/members', [TeamController::class, 'index']);
                Route::post('/members/invite', [TeamController::class, 'invite'])->middleware('role.permission:team.invite');
                Route::put('/members/{userId}/role', [TeamController::class, 'updateRole'])->middleware('role.permission:team.update_role');
                Route::delete('/members/{userId}', [TeamController::class, 'remove'])->middleware('role.permission:team.remove_member');
                Route::get('/roles', [TeamController::class, 'roles']);
            });

            // Brand Management (Phase 2)
            Route::prefix('brands')->group(function () {
                Route::get('/', [BrandController::class, 'index']);
                Route::post('/', [BrandController::class, 'store'])->middleware('tenant.quota:brands');
                Route::put('/{id}', [BrandController::class, 'update']);
                Route::delete('/{id}', [BrandController::class, 'destroy']);
            });

            // Media Asset Management & Pipeline (Phase 2)
            Route::prefix('media')->group(function () {
                Route::get('/assets', [MediaController::class, 'index']);
                Route::post('/upload', [MediaController::class, 'upload'])->middleware('tenant.quota:storage');
                Route::get('/assets/{id}', [MediaController::class, 'show']);
                Route::delete('/{id}', [MediaController::class, 'destroy']);
                Route::get('/folders', [MediaController::class, 'folders']);
                Route::post('/folders', [MediaController::class, 'createFolder']);
            });

            Route::prefix('content')->group(function () {
                Route::get('/posts', [ContentPostController::class, 'index']);
                Route::post('/posts', [ContentPostController::class, 'store']);
                Route::get('/posts/{id}', [ContentPostController::class, 'show']);
                Route::put('/posts/{id}', [ContentPostController::class, 'update']);
                Route::delete('/posts/{id}', [ContentPostController::class, 'destroy']);
                Route::get('/posts/{id}/versions', [ContentPostController::class, 'versions']);
                Route::post('/posts/{id}/versions/{versionId}/restore', [ContentPostController::class, 'restoreVersion']);
                Route::get('/categories', [ContentPostController::class, 'categories']);
                Route::post('/categories', [ContentPostController::class, 'storeCategory']);
                Route::get('/tags', [ContentPostController::class, 'tags']);
                Route::post('/tags', [ContentPostController::class, 'storeTag']);
                Route::get('/templates', [ContentPostController::class, 'templates']);
                Route::post('/templates', [ContentPostController::class, 'storeTemplate']);
                Route::delete('/templates/{id}', [ContentPostController::class, 'destroyTemplate']);
                Route::post('/posts/{id}/submit-approval', [ApprovalController::class, 'submitApproval']);
                Route::post('/posts/{id}/approve', [ContentPostController::class, 'approve']);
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
                Route::get('/platforms', [SocialAccountController::class, 'platforms']);
                Route::get('/oauth-credentials', [SocialOAuthCredentialController::class, 'index'])->middleware('role.permission:social.view');
                Route::put('/oauth-credentials/{platform}', [SocialOAuthCredentialController::class, 'upsert'])->middleware('role.permission:social.connect');
                Route::delete('/oauth-credentials/{platform}', [SocialOAuthCredentialController::class, 'destroy'])->middleware('role.permission:social.connect');
                Route::get('/oauth/{platform}/redirect', [SocialOAuthController::class, 'redirect']);
                Route::get('/accounts', [SocialAccountController::class, 'index']);
                Route::post('/accounts/telegram', [SocialAccountController::class, 'connectTelegram'])->middleware('tenant.quota:social_accounts');
                Route::get('/accounts/{id}/boards', [SocialAccountController::class, 'boards']);
                Route::post('/accounts/{id}/health-check', [SocialAccountController::class, 'healthCheck']);
                Route::delete('/accounts/{id}', [SocialAccountController::class, 'destroy']);
                Route::get('/guides', [SocialAccountController::class, 'guides']);
            });

            // Publishing Engine & Queue Execution (Phase 4)
            Route::prefix('publishing')->group(function () {
                Route::post('/publish-now', [PublishingController::class, 'publishNow'])->middleware('tenant.quota:posts');
                Route::post('/jobs/{jobId}/retry', [PublishingController::class, 'retry']);
                Route::post('/jobs/{jobId}/cancel', [PublishingController::class, 'cancel']);
                Route::get('/jobs', [PublishingController::class, 'index']);
                Route::get('/jobs/{id}', [PublishingController::class, 'show']);
                Route::get('/stats', [PublishingController::class, 'stats']);
            });

            // AI Content Studio, BYOK Providers & AI Agents
            Route::prefix('ai')->middleware('throttle:ai_generation')->group(function () {
                Route::post('/generate/caption', [AIController::class, 'generateCaption']);
                Route::post('/generate/hashtags', [AIController::class, 'generateHashtags']);
                Route::post('/generate/ideas', [AIController::class, 'generateIdeas']);
                Route::post('/generate/script', [AIController::class, 'generateScript']);
                Route::post('/generate/repurpose', [AIController::class, 'repurpose']);
                Route::post('/generate/rewrite', [AIController::class, 'generateRewrite']);
                Route::post('/generate/image-prompt', [AIController::class, 'generateImagePrompt']);
                Route::post('/generate/image', [AIController::class, 'generateImage']);
                Route::post('/generate/from-url', [AIController::class, 'generateFromUrl']);
                Route::post('/generate/from-video', [AIController::class, 'generateFromVideo']);
                Route::get('/video-jobs/{jobId}', [AIController::class, 'videoJobStatus']);
                Route::get('/models', [AIController::class, 'models']);
                Route::get('/credits', [AIController::class, 'credits']);

                Route::get('/providers', [AIProviderController::class, 'index']);
                Route::post('/providers', [AIProviderController::class, 'store']);
                Route::put('/providers/{id}', [AIProviderController::class, 'update']);
                Route::delete('/providers/{id}', [AIProviderController::class, 'destroy']);
                Route::post('/providers/{id}/test', [AIProviderController::class, 'testConnection']);
                Route::post('/providers/{id}/set-default', [AIProviderController::class, 'setDefault']);
                Route::get('/usage-logs', [AIProviderController::class, 'usageLogs']);

                Route::get('/agents', [AIAgentController::class, 'index']);
                Route::post('/agents', [AIAgentController::class, 'store']);
                Route::get('/agents/{id}', [AIAgentController::class, 'show']);
                Route::put('/agents/{id}', [AIAgentController::class, 'update']);
                Route::delete('/agents/{id}', [AIAgentController::class, 'destroy']);
                Route::post('/agents/{id}/execute', [AIAgentController::class, 'execute']);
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
                Route::get('/overview', [AnalyticsController::class, 'overview'])->middleware('role.permission:analytics.view');
                Route::get('/platforms', [AnalyticsController::class, 'platforms'])->middleware('role.permission:analytics.view');
                Route::get('/time-series', [AnalyticsController::class, 'timeSeries'])->middleware('role.permission:analytics.view');
                Route::get('/top-posts', [AnalyticsController::class, 'topPosts'])->middleware('role.permission:analytics.view');
                Route::get('/reports', [AnalyticsController::class, 'reports'])->middleware('role.permission:analytics.view');
                Route::post('/reports/generate', [AnalyticsController::class, 'generateReport'])->middleware('role.permission:analytics.export');
                Route::get('/reports/{id}/download', [AnalyticsController::class, 'downloadReport'])->middleware('role.permission:analytics.export');
                Route::post('/export/pdf', [AnalyticsController::class, 'exportPdf'])->middleware('role.permission:analytics.export');
                Route::post('/export/excel', [AnalyticsController::class, 'exportExcel'])->middleware('role.permission:analytics.export');
                Route::post('/sync-now', [AnalyticsController::class, 'syncNow'])->middleware('role.permission:analytics.view');
                Route::get('/accounts', [AnalyticsController::class, 'accounts'])->middleware('role.permission:analytics.view');
                Route::post('/insights', [AnalyticsController::class, 'aiInsights'])->middleware('role.permission:analytics.view');
            });

            // AI Content Strategy Planner
            Route::prefix('strategy')->group(function () {
                Route::get('/', [StrategyController::class, 'index']);
                Route::post('/generate', [StrategyController::class, 'generate']);
                Route::delete('/{id}', [StrategyController::class, 'destroy']);
                Route::post('/items/{itemId}/promote', [StrategyController::class, 'promoteItem']);
            });

            // SaaS Subscription, Quota & Billing Engine (Phase 8)
            Route::prefix('billing')->group(function () {
                Route::get('/plans', [BillingController::class, 'plans']);
                Route::get('/subscription', [BillingController::class, 'subscription']);
                Route::post('/checkout', [BillingController::class, 'checkout']);
                Route::post('/sandbox-confirm', [BillingController::class, 'sandboxConfirm']);
                Route::post('/cancel', [BillingController::class, 'cancel']);
                Route::get('/invoices', [BillingController::class, 'invoices']);
                Route::get('/invoices/{id}/download', [BillingController::class, 'downloadInvoice']);
            });

            // Tenant Support Tickets / Helpdesk (Phase 9 & 15)
            Route::prefix('tickets')->group(function () {
                Route::get('/', [TenantTicketController::class, 'index']);
                Route::post('/', [TenantTicketController::class, 'store']);
                Route::get('/{id}', [TenantTicketController::class, 'show']);
                Route::post('/{id}/reply', [TenantTicketController::class, 'reply']);
            });

            // Knowledge Base & Documentation (Phase 15)
            Route::prefix('knowledge')->group(function () {
                Route::get('/articles', [TenantTicketController::class, 'knowledgeArticles']);
                Route::get('/articles/{slug}', [TenantTicketController::class, 'showArticle']);
            });

            // Asynchronous AI Video Clipper Pipeline
            Route::prefix('video-clipper')->group(function () {
                Route::get('/jobs', [VideoClipperController::class, 'index']);
                Route::post('/jobs', [VideoClipperController::class, 'store']);
                Route::get('/jobs/{id}', [VideoClipperController::class, 'show']);
                Route::delete('/jobs/{id}', [VideoClipperController::class, 'destroy']);
                Route::put('/clips/{clipId}', [VideoClipperController::class, 'updateClip']);
                Route::post('/clips/{clipId}/save-to-library', [VideoClipperController::class, 'saveToLibrary']);
            });

            // Autonomous AI Automation Engine
            Route::prefix('automations')->group(function () {
                Route::get('/', [AutomationController::class, 'index']);
                Route::post('/', [AutomationController::class, 'store']);
                Route::put('/{id}', [AutomationController::class, 'update']);
                Route::delete('/{id}', [AutomationController::class, 'destroy']);
                Route::post('/{id}/pause', [AutomationController::class, 'pause']);
                Route::post('/{id}/resume', [AutomationController::class, 'resume']);
                Route::post('/{id}/stop', [AutomationController::class, 'stop']);
                Route::post('/{id}/trigger', [AutomationController::class, 'trigger']);
                Route::post('/emergency-stop', [AutomationController::class, 'emergencyStopAll']);
                Route::get('/executions', [AutomationController::class, 'executions']);
            });
        });

        // Super Admin Control Plane (Phase 9) - Global platform-wide access
        Route::prefix('admin')->middleware('super.admin')->group(function () {
            Route::get('/kpis', [AdminController::class, 'kpis']);
            Route::get('/companies', [AdminController::class, 'companies']);
            Route::put('/companies/{id}/status', [AdminController::class, 'updateCompanyStatus']);
            Route::put('/companies/{id}/quota', [AdminController::class, 'overrideCompanyQuota']);
            Route::get('/system/health', [AdminController::class, 'systemHealth']);
            Route::put('/oauth-credentials/{platform}', [AdminController::class, 'updateMasterCredentials']);
            Route::get('/ai-providers', [AdminController::class, 'aiProviders']);
            Route::put('/ai-providers/{provider}', [AdminController::class, 'updateAiProvider']);
            Route::get('/feature-flags', [AdminController::class, 'featureFlags']);
            Route::put('/feature-flags/{name}', [AdminController::class, 'toggleFeatureFlag']);
            Route::get('/tickets', [AdminController::class, 'tickets']);
            Route::post('/tickets/{id}/reply', [AdminController::class, 'replyTicket']);
            Route::put('/tickets/{id}/status', [AdminController::class, 'updateTicketStatus']);
            Route::get('/cms/sections', [AdminController::class, 'cmsSections']);
            Route::put('/cms/sections/{key}', [AdminController::class, 'updateCmsSection']);
            Route::get('/audit-logs', [AdminController::class, 'auditLogs']);
            Route::get('/queue-jobs', [AdminController::class, 'queueJobs']);
            Route::post('/queue-jobs/{id}/retry', [AdminController::class, 'retryQueueJob']);
            Route::get('/system-settings', [AdminController::class, 'systemSettings']);
            Route::put('/system-settings', [AdminController::class, 'updateSystemSetting']);
        });
    });
});
