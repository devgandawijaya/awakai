<?php

namespace App\Modules\RBAC\Services;

use App\Mail\TeamInvitationMail;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Services\QuotaEnforcementService;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Models\UsageQuota;
use App\Modules\Company\Services\CompanyService;
use App\Modules\RBAC\Models\Role;
use App\Modules\RBAC\Models\TeamInvitation;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class TeamService
{
    public function __construct(
        protected QuotaEnforcementService $quotaService
    ) {}

    /**
     * Dapatkan daftar seluruh anggota tim di perusahaan aktif.
     */
    public function getCompanyMembers(string $companyId, ?string $search = null): Collection
    {
        $query = DB::table('company_users')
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
            ]);

        if (!empty(trim((string) $search))) {
            $term = '%' . mb_strtolower(trim((string) $search)) . '%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(users.name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(users.email) LIKE ?', [$term]);
            });
        }

        $members = $query->orderBy('company_users.joined_at', 'asc')->get();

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
            ->orderBy('created_at', 'asc')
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

        if ($roleName === 'company_owner') {
            $actingUser = User::find($currentUserId);
            if ($actingUser && !$actingUser->isSuperAdmin() && !$actingUser->hasRole('company_owner', $companyId)) {
                throw new Exception("Hanya Company Owner yang dapat menetapkan peran Company Owner.", 403);
            }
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

        return DB::transaction(function () use ($companyId, $email, $name, $role, $roleName, $currentUserId) {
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

            // Catat riwayat undangan di team_invitations
            TeamInvitation::create([
                'company_id' => $companyId,
                'email' => $email,
                'role' => $roleName,
                'token' => Str::random(32),
                'expires_at' => now()->addDays(7),
                'status' => 'accepted',
                'created_at' => now(),
            ]);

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
            $this->quotaService->incrementTeamMembers($companyId);

            CompanyService::recordAudit(
                companyId: $companyId,
                actorUserId: $currentUserId,
                action: 'team.member_invited',
                targetEntity: 'user',
                targetId: $user->id,
                newValues: ['email' => $email, 'role' => $roleName]
            );

            $companyName = Company::find($companyId)?->name ?? 'AwakAi Workspace';
            $loginUrl = rtrim(config('app.frontend_url', 'http://localhost:3000'), '/');
            try {
                Mail::to($email)->send(new TeamInvitationMail($user->name, $companyName, $role->display_name, $loginUrl));
            } catch (\Throwable $e) {
                Log::warning("Team invitation mail dispatch skipped/failed for {$email}: {$e->getMessage()}");
            }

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

        // Pastikan target user benar-benar anggota workspace ini
        $isMember = DB::table('company_users')
            ->where('company_id', $companyId)
            ->where('user_id', $targetUserId)
            ->exists();

        if (!$isMember) {
            throw new Exception("Anggota tidak ditemukan pada workspace ini.", 404);
        }

        if ($roleName === 'company_owner') {
            $actingUser = User::find($actingUserId);
            if ($actingUser && !$actingUser->isSuperAdmin() && !$actingUser->hasRole('company_owner', $companyId)) {
                throw new Exception("Hanya Company Owner yang dapat menetapkan peran Company Owner.", 403);
            }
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

        if ($currentRole === 'company_owner') {
            if ($targetUserId !== $actingUserId) {
                throw new Exception("Peran Company Owner tidak dapat diubah oleh anggota lain.", 403);
            }

            // Cegah satu-satunya owner menurunkan perannya sendiri
            if ($roleName !== 'company_owner') {
                $ownerCount = DB::table('user_roles')
                    ->join('roles', 'user_roles.role_id', '=', 'roles.id')
                    ->where('user_roles.company_id', $companyId)
                    ->where('roles.name', 'company_owner')
                    ->count();

                if ($ownerCount <= 1) {
                    throw new Exception("Tidak dapat menurunkan peran satu-satunya Company Owner.", 400);
                }
            }
        }

        $existingRoleRow = DB::table('user_roles')
            ->where('user_id', $targetUserId)
            ->where('company_id', $companyId)
            ->first();

        if ($existingRoleRow) {
            DB::table('user_roles')
                ->where('id', $existingRoleRow->id)
                ->update(['role_id' => $role->id]);
        } else {
            DB::table('user_roles')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $targetUserId,
                'company_id' => $companyId,
                'role_id' => $role->id,
            ]);
        }

        CompanyService::recordAudit(
            companyId: $companyId,
            actorUserId: $actingUserId,
            action: 'team.role_updated',
            targetEntity: 'user',
            targetId: $targetUserId,
            oldValues: ['role' => $currentRole],
            newValues: ['role' => $roleName]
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

        return DB::transaction(function () use ($companyId, $targetUserId, $actingUserId) {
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

            CompanyService::recordAudit(
                companyId: $companyId,
                actorUserId: $actingUserId,
                action: 'team.member_removed',
                targetEntity: 'user',
                targetId: $targetUserId
            );

            return true;
        });
    }
}
