<?php

namespace Tests\Feature;

use App\Modules\Company\Models\Company;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Brand\Models\Brand;
use App\Modules\Company\Models\CompanyUser;
use App\Modules\Company\Models\UsageQuota;
use App\Modules\Content\Models\ContentPost;
use App\Modules\RBAC\Models\Role;
use App\Modules\Support\Models\SupportTicket;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductionHardeningRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected Company $companyA;
    protected Company $companyB;
    protected User $ownerA;
    protected User $creatorA;
    protected User $ownerB;
    protected string $ownerAToken;
    protected string $creatorAToken;
    protected string $ownerBToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        // 1. Setup Company A & B
        $this->companyA = Company::where('slug', 'awakai-workspace')->first() ?? Company::first();
        $this->companyB = Company::create([
            'name' => 'Competitor Enterprise',
            'slug' => 'competitor-enterprise',
            'status' => 'active',
        ]);

        // 2. Setup Users
        $this->ownerA = User::where('email', 'admin@awakai.com')->firstOrFail();
        $this->creatorA = User::factory()->create(['email' => 'creator_a@awakai.test']);
        $this->creatorA->companies()->syncWithoutDetaching([
            $this->companyA->id => ['id' => (string) Str::uuid(), 'status' => 'active', 'joined_at' => now()],
        ]);
        $creatorRole = Role::where('name', 'content_creator')->first();
        if ($creatorRole) {
            DB::table('user_roles')->updateOrInsert(
                ['user_id' => $this->creatorA->id, 'role_id' => $creatorRole->id, 'company_id' => $this->companyA->id],
                ['id' => (string) Str::uuid()]
            );
        }

        $this->ownerB = User::factory()->create([
            'email' => 'ceo@competitor.test',
            'name' => 'Competitor CEO',
        ]);

        $this->ownerAToken = $this->ownerA->createToken('owner_a_token')->plainTextToken;
        $this->creatorAToken = $this->creatorA->createToken('creator_a_token')->plainTextToken;
        $this->ownerBToken = $this->ownerB->createToken('owner_b_token')->plainTextToken;

        // Assign Role Company Owner for Company B
        $this->ownerB->companies()->syncWithoutDetaching([
            $this->companyB->id => ['id' => (string) Str::uuid(), 'status' => 'active', 'joined_at' => now()],
        ]);
        $ownerRole = Role::where('name', 'company_owner')->first();
        if ($ownerRole) {
            DB::table('user_roles')->updateOrInsert(
                ['user_id' => $this->ownerB->id, 'role_id' => $ownerRole->id, 'company_id' => $this->companyB->id],
                ['id' => (string) Str::uuid()]
            );
        }
    }

    public function test_production_security_headers_are_strictly_enforced(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(200);

        // Validasi header keamanan OWASP
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-XSS-Protection', '1; mode=block');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertTrue($response->headers->has('Strict-Transport-Security'));
        $this->assertTrue($response->headers->has('Content-Security-Policy'));

        // Pastikan tidak membocorkan X-Powered-By
        $this->assertFalse($response->headers->has('X-Powered-By'));
    }

    public function test_login_throttling_protects_against_brute_force(): void
    {
        // Kirim 5 percobaan gagal
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'victim@awakai.test',
                'password' => 'wrong_pass_' . $i,
            ]);
        }

        // Percobaan ke-6 harus di-throttle (HTTP 429 Too Many Requests)
        $rateLimitedResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'victim@awakai.test',
            'password' => 'wrong_pass_6',
        ]);

        $rateLimitedResponse->assertStatus(429);
    }

    public function test_comprehensive_tenant_isolation_matrix(): void
    {
        // 1. Buat Brand rahasia milik Company B
        $brandB = Brand::create([
            'company_id' => $this->companyB->id,
            'name' => 'Secret Brand B',
            'slug' => 'secret-brand-b',
            'is_active' => true,
        ]);

        // Company A mencoba mengambil brand milik Company B
        $brandResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->ownerAToken}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson('/api/v1/brands');

        $brandResponse->assertStatus(200);
        $this->assertFalse(collect($brandResponse->json('data'))->contains('id', $brandB->id));

        // 2. Buat Konten Post milik Company B
        $postB = ContentPost::create([
            'company_id' => $this->companyB->id,
            'brand_id' => $brandB->id,
            'author_user_id' => $this->ownerB->id,
            'title' => 'Strategi Rahasia Company B',
            'master_caption' => 'Confidential corporate strategy',
            'status' => 'draft',
        ]);

        // Company A mencoba mengambil post Company B via show endpoint
        $postResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->ownerAToken}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson("/api/v1/content/posts/{$postB->id}");

        $postResponse->assertStatus(404);

        // 3. Buat Invoice milik Company B
        $invB = Invoice::create([
            'company_id' => $this->companyB->id,
            'invoice_number' => 'INV-CONFIDENTIAL-B',
            'subtotal' => 1000000,
            'tax_amount' => 110000,
            'total_amount' => 1110000,
            'due_date' => Carbon::now()->addDays(3),
            'status' => 'pending',
        ]);

        // Company A mencoba unduh invoice milik Company B
        $invResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->ownerAToken}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson("/api/v1/billing/invoices/{$invB->id}/download");

        $invResponse->assertStatus(404);

        // 4. Buat Tiket Support milik Company B
        $ticketB = SupportTicket::create([
            'company_id' => $this->companyB->id,
            'user_id' => $this->ownerB->id,
            'ticket_number' => 'TCK-CONFIDENTIAL-B',
            'subject' => 'Kendala Billing Sensitif',
            'category' => 'billing',
            'priority' => 'high',
            'status' => 'open',
        ]);

        // Company A mencoba akses tiket Company B
        $ticketResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->ownerAToken}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson("/api/v1/tickets/{$ticketB->id}");

        $ticketResponse->assertStatus(404);
    }

    public function test_rbac_and_quota_enforcement(): void
    {
        // Creator mencoba mengakses Super Admin control plane
        $adminAccessResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->creatorAToken}",
        ])->getJson('/api/v1/admin/kpis');

        $adminAccessResponse->assertStatus(403);

        // Evaluasi kuota: set kuota brands mencapai limit
        UsageQuota::updateOrCreate(
            ['company_id' => $this->companyA->id],
            ['used_brands' => 1]
        );

        $quotaExceededResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->ownerAToken}",
            'X-Company-ID' => $this->companyA->id,
        ])->postJson('/api/v1/brands', [
            'name' => 'Brand Melampaui Kuota Limit',
            'slug' => 'brand-melampaui-kuota-limit',
        ]);

        $quotaExceededResponse->assertStatus(402)
            ->assertJsonPath('error_code', 'QUOTA_EXCEEDED');
    }
}
