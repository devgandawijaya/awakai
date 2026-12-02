<?php

namespace App\Modules\Company\Services;

use App\Modules\AI\Services\AICreditMeteringService;
use App\Modules\Billing\Services\QuotaEnforcementService;
use App\Modules\Company\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CompanyService
{
    public function __construct(
        protected QuotaEnforcementService $quotaService,
        protected AICreditMeteringService $aiCreditService
    ) {}

    /**
     * Catat aktivitas ke tabel audit_logs secara aman.
     */
    public static function recordAudit(
        string $companyId,
        ?string $actorUserId,
        string $action,
        string $targetEntity,
        ?string $targetId = null,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        try {
            DB::table('audit_logs')->insert([
                'id' => (string) Str::uuid(),
                'company_id' => $companyId,
                'actor_user_id' => $actorUserId,
                'action' => $action,
                'target_entity' => $targetEntity,
                'target_id' => $targetId,
                'old_values' => $oldValues ? json_encode($oldValues) : null,
                'new_values' => $newValues ? json_encode($newValues) : null,
                'ip_address' => request()?->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Jangan gagalkan operasi utama bila audit log gagal
        }
    }

    /**
     * Ambil profil detail dan kuota perusahaan aktif.
     */
    public function getCompanyProfile(string $companyId): array
    {
        $company = Company::with('quota')->findOrFail($companyId);
        $plan = $this->quotaService->getActivePlan($companyId);
        $usage = $this->quotaService->getUsage($companyId);

        // Ambil saldo kredit AI & provider aktif perusahaan
        $aiStatus = $this->aiCreditService->getBalance($companyId);

        return [
            'id' => $company->id,
            'name' => $company->name,
            'slug' => $company->slug,
            'logo_url' => $company->logo_url,
            'timezone' => $company->timezone,
            'default_language' => $company->default_language,
            'status' => $company->status,
            'plan' => [
                'code' => $plan->code,
                'name' => $plan->name,
            ],
            'quotas' => [
                'used_brands' => $usage->used_brands ?? 0,
                'max_brands' => $plan->max_brands,
                'used_social_accounts' => $usage->used_social_accounts ?? 0,
                'max_social_accounts' => $plan->max_social_accounts,
                'used_team_members' => $usage->used_team_members ?? 1,
                'max_team_members' => $plan->max_team_members,
                'used_storage_bytes' => $usage->used_storage_bytes ?? 0,
                'max_storage_bytes' => $plan->storage_limit_bytes,
                'used_monthly_posts' => $usage->used_monthly_posts ?? 0,
                'monthly_post_limit' => $plan->monthly_post_limit,
                'ai_credit_balance' => $aiStatus['credit_balance'],
                'monthly_ai_credits' => $aiStatus['monthly_allowance'],
                'has_connected_ai' => $aiStatus['has_connected_ai'],
                'ai_mode' => $aiStatus['mode'],
                'active_ai_provider' => $aiStatus['active_provider'],
                'ai_total_estimated_cost_usd' => $aiStatus['total_estimated_cost_usd'],
                'plan_name' => $plan->name,
            ],
        ];
    }

    /**
     * Perbarui data profil perusahaan.
     */
    public function updateCompanyProfile(string $companyId, array $data): Company
    {
        $company = Company::findOrFail($companyId);
        $oldValues = $company->only(['name', 'logo_url', 'timezone', 'default_language']);
        $company->update($data);

        self::recordAudit(
            companyId: $companyId,
            actorUserId: auth()->id(),
            action: 'company.updated',
            targetEntity: 'company',
            targetId: $company->id,
            oldValues: $oldValues,
            newValues: $company->only(['name', 'logo_url', 'timezone', 'default_language'])
        );

        return $company;
    }

    /**
     * Ambil riwayat audit log aktivitas perusahaan.
     */
    public function getCompanyAuditLogs(string $companyId, int $limit = 50)
    {
        return DB::table('audit_logs')
            ->leftJoin('users', 'audit_logs.actor_user_id', '=', 'users.id')
            ->where('audit_logs.company_id', $companyId)
            ->select([
                'audit_logs.id',
                'audit_logs.action',
                'audit_logs.target_entity as entity_type',
                'audit_logs.target_id as entity_id',
                'audit_logs.old_values',
                'audit_logs.new_values',
                'audit_logs.ip_address',
                'audit_logs.created_at',
                'users.name as user_name',
                'users.email as user_email',
            ])
            ->orderBy('audit_logs.created_at', 'desc')
            ->limit($limit)
            ->get();
    }
}
