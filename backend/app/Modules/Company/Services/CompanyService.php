<?php

namespace App\Modules\Company\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Company\Models\Company;
use Illuminate\Support\Facades\DB;

class CompanyService
{
    /**
     * Ambil profil detail dan kuota perusahaan aktif.
     */
    public function getCompanyProfile(string $companyId): array
    {
        $company = Company::with('quota')->findOrFail($companyId);

        // Ambil saldo kredit AI
        $aiCredit = DB::table('ai_credits')->where('company_id', $companyId)->first();

        return [
            'id' => $company->id,
            'name' => $company->name,
            'slug' => $company->slug,
            'logo_url' => $company->logo_url,
            'timezone' => $company->timezone,
            'default_language' => $company->default_language,
            'status' => $company->status,
            'quotas' => [
                'used_brands' => $company->quota?->used_brands ?? 0,
                'used_social_accounts' => $company->quota?->used_social_accounts ?? 0,
                'used_team_members' => $company->quota?->used_team_members ?? 1,
                'used_storage_bytes' => $company->quota?->used_storage_bytes ?? 0,
                'used_monthly_posts' => $company->quota?->used_monthly_posts ?? 0,
                'ai_credit_balance' => $aiCredit?->credit_balance ?? 0,
            ],
        ];
    }

    /**
     * Perbarui data profil perusahaan.
     */
    public function updateCompanyProfile(string $companyId, array $data): Company
    {
        $company = Company::findOrFail($companyId);
        $company->update($data);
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
