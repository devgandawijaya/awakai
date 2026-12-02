<?php

namespace Database\Seeders;

use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Plan;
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
        // 1. User Super Admin (Platform-wide Administrator)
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

        // 2. User Admin Workspace Default (Hanya akun Admin, tanpa data dummy/hardcode kuota)
        $adminWorkspace = Company::firstOrCreate(
            ['slug' => 'awakai-workspace'],
            [
                'id' => (string) Str::uuid(),
                'name' => 'AwakAi Admin Workspace',
                'timezone' => 'Asia/Jakarta',
                'default_language' => 'id',
                'status' => 'active',
            ]
        );

        UsageQuota::firstOrCreate(
            ['company_id' => $adminWorkspace->id],
            [
                'id' => (string) Str::uuid(),
                'used_brands' => 0,
                'used_social_accounts' => 0,
                'used_team_members' => 1,
                'used_storage_bytes' => 0,
                'used_monthly_posts' => 0,
                'reset_at' => now()->addMonth(),
            ]
        );

        $freePlanCredits = (int) (Plan::where('code', 'free')->value('monthly_ai_credits') ?? 5000);
        DB::table('ai_credits')->updateOrInsert(
            ['company_id' => $adminWorkspace->id],
            [
                'id' => (string) Str::uuid(),
                'credit_balance' => $freePlanCredits,
                'total_used_credits' => 0,
                'updated_at' => now(),
            ]
        );

        $companyAdmin = User::firstOrCreate(
            ['email' => 'admin@awakai.com'],
            [
                'id' => (string) Str::uuid(),
                'name' => 'Administrator AwakAi',
                'password_hash' => Hash::make('Password123!'),
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $companyAdmin->companies()->syncWithoutDetaching([
            $adminWorkspace->id => [
                'id' => (string) Str::uuid(),
                'status' => 'active',
                'joined_at' => now(),
            ],
        ]);

        $ownerRole = Role::where('name', 'company_owner')->first();
        if ($ownerRole) {
            DB::table('user_roles')->updateOrInsert(
                ['user_id' => $companyAdmin->id, 'role_id' => $ownerRole->id, 'company_id' => $adminWorkspace->id],
                ['id' => (string) Str::uuid()]
            );
        }
    }
}
