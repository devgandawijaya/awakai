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

class SecondaryFeaturesCompletenessTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Company $company;
    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->company = Company::firstOrCreate(
            ['slug' => 'test-completeness-co'],
            [
                'id' => (string) Str::uuid(),
                'name' => 'Completeness Corp',
                'timezone' => 'Asia/Jakarta',
                'status' => 'active',
            ]
        );

        $this->user = User::firstOrCreate(
            ['email' => 'member.test@awakai.com'],
            [
                'id' => (string) Str::uuid(),
                'name' => 'Member Test',
                'password_hash' => Hash::make('Password123!'),
                'status' => 'active',
            ]
        );

        $this->user->companies()->syncWithoutDetaching([
            $this->company->id => ['id' => (string) Str::uuid(), 'status' => 'active', 'joined_at' => now()]
        ]);

        $ownerRole = Role::where('name', 'company_owner')->first();
        DB::table('user_roles')->updateOrInsert(
            ['user_id' => $this->user->id, 'company_id' => $this->company->id],
            ['id' => (string) Str::uuid(), 'role_id' => $ownerRole->id]
        );

        $this->token = $this->user->createToken('test_tok')->plainTextToken;
    }

    public function test_forgot_and_reset_password_flow(): void
    {
        // 1. Request forgot password
        $res = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'member.test@awakai.com',
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('success', true);

        $resetToken = $res->json('data.reset_token');
        $this->assertNotEmpty($resetToken);

        // 2. Reset password using token
        $resetRes = $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'member.test@awakai.com',
            'token' => $resetToken,
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

        $resetRes->assertStatus(200)
            ->assertJsonPath('success', true);

        // 3. Login with new password
        $loginRes = $this->postJson('/api/v1/auth/login', [
            'email' => 'member.test@awakai.com',
            'password' => 'NewPassword123!',
        ]);

        $loginRes->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    public function test_active_sessions_and_login_history_endpoints(): void
    {
        $headers = [
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ];

        // Sessions
        $sessionRes = $this->withHeaders($headers)->getJson('/api/v1/auth/sessions');
        $sessionRes->assertStatus(200)->assertJsonPath('success', true);

        // Login history
        $historyRes = $this->withHeaders($headers)->getJson('/api/v1/auth/login-history');
        $historyRes->assertStatus(200)->assertJsonPath('success', true);
    }

    public function test_company_audit_logs_endpoint(): void
    {
        $headers = [
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ];

        $res = $this->withHeaders($headers)->getJson('/api/v1/company/audit-logs');
        $res->assertStatus(200)->assertJsonPath('success', true);
    }

    public function test_knowledge_base_articles_endpoint(): void
    {
        $headers = [
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ];

        $res = $this->withHeaders($headers)->getJson('/api/v1/knowledge/articles');
        $res->assertStatus(200)->assertJsonPath('success', true);
    }

    public function test_public_blogs_and_contact_endpoints(): void
    {
        // Public blogs
        $blogsRes = $this->getJson('/api/v1/cms/blogs');
        $blogsRes->assertStatus(200)->assertJsonPath('success', true);

        // Public contact form
        $contactRes = $this->postJson('/api/v1/cms/contact', [
            'name' => 'Prospect Client',
            'email' => 'prospect@client.com',
            'company' => 'Agency 88',
            'message' => 'Kami membutuhkan paket enterprise untuk 100 akun media sosial.',
        ]);

        $contactRes->assertStatus(200)->assertJsonPath('success', true);
    }
}
