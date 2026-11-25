<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Models\UsageQuota;
use App\Modules\RBAC\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TeamAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;
    protected Company $company;
    protected string $ownerToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->company = Company::firstOrCreate(
            ['slug' => 'test-agency'],
            [
                'id' => (string) Str::uuid(),
                'name' => 'Test Agency Co',
                'timezone' => 'Asia/Jakarta',
                'status' => 'active',
            ]
        );

        $this->owner = User::firstOrCreate(
            ['email' => 'owner.test@awakai.com'],
            [
                'id' => (string) Str::uuid(),
                'name' => 'Owner Test',
                'password_hash' => bcrypt('Password123!'),
                'status' => 'active',
            ]
        );

        // Link owner to company
        $this->owner->companies()->syncWithoutDetaching([
            $this->company->id => ['id' => (string) Str::uuid(), 'status' => 'active', 'joined_at' => now()]
        ]);

        $ownerRole = Role::where('name', 'company_owner')->first();
        DB::table('user_roles')->updateOrInsert(
            ['user_id' => $this->owner->id, 'company_id' => $this->company->id],
            ['id' => (string) Str::uuid(), 'role_id' => $ownerRole->id]
        );

        UsageQuota::updateOrInsert(
            ['company_id' => $this->company->id],
            [
                'id' => (string) Str::uuid(),
                'used_team_members' => 0,
                'used_brands' => 1,
            ]
        );

        $this->ownerToken = $this->owner->createToken('owner_token')->plainTextToken;
    }

    public function test_can_list_team_members_in_workspace(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->ownerToken}",
            'X-Company-ID' => $this->company->id,
        ])->getJson('/api/v1/team/members');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'email',
                        'role',
                        'role_display',
                        'status',
                        'joined_at',
                        'is_owner',
                    ]
                ]
            ]);
    }

    public function test_can_list_available_roles_excluding_super_admin(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->ownerToken}",
            'X-Company-ID' => $this->company->id,
        ])->getJson('/api/v1/team/roles');

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $roleNames = collect($response->json('data'))->pluck('name');
        $this->assertFalse($roleNames->contains('super_admin'));
        $this->assertTrue($roleNames->contains('manager'));
        $this->assertTrue($roleNames->contains('content_creator'));
    }

    public function test_can_invite_new_member_to_workspace(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->ownerToken}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/team/members/invite', [
            'email' => 'designer@awakai.com',
            'name' => 'Sarah Designer',
            'role' => 'editor',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email', 'designer@awakai.com')
            ->assertJsonPath('data.role', 'editor');

        $this->assertDatabaseHas('company_users', [
            'company_id' => $this->company->id,
        ]);
    }

    public function test_cannot_invite_member_as_super_admin(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->ownerToken}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/team/members/invite', [
            'email' => 'badactor@awakai.com',
            'role' => 'super_admin',
        ]);

        $response->assertStatus(403);
    }
}
