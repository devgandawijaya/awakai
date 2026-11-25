<?php

namespace App\Modules\RBAC\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Billing\Services\QuotaEnforcementService;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Models\UsageQuota;
use App\Modules\RBAC\Models\Role;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TeamService
{
    public function __construct(
        protected QuotaEnforcementService $quotaService
    ) {}

    /**
     * Dapatkan daftar seluruh anggota tim di perusahaan aktif.
     */
    public function getCompanyMembers(string $companyId): Collection
    {
        $members = DB::table('company_users')
            ->join('users', 'company_users.user_id', '=', 'users.id')
            ->leftJoin('user_roles', function ($join) use ($companyId) {
                $join->on('users.id', '=', 'user_roles.user_id')
                    ->where('user_roles.company_id', '=', $companyId);
            })
            ->leftJoin('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('company_users.company_id', $companyId)
            ->select([
                'users.id',
                'users.name',
                'users.email',
                'users.avatar_url',
                'company_users.status',
                'company_users.joined_at',
                'roles.name as role',
                'roles.display_name as role_display',
                'roles.description as role_description',
            ])
            ->orderBy('company_users.joined_at', 'asc')
            ->get();

        return $members->map(function ($member) {
            $member->is_owner = ($member->role === 'company_owner');
            $member->role = $member->role ?? 'viewer';
            $member->role_display = $member->role_display ?? 'Viewer';
            return $member;
        });
    }

    /**
     * Dapatkan daftar peran (roles) yang dapat dipilih di level tenant perusahaan.
     */
    public function getAvailableRoles(): Collection
    {
        return Role::where('name', '!=', 'super_admin')
            ->select(['id', 'name', 'display_name', 'description'])
            ->orderBy('id', 'asc')
            ->get();
    }

    /**
     * Undang anggota tim baru ke perusahaan dengan pengecekan kuota paket langganan.
     */
    public function inviteMember(string $companyId, array $data, string $currentUserId): array
    {
        $roleName = $data['role'] ?? 'content_creator';

        if ($roleName === 'super_admin') {
            throw new Exception("Tidak diizinkan menetapkan peran Super Admin di level workspace.", 403);
        }

        // 1. Verifikasi Kuota Anggota Tim Tenant
        if (!$this->quotaService->canAddTeamMember($companyId)) {
            $plan = $this->quotaService->getActivePlan($companyId);
            throw new Exception("Batas kuota anggota tim ({$plan->max_team_members} anggota) telah tercapai. Harap upgrade paket langganan Anda.", 402);
        }

        $email = strtolower(trim($data['email']));
        $name = trim($data['name'] ?? explode('@', $email)[0]);

        $role = Role::where('name', $roleName)->first();
        if (!$role) {
            throw new Exception("Role [{$roleName}] tidak ditemukan.", 404);
        }

        return DB::transaction(function () use ($companyId, $email, $name, $role, $roleName) {
            // Cari atau buat user baru
            $user = User::where('email', $email)->first();
            if (!$user) {
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'password_hash' => Hash::make(Str::random(16)),
                    'status' => 'active',
                    'email_verified_at' => now(),
                ]);
            }

            // Cek apakah user sudah terdaftar di perusahaan ini
            $alreadyMember = DB::table('company_users')
                ->where('company_id', $companyId)
                ->where('user_id', $user->id)
                ->exists();

            if ($alreadyMember) {
                throw new Exception("User dengan email [{$email}] sudah menjadi anggota di workspace ini.", 422);
            }

            // Daftarkan ke company_users
            DB::table('company_users')->insert([
                'id' => (string) Str::uuid(),
                'company_id' => $companyId,
                'user_id' => $user->id,
                'status' => 'active',
                'joined_at' => now(),
            ]);

            // Tetapkan peran di user_roles
            DB::table('user_roles')->updateOrInsert(
                [
                    'user_id' => $user->id,
                    'company_id' => $companyId,
                ],
                [
                    'id' => (string) Str::uuid(),
                    'role_id' => $role->id,
                ]
            );

            // Perbarui kuota pemakaian tim
            $usage = UsageQuota::firstOrCreate(['company_id' => $companyId]);
            $usage->increment('used_team_members');

            $plan = $this->quotaService->getActivePlan($companyId);
            $this->quotaService->checkAndNotifyThresholds(
                $companyId,
                'team_members',
                $usage->used_team_members,
                $plan->max_team_members
            );

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $roleName,
                'role_display' => $role->display_name,
                'status' => 'active',
                'joined_at' => now()->toIso8601String(),
                'is_owner' => ($roleName === 'company_owner'),
            ];
        });
    }

    /**
     * Perbarui peran (role) seorang anggota tim di workspace aktif.
     */
    public function updateMemberRole(string $companyId, string $targetUserId, string $roleName, string $actingUserId): bool
    {
        if ($roleName === 'super_admin') {
            throw new Exception("Tidak diizinkan menetapkan peran Super Admin di level workspace.", 403);
        }

        $role = Role::where('name', $roleName)->first();
        if (!$role) {
            throw new Exception("Role [{$roleName}] tidak ditemukan.", 404);
        }

        // Cek apakah target adalah company_owner
        $currentRole = DB::table('user_roles')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('user_roles.user_id', $targetUserId)
            ->where('user_roles.company_id', $companyId)
            ->value('roles.name');

        if ($currentRole === 'company_owner' && $targetUserId !== $actingUserId) {
            throw new Exception("Peran Company Owner tidak dapat diubah oleh anggota lain.", 403);
        }

        DB::table('user_roles')->updateOrInsert(
            [
                'user_id' => $targetUserId,
                'company_id' => $companyId,
            ],
            [
                'role_id' => $role->id,
            ]
        );

        return true;
    }

    /**
     * Hapus seorang anggota tim dari perusahaan aktif.
     */
    public function removeMember(string $companyId, string $targetUserId, string $actingUserId): bool
    {
        if ($targetUserId === $actingUserId) {
            throw new Exception("Anda tidak dapat menghapus diri sendiri dari workspace.", 400);
        }

        // Cek apakah target adalah owner
        $roleName = DB::table('user_roles')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('user_roles.user_id', $targetUserId)
            ->where('user_roles.company_id', $companyId)
            ->value('roles.name');

        if ($roleName === 'company_owner') {
            throw new Exception("Company Owner tidak dapat dihapus dari workspace.", 403);
        }

        return DB::transaction(function () use ($companyId, $targetUserId) {
            DB::table('company_users')
                ->where('company_id', $companyId)
                ->where('user_id', $targetUserId)
                ->delete();

            DB::table('user_roles')
                ->where('company_id', $companyId)
                ->where('user_id', $targetUserId)
                ->delete();

            $usage = UsageQuota::where('company_id', $companyId)->first();
            if ($usage && $usage->used_team_members > 1) {
                $usage->decrement('used_team_members');
            }

            return true;
        });
    }
}
