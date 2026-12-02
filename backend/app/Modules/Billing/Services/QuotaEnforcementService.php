<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Company\Models\UsageQuota;
use App\Modules\Notification\Services\NotificationDispatcherService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class QuotaEnforcementService
{
    public function __construct(
        protected NotificationDispatcherService $notificationService
    ) {}

    /**
     * Ambil paket aktif saat ini untuk tenant perusahaan.
     * Jika belum berlangganan berbayar, gunakan paket 'free'.
     */
    public function getActivePlan(string $companyId): Plan
    {
        $subscription = Subscription::where('company_id', $companyId)
            ->where(function ($q) {
                $q->where('status', 'active')
                  ->orWhere(function ($q2) {
                      $q2->where('status', 'trialing')
                         ->whereDoesntHave('invoices', fn($inv) => $inv->where('status', 'pending'));
                  });
            })
            ->where('current_period_ends_at', '>=', Carbon::now())
            ->with('plan')
            ->latest()
            ->first();

        if ($subscription && $subscription->plan) {
            return $subscription->plan;
        }

        return Plan::where('code', 'free')->first() ?? Plan::firstOrCreate(
            ['code' => 'free'],
            [
                'name' => 'Free Tier',
                'max_brands' => 1,
                'max_social_accounts' => 3,
                'max_team_members' => 1,
                'monthly_post_limit' => 30,
                'storage_limit_bytes' => 1073741824,
                'monthly_ai_credits' => 5000,
            ]
        );
    }

    /**
     * Ambil atau buat snapshot kuota penggunaan tenant saat ini.
     */
    public function getUsage(string $companyId): UsageQuota
    {
        return UsageQuota::firstOrCreate(
            ['company_id' => $companyId],
            [
                'used_brands' => 0,
                'used_social_accounts' => 0,
                'used_team_members' => 1,
                'used_storage_bytes' => 0,
                'used_monthly_posts' => 0,
                'reset_at' => Carbon::now()->addMonth(),
            ]
        );
    }

    /**
     * Evaluasi batas kuota per fitur.
     */
    public function canCreateBrand(string $companyId): bool
    {
        $plan = $this->getActivePlan($companyId);
        $usage = $this->getUsage($companyId);

        return $usage->used_brands < $plan->max_brands;
    }

    public function canConnectSocialAccount(string $companyId): bool
    {
        $plan = $this->getActivePlan($companyId);
        $usage = $this->getUsage($companyId);

        return $usage->used_social_accounts < $plan->max_social_accounts;
    }

    public function canAddTeamMember(string $companyId): bool
    {
        $plan = $this->getActivePlan($companyId);
        $usage = $this->getUsage($companyId);

        return $usage->used_team_members < $plan->max_team_members;
    }

    public function canPublishPost(string $companyId): bool
    {
        $plan = $this->getActivePlan($companyId);
        $usage = $this->getUsage($companyId);

        return $usage->used_monthly_posts < $plan->monthly_post_limit;
    }

    public function canUseStorage(string $companyId, int $bytes): bool
    {
        $plan = $this->getActivePlan($companyId);
        $usage = $this->getUsage($companyId);

        return ($usage->used_storage_bytes + $bytes) <= $plan->storage_limit_bytes;
    }

    public function hasQuotaAvailable(string $companyId, string $resource): bool
    {
        return match ($resource) {
            'brands' => $this->canCreateBrand($companyId),
            'social_accounts' => $this->canConnectSocialAccount($companyId),
            'team_members' => $this->canAddTeamMember($companyId),
            'posts', 'monthly_posts' => $this->canPublishPost($companyId),
            default => true,
        };
    }

    /**
     * Hitung persentase pemakaian kuota dan picu notifikasi peringatan jika mencapai 80% atau 100%.
     */
    public function checkAndNotifyThresholds(string $companyId, string $feature, int $used, int $limit): void
    {
        if ($limit <= 0) return;

        $percentage = ($used / $limit) * 100;

        if ($percentage >= 100) {
            $this->notificationService->notifyTeamByRole(
                $companyId,
                ['owner', 'admin', 'company_owner', 'company_admin'],
                'quota_limit_reached',
                'Batas Kuota Tercapai!',
                "Pemakaian fitur [{$feature}] telah mencapai batas maksimal 100% ({$used}/{$limit}). Tingkatkan paket langganan Anda untuk melanjutkan.",
                ['feature' => $feature, 'action' => 'upgrade_plan']
            );
        } elseif ($percentage >= 80) {
            $this->notificationService->notifyTeamByRole(
                $companyId,
                ['owner', 'admin', 'company_owner', 'company_admin'],
                'quota_warning_80',
                'Peringatan Kuota (80%)',
                "Pemakaian fitur [{$feature}] telah mencapai {$used} dari batas {$limit} ({$percentage}%). Pertimbangkan untuk meng-upgrade paket Anda.",
                ['feature' => $feature, 'action' => 'view_billing']
            );
        }
    }

    // Helper increment & decrement pemakaian dengan pemantauan threshold
    public function incrementBrands(string $companyId): void
    {
        $usage = $this->getUsage($companyId);
        $usage->increment('used_brands');
        $plan = $this->getActivePlan($companyId);
        $this->checkAndNotifyThresholds($companyId, 'brands', $usage->used_brands, $plan->max_brands);
    }

    public function decrementBrands(string $companyId): void
    {
        $usage = $this->getUsage($companyId);
        if ($usage->used_brands > 0) {
            $usage->decrement('used_brands');
        }
    }

    public function incrementSocialAccounts(string $companyId): void
    {
        $usage = $this->getUsage($companyId);
        $usage->increment('used_social_accounts');
        $plan = $this->getActivePlan($companyId);
        $this->checkAndNotifyThresholds($companyId, 'social_accounts', $usage->used_social_accounts, $plan->max_social_accounts);
    }

    public function decrementSocialAccounts(string $companyId): void
    {
        $usage = $this->getUsage($companyId);
        if ($usage->used_social_accounts > 0) {
            $usage->decrement('used_social_accounts');
        }
    }

    public function incrementTeamMembers(string $companyId): void
    {
        $usage = $this->getUsage($companyId);
        $usage->increment('used_team_members');
        $plan = $this->getActivePlan($companyId);
        $this->checkAndNotifyThresholds($companyId, 'team_members', $usage->used_team_members, $plan->max_team_members);
    }

    public function decrementTeamMembers(string $companyId): void
    {
        $usage = $this->getUsage($companyId);
        if ($usage->used_team_members > 1) {
            $usage->decrement('used_team_members');
        }
    }

    public function incrementMonthlyPosts(string $companyId): void
    {
        $usage = $this->getUsage($companyId);
        $usage->increment('used_monthly_posts');
        $plan = $this->getActivePlan($companyId);
        $this->checkAndNotifyThresholds($companyId, 'monthly_posts', $usage->used_monthly_posts, $plan->monthly_post_limit);
    }

    public function addStorageBytes(string $companyId, int $bytes): void
    {
        $usage = $this->getUsage($companyId);
        $usage->increment('used_storage_bytes', $bytes);
        $plan = $this->getActivePlan($companyId);
        $this->checkAndNotifyThresholds($companyId, 'storage', $usage->used_storage_bytes, $plan->storage_limit_bytes);
    }

    public function removeStorageBytes(string $companyId, int $bytes): void
    {
        $usage = $this->getUsage($companyId);
        $usage->decrement('used_storage_bytes', min($usage->used_storage_bytes, $bytes));
    }
}
