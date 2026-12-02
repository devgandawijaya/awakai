<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\FeatureFlag;
use App\Modules\Company\Models\Company;
use App\Modules\Auth\Models\User;
use App\Modules\RBAC\Models\Role;
use App\Modules\Support\Models\SupportTicket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SuperAdminCmsAndTicketTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $regularUser;
    protected Company $company;
    protected string $superAdminToken;
    protected string $regularToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->company = Company::where('slug', 'awakai-workspace')->first() ?? Company::first();

        // Siapkan akun Super Admin
        $this->superAdmin = User::where('email', 'superadmin@awakai.com')->first();
        if (!$this->superAdmin) {
            $this->superAdmin = User::factory()->create(['email' => 'superadmin@awakai.com']);
            $saRole = Role::where('name', 'super_admin')->first();
            if ($saRole) {
                DB::table('user_roles')->insert([
                    'user_id' => $this->superAdmin->id,
                    'role_id' => $saRole->id,
                    'company_id' => null,
                ]);
            }
        }
        $this->superAdminToken = $this->superAdmin->createToken('superadmin_tok')->plainTextToken;

        // Siapkan user biasa (bukan super admin) dengan akses company workspace
        $this->regularUser = User::where('email', 'admin@awakai.com')->firstOrFail();
        $this->regularToken = $this->regularUser->createToken('regular_tok')->plainTextToken;
    }

    public function test_super_admin_can_access_global_kpis_and_system_health(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->superAdminToken}",
        ])->getJson('/api/v1/admin/kpis');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'total_tenants',
                    'total_users',
                    'total_published_posts',
                    'mrr',
                    'growth_rate',
                ],
            ]);

        $healthResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->superAdminToken}",
        ])->getJson('/api/v1/admin/system/health');

        $healthResponse->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'database' => ['status', 'engine'],
                    'redis' => ['status'],
                    'storage' => ['status'],
                    'workers' => ['status', 'queues'],
                ],
            ]);
    }

    public function test_regular_user_forbidden_from_admin_control_plane(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->regularToken}",
        ])->getJson('/api/v1/admin/kpis');

        $response->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'ERR_FORBIDDEN_SUPER_ADMIN_ONLY');
    }

    public function test_super_admin_can_manage_tenant_status_and_quota_override(): void
    {
        // 1. Ubah status tenant ke suspended
        $suspendResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->superAdminToken}",
        ])->putJson("/api/v1/admin/companies/{$this->company->id}/status", [
            'status' => 'suspended',
        ]);

        $suspendResponse->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'suspended');

        $this->assertEquals('suspended', $this->company->fresh()->status);

        // 2. Override kuota tenant
        $quotaResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->superAdminToken}",
        ])->putJson("/api/v1/admin/companies/{$this->company->id}/quota", [
            'used_brands' => 8,
            'used_social_accounts' => 12,
        ]);

        $quotaResponse->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.used_brands', 8);
    }

    public function test_feature_flag_toggle_and_evaluation(): void
    {
        // List flags
        $listResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->superAdminToken}",
        ])->getJson('/api/v1/admin/feature-flags');

        $listResponse->assertStatus(200)
            ->assertJsonPath('success', true);

        // Toggle flag
        $toggleResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->superAdminToken}",
        ])->putJson('/api/v1/admin/feature-flags/beta_video_ai', [
            'is_globally_enabled' => true,
        ]);

        $toggleResponse->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_globally_enabled', true);

        $flag = FeatureFlag::where('name', 'beta_video_ai')->first();
        $this->assertTrue($flag->isEnabledForCompany(null));
    }

    public function test_tenant_ticket_creation_and_staff_reply_flow(): void
    {
        // 1. Tenant membuat tiket bantuan
        $createTicket = $this->withHeaders([
            'Authorization' => "Bearer {$this->regularToken}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/tickets', [
            'subject' => 'Kendala Integrasi Akun Facebook',
            'category' => 'social_integration',
            'priority' => 'high',
            'message' => 'Token kedaluwarsa padahal baru terhubung kemarin sore.',
        ]);

        $createTicket->assertStatus(201)
            ->assertJsonPath('success', true);

        $ticketId = $createTicket->json('data.id');
        $this->assertNotEmpty($createTicket->json('data.ticket_number'));

        // 2. Super Admin membalas tiket bantuan
        app('auth')->forgetGuards();
        $replyTicket = $this->withHeaders([
            'Authorization' => "Bearer {$this->superAdminToken}",
        ])->postJson("/api/v1/admin/tickets/{$ticketId}/reply", [
            'message' => 'Halo, kami telah merefresh token halaman Facebook Anda dari sisi server.',
        ]);

        $replyTicket->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_staff_reply', true);

        // Tiket beralih ke status waiting_customer
        $ticket = SupportTicket::find($ticketId);
        $this->assertEquals('waiting_customer', $ticket->status);
    }

    public function test_public_cms_landing_endpoint(): void
    {
        $response = $this->getJson('/api/v1/cms/landing');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'hero',
                    'features',
                    'testimonials',
                    'faqs',
                    'cta',
                    'plans',
                ],
            ]);
    }
}
