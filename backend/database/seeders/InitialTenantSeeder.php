<?php

namespace Database\Seeders;

use App\Modules\Auth\Models\User;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Models\UsageQuota;
use App\Modules\RBAC\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class InitialTenantSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Buat User Super Admin
        $superAdmin = User::firstOrCreate(
            ['email' => 'superadmin@awakai.com'],
            [
                'id' => (string) Str::uuid(),
                'name' => 'Super Administrator AwakAi',
                'password_hash' => Hash::make('Password123!'),
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $superAdminRole = Role::where('name', 'super_admin')->first();
        if ($superAdminRole) {
            DB::table('user_roles')->updateOrInsert(
                ['user_id' => $superAdmin->id, 'role_id' => $superAdminRole->id, 'company_id' => null],
                ['id' => (string) Str::uuid()]
            );
        }

        // 2. Buat Demo Company A
        $companyA = Company::firstOrCreate(
            ['slug' => 'pt-awak-solusi-digital'],
            [
                'id' => (string) Str::uuid(),
                'name' => 'PT Awak Solusi Digital',
                'timezone' => 'Asia/Jakarta',
                'default_language' => 'id',
                'status' => 'active',
            ]
        );

        UsageQuota::firstOrCreate(
            ['company_id' => $companyA->id],
            [
                'id' => (string) Str::uuid(),
                'used_brands' => 1,
                'used_social_accounts' => 2,
                'used_team_members' => 3,
                'used_storage_bytes' => 1024 * 1024 * 250, // 250 MB
                'used_monthly_posts' => 12,
                'reset_at' => now()->addMonth(),
            ]
        );

        DB::table('ai_credits')->updateOrInsert(
            ['company_id' => $companyA->id],
            [
                'id' => (string) Str::uuid(),
                'credit_balance' => 48500,
                'total_used_credits' => 1500,
                'updated_at' => now(),
            ]
        );

        // 3. Buat Demo Company Owner untuk Company A
        $ownerA = User::firstOrCreate(
            ['email' => 'owner@awakai.com'],
            [
                'id' => (string) Str::uuid(),
                'name' => 'Budi Pratama (Owner)',
                'password_hash' => Hash::make('Password123!'),
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $ownerA->companies()->syncWithoutDetaching([
            $companyA->id => [
                'id' => (string) Str::uuid(),
                'status' => 'active',
                'joined_at' => now(),
            ]
        ]);

        $ownerRole = Role::where('name', 'company_owner')->first();
        if ($ownerRole) {
            DB::table('user_roles')->updateOrInsert(
                ['user_id' => $ownerA->id, 'role_id' => $ownerRole->id, 'company_id' => $companyA->id],
                ['id' => (string) Str::uuid()]
            );
        }

        // 4. Buat Demo Content Creator untuk Company A
        $creatorA = User::firstOrCreate(
            ['email' => 'creator@awakai.com'],
            [
                'id' => (string) Str::uuid(),
                'name' => 'Siti Creator',
                'password_hash' => Hash::make('Password123!'),
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $creatorA->companies()->syncWithoutDetaching([
            $companyA->id => [
                'id' => (string) Str::uuid(),
                'status' => 'active',
                'joined_at' => now(),
            ]
        ]);

        $creatorRole = Role::where('name', 'content_creator')->first();
        if ($creatorRole) {
            DB::table('user_roles')->updateOrInsert(
                ['user_id' => $creatorA->id, 'role_id' => $creatorRole->id, 'company_id' => $companyA->id],
                ['id' => (string) Str::uuid()]
            );
        }

        // 5. Buat Demo Company B (Untuk Pengujian Isolasi Tenant / Zero Data Leakage)
        $companyB = Company::firstOrCreate(
            ['slug' => 'cv-karya-mandiri-kreasi'],
            [
                'id' => (string) Str::uuid(),
                'name' => 'CV Karya Mandiri Kreasi',
                'timezone' => 'Asia/Makassar',
                'default_language' => 'id',
                'status' => 'active',
            ]
        );

        UsageQuota::firstOrCreate(
            ['company_id' => $companyB->id],
            [
                'id' => (string) Str::uuid(),
                'used_brands' => 1,
                'used_social_accounts' => 1,
                'used_team_members' => 1,
                'used_storage_bytes' => 1024 * 1024 * 50,
                'used_monthly_posts' => 4,
                'reset_at' => now()->addMonth(),
            ]
        );

        DB::table('ai_credits')->updateOrInsert(
            ['company_id' => $companyB->id],
            [
                'id' => (string) Str::uuid(),
                'credit_balance' => 10000,
                'total_used_credits' => 0,
                'updated_at' => now(),
            ]
        );

        $ownerB = User::firstOrCreate(
            ['email' => 'owner.b@perusahaanb.com'],
            [
                'id' => (string) Str::uuid(),
                'name' => 'Andi Wijaya (Owner B)',
                'password_hash' => Hash::make('Password123!'),
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $ownerB->companies()->syncWithoutDetaching([
            $companyB->id => [
                'id' => (string) Str::uuid(),
                'status' => 'active',
                'joined_at' => now(),
            ]
        ]);

        if ($ownerRole) {
            DB::table('user_roles')->updateOrInsert(
                ['user_id' => $ownerB->id, 'role_id' => $ownerRole->id, 'company_id' => $companyB->id],
                ['id' => (string) Str::uuid()]
            );
        }
    }
}
