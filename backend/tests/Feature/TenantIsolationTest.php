<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Company\Models\Company;
use App\Modules\RBAC\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected Company $companyA;
    protected Company $companyB;
    protected User $userA;
    protected User $userB;
    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);

        // Buat Company A & User A
        $this->companyA = Company::create([
            'id' => (string) Str::uuid(),
            'name' => 'Company Alpha',
            'slug' => 'company-alpha',
            'status' => 'active',
        ]);

        $this->userA = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'User Alpha',
            'email' => 'alpha@companya.com',
            'password_hash' => Hash::make('Password123!'),
            'status' => 'active',
        ]);

        $this->userA->companies()->attach($this->companyA->id, [
            'id' => (string) Str::uuid(),
            'status' => 'active',
            'joined_at' => now(),
        ]);

        // Buat Company B & User B
        $this->companyB = Company::create([
            'id' => (string) Str::uuid(),
            'name' => 'Company Beta',
            'slug' => 'company-beta',
            'status' => 'active',
        ]);

        $this->userB = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'User Beta',
            'email' => 'beta@companyb.com',
            'password_hash' => Hash::make('Password123!'),
            'status' => 'active',
        ]);

        $this->userB->companies()->attach($this->companyB->id, [
            'id' => (string) Str::uuid(),
            'status' => 'active',
            'joined_at' => now(),
        ]);

        // Buat Super Admin
        $this->superAdmin = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Super Admin',
            'email' => 'admin@awakai.com',
            'password_hash' => Hash::make('Password123!'),
            'status' => 'active',
        ]);

        $superRole = Role::where('name', 'super_admin')->first();
        DB::table('user_roles')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $this->superAdmin->id,
            'role_id' => $superRole->id,
            'company_id' => null,
        ]);
    }

    /**
     * User Company A dilarang mengakses data Company B (Zero Data Leakage).
     */
    public function test_user_a_cannot_access_company_b(): void
    {
        $token = $this->userA->createToken('test_token')->plainTextToken;

        // Mencoba mengakses Company B dengan token User A
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$token}",
            'X-Company-ID' => $this->companyB->id,
        ])->getJson('/api/v1/company/profile');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'error_code' => 'ERR_UNAUTHORIZED_COMPANY_ACCESS',
            ]);
    }

    /**
     * User Company A dapat mengakses perusahaannya sendiri dengan header yang benar.
     */
    public function test_user_a_can_access_own_company(): void
    {
        $token = $this->userA->createToken('test_token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$token}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson('/api/v1/company/profile');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $this->companyA->id,
                    'name' => 'Company Alpha',
                ],
            ]);
    }

    /**
     * Request tanpa header X-Company-ID ditolak dengan 400 Bad Request.
     */
    public function test_missing_company_header_returns_bad_request(): void
    {
        $token = $this->userA->createToken('test_token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$token}",
        ])->getJson('/api/v1/company/profile');

        $response->assertStatus(400)
            ->assertJson([
                'success' => false,
                'error_code' => 'ERR_MISSING_COMPANY_CONTEXT',
            ]);
    }

    /**
     * Super Admin dapat mengakses tenant mana pun tanpa batasan membership.
     */
    public function test_super_admin_can_access_any_company(): void
    {
        $adminToken = $this->superAdmin->createToken('admin_token')->plainTextToken;

        $responseA = $this->withHeaders([
            'Authorization' => "Bearer {$adminToken}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson('/api/v1/company/profile');

        $responseA->assertStatus(200);

        $responseB = $this->withHeaders([
            'Authorization' => "Bearer {$adminToken}",
            'X-Company-ID' => $this->companyB->id,
        ])->getJson('/api/v1/company/profile');

        $responseB->assertStatus(200);
    }
}
