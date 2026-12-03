<?php

namespace App\Modules\Admin\Services;

use App\Modules\AI\Models\AiCredit;
use App\Modules\AI\Models\AiModel;
use App\Modules\AI\Models\AiProvider;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Models\UsageQuota;
use App\Modules\Publishing\Models\PublishingJob;
use App\Modules\Social\Models\IntegrationCredential;
use App\Modules\Social\Models\SocialPlatform;
use App\Modules\Support\Models\SupportTicket;
use Carbon\Carbon;
use Exception;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;

class SuperAdminService
{
    /**
     * Mengambil metrik global seluruh sistem (SaaS KPIs).
     */
    public function getGlobalKpis(): array
    {
        $totalTenants = Company::count();
        $totalUsers = User::count();
        $totalPublishedPosts = PublishingJob::where('status', 'success')->count();

        // Estimasi Monthly Recurring Revenue (MRR) dari invoice lunas 30 hari terakhir
        $mrr = (float) Invoice::where('status', 'paid')
            ->where('created_at', '>=', Carbon::now()->subDays(30))
            ->sum('total_amount');

        // Total token/kredit AI terpakai di seluruh platform
        $totalAiCreditsUsed = (int) AiCredit::sum('total_used_credits');

        // Tiket bantuan yang butuh perhatian staf
        $pendingTickets = SupportTicket::whereIn('status', ['open', 'in_progress'])->count();

        // Hitung pertumbuhan tenant aktual 30 hari terakhir vs 30 hari sebelumnya
        $currentMonthTenants = Company::where('created_at', '>=', Carbon::now()->subDays(30))->count();
        $prevMonthTenants = Company::whereBetween('created_at', [
            Carbon::now()->subDays(60),
            Carbon::now()->subDays(30),
        ])->count();

        if ($prevMonthTenants > 0) {
            $growthRate = round((($currentMonthTenants - $prevMonthTenants) / $prevMonthTenants) * 100, 1);
        } elseif ($totalTenants > $currentMonthTenants && ($totalTenants - $currentMonthTenants) > 0) {
            $growthRate = round(($currentMonthTenants / ($totalTenants - $currentMonthTenants)) * 100, 1);
        } else {
            $growthRate = $currentMonthTenants > 0 ? 100.0 : 0.0;
        }

        return [
            'total_tenants' => $totalTenants,
            'total_users' => $totalUsers,
            'total_published_posts' => $totalPublishedPosts,
            'mrr' => $mrr,
            'arr' => $mrr * 12,
            'total_ai_credits_used' => $totalAiCreditsUsed,
            'pending_tickets' => $pendingTickets,
            'growth_rate' => $growthRate,
        ];
    }

    /**
     * Daftar seluruh perusahaan / tenant dengan filter pencarian dan pagination.
     */
    public function getCompaniesList(array $filters): LengthAwarePaginator
    {
        $query = Company::query()
            ->with(['quota', 'users'])
            ->withCount(['users', 'quota']);

        if (!empty($filters['search'])) {
            $search = strtolower(trim((string) $filters['search']));
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])
                  ->orWhereRaw('LOWER(slug) LIKE ?', ["%{$search}%"]);
            });
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->orderByDesc('created_at')->paginate($filters['per_page'] ?? 15);
    }

    /**
     * Memperbarui status tenant (active, suspended).
     */
    public function updateCompanyStatus(string $companyId, string $status): Company
    {
        $company = Company::findOrFail($companyId);
        $company->update(['status' => $status]);

        return $company;
    }

    /**
     * Melakukan override batas kuota secara manual untuk tenant tertentu.
     */
    public function overrideCompanyQuota(string $companyId, array $data): UsageQuota
    {
        $quota = UsageQuota::firstOrCreate(['company_id' => $companyId]);
        
        $quota->update(array_filter([
            'used_brands' => isset($data['used_brands']) ? (int) $data['used_brands'] : null,
            'used_social_accounts' => isset($data['used_social_accounts']) ? (int) $data['used_social_accounts'] : null,
            'used_team_members' => isset($data['used_team_members']) ? (int) $data['used_team_members'] : null,
            'used_monthly_posts' => isset($data['used_monthly_posts']) ? (int) $data['used_monthly_posts'] : null,
            'used_storage_bytes' => isset($data['used_storage_bytes']) ? (int) $data['used_storage_bytes'] : null,
        ], fn($v) => !is_null($v)));

        return $quota;
    }

    /**
     * Memeriksa status kesehatan infrastruktur sistem (PostgreSQL, Redis, Storage, Workers).
     */
    public function getSystemHealth(): array
    {
        // 1. Database PostgreSQL
        $dbStatus = 'healthy';
        $dbLatency = 0;
        try {
            $start = microtime(true);
            DB::select('SELECT 1');
            $dbLatency = round((microtime(true) - $start) * 1000, 2);
        } catch (Exception $e) {
            $dbStatus = 'down: ' . $e->getMessage();
        }

        // 2. Redis Cache & Horizon
        $redisStatus = 'healthy';
        $redisLatency = 0;
        try {
            $start = microtime(true);
            Redis::ping();
            $redisLatency = round((microtime(true) - $start) * 1000, 2);
        } catch (Exception) {
            $redisStatus = 'down (Redis offline or mock in fallback)';
        }

        // 3. Object Storage
        $storageStatus = 'healthy';
        try {
            Storage::disk('local')->put('.healthcheck', 'ok');
            Storage::disk('local')->delete('.healthcheck');
        } catch (Exception $e) {
            $storageStatus = 'down: ' . $e->getMessage();
        }

        // 4. Background Workers & Queues
        $activeQueues = [
            'queue:publish-instagram',
            'queue:publish-facebook',
            'queue:publish-youtube',
            'queue:publish-tiktok',
            'queue:publish-linkedin',
            'queue:publish-telegram',
            'queue:publish-x',
            'queue:publish-pinterest',
            'queue:media-processing',
            'queue:media-clipping',
            'queue:ai-automation',
        ];

        $pendingJobsCount = PublishingJob::whereIn('status', ['queued', 'processing'])->count();
        $failedJobsCount = PublishingJob::where('status', 'failed')->count();
        $workerStatus = $redisStatus === 'healthy' ? 'operational' : 'degraded';

        return [
            'database' => [
                'status' => $dbStatus,
                'latency_ms' => $dbLatency,
                'engine' => config('database.default', 'pgsql'),
            ],
            'redis' => [
                'status' => $redisStatus,
                'latency_ms' => $redisLatency,
                'service' => 'Redis & Laravel Queue',
            ],
            'storage' => [
                'status' => $storageStatus,
                'driver' => config('filesystems.default', 'local'),
            ],
            'workers' => [
                'status' => $workerStatus,
                'active_queues_count' => count($activeQueues),
                'pending_jobs_count' => $pendingJobsCount,
                'failed_jobs_count' => $failedJobsCount,
                'queues' => $activeQueues,
            ],
            'timestamp' => Carbon::now()->toIso8601String(),
        ];
    }

    /**
     * Menyimpan Client ID & Secret terenkripsi AES-256 untuk platform OAuth global.
     */
    public function updateMasterCredentials(string $platformCode, array $data): IntegrationCredential
    {
        $platform = SocialPlatform::where('code', $platformCode)->firstOrFail();

        return IntegrationCredential::updateOrCreate(
            ['company_id' => null, 'platform_id' => $platform->id],
            [
                'client_id' => $data['client_id'],
                'encrypted_client_secret' => Crypt::encryptString($data['client_secret']),
                'app_id' => $data['app_id'] ?? null,
                'redirect_url' => $data['redirect_uri'] ?? url("/api/v1/social/oauth/{$platformCode}/callback"),
                'environment' => $data['environment'] ?? 'production',
                'is_active' => true,
            ]
        );
    }

    /**
     * Mengambil daftar seluruh master AI Provider beserta model dan status key-nya.
     */
    public function getAiProviders(): array
    {
        $providers = AiProvider::with('models')->get();

        return $providers->map(function ($p) {
            $nameLower = strtolower($p->name);
            $key = $p->getApiKey() ?: match ($nameLower) {
                'openai' => env('OPENAI_API_KEY'),
                'anthropic' => env('ANTHROPIC_API_KEY'),
                default => env('GEMINI_API_KEY'),
            };
            $hasKey = !empty($key) && !str_contains($key, 'mock') && !str_contains($key, 'demo');
            $maskedKey = $hasKey ? substr($key, 0, 7) . '...' . substr($key, -4) : null;

            return [
                'id' => $p->id,
                'name' => $p->name,
                'display_name' => match ($nameLower) {
                    'openai' => 'OpenAI GPT-4o',
                    'anthropic' => 'Anthropic Claude AI',
                    default => 'Google Gemini AI',
                },
                'api_base_url' => $p->api_base_url,
                'is_active' => (bool) $p->is_active,
                'has_api_key' => $hasKey,
                'api_key_masked' => $maskedKey,
                'models' => $p->models->map(fn($m) => [
                    'id' => $m->id,
                    'model_code' => $m->model_code,
                    'display_name' => $m->display_name,
                    'token_credit_ratio' => $m->token_credit_ratio,
                    'is_active' => (bool) $m->is_active,
                ]),
            ];
        })->toArray();
    }

    /**
     * Memperbarui konfigurasi master AI Provider & Model.
     */
    public function updateAiProvider(string $providerName, array $data): AiProvider
    {
        $provider = AiProvider::where('name', $providerName)->firstOrFail();

        $provider->update(array_filter([
            'api_base_url' => $data['api_base_url'] ?? null,
            'is_active' => isset($data['is_active']) ? (bool) $data['is_active'] : null,
        ], fn($v) => !is_null($v)));

        if (!empty($data['api_key'])) {
            $provider->setApiKey($data['api_key']);
            $provider->save();
        }

        if (!empty($data['models']) && is_array($data['models'])) {
            foreach ($data['models'] as $m) {
                AiModel::updateOrCreate(
                    ['provider_id' => $provider->id, 'model_code' => $m['model_code']],
                    [
                        'display_name' => $m['display_name'] ?? $m['model_code'],
                        'token_credit_ratio' => $m['token_credit_ratio'] ?? 1,
                        'is_active' => $m['is_active'] ?? true,
                    ]
                );
            }
        }

        return $provider->load('models');
    }

    /**
     * Global platform audit logs across all tenants for Super Admin inspection.
     */
    public function getGlobalAuditLogs(array $filters): LengthAwarePaginator
    {
        $query = \App\Modules\Company\Models\AuditLog::query()
            ->with(['company:id,name', 'actor:id,name,email'])
            ->orderByDesc('created_at');

        if (!empty($filters['company_id'])) {
            $query->where('company_id', $filters['company_id']);
        }
        if (!empty($filters['action'])) {
            $query->where('action', 'like', '%' . $filters['action'] . '%');
        }

        return $query->paginate((int) ($filters['per_page'] ?? 25));
    }

    /**
     * Global queue & publishing jobs monitor across tenants.
     */
    public function getGlobalQueueJobs(array $filters): LengthAwarePaginator
    {
        $query = PublishingJob::withoutGlobalScopes()
            ->with(['company:id,name', 'socialAccount:id,account_name,platform_id', 'post:id,title'])
            ->orderByDesc('created_at');

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->paginate((int) ($filters['per_page'] ?? 25));
    }

    /**
     * Retry a failed or stalled publishing job from Super Admin control plane.
     */
    public function retryQueueJob(string $jobId): PublishingJob
    {
        $job = PublishingJob::withoutGlobalScopes()->findOrFail($jobId);
        $job->update([
            'status' => 'queued',
            'attempt_count' => 0,
            'error_message' => null,
            'completed_at' => null,
            'scheduled_at' => Carbon::now(),
        ]);

        $queueName = $job->queue_name ?: 'publish-' . strtolower($job->socialAccount?->platform?->code ?? 'instagram');
        \App\Modules\Publishing\Jobs\PublishToSocialPlatformJob::dispatch($job->id)
            ->onQueue($queueName);

        return $job->fresh(['company:id,name', 'socialAccount:id,account_name,platform_id', 'post:id,title']);
    }

    public function getSystemSettings(): array
    {
        return \App\Modules\Admin\Models\SystemSetting::orderBy('key')->get()->toArray();
    }

    public function updateSystemSetting(string $key, mixed $value, ?string $description = null): \App\Modules\Admin\Models\SystemSetting
    {
        return \App\Modules\Admin\Models\SystemSetting::updateOrCreate(
            ['key' => $key],
            [
                'value' => is_array($value) ? $value : ['val' => $value],
                'description' => $description,
            ]
        );
    }
}
