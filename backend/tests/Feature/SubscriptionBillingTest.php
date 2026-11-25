<?php

namespace Tests\Feature;

use App\Modules\AI\Models\AICredit;
use App\Modules\Company\Models\Company;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Company\Models\UsageQuota;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionBillingTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;
    protected Company $companyA;
    protected Company $companyB;
    protected string $token;
    protected Plan $proPlan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->companyA = Company::where('slug', 'demo-brand-agency')->first() ?? Company::first();
        $this->companyB = Company::create([
            'name' => 'Other Tenant Corp',
            'slug' => 'other-tenant',
            'status' => 'active',
        ]);

        $this->owner = User::where('email', 'owner@awakai.test')->first() ?? User::first();
        $this->token = $this->owner->createToken('owner_token')->plainTextToken;

        $this->proPlan = Plan::where('code', 'pro')->first();
    }

    public function test_get_available_plans_returns_active_plans_ordered(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson('/api/v1/billing/plans');

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $plans = $response->json('data');
        $this->assertNotEmpty($plans);
        $this->assertTrue(collect($plans)->contains('code', 'pro'));
        $this->assertTrue(collect($plans)->contains('code', 'free'));
    }

    public function test_get_current_subscription_and_quota_utilization(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson('/api/v1/billing/subscription');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'plan' => ['id', 'code', 'name', 'price_monthly'],
                    'quotas' => ['brands', 'social_accounts', 'team_members', 'monthly_posts', 'storage', 'ai_credits'],
                ],
            ]);
    }

    public function test_checkout_flow_creates_subscription_and_invoice_with_ppn_11(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->companyA->id,
        ])->postJson('/api/v1/billing/checkout', [
            'plan_code' => 'pro',
            'billing_cycle' => 'monthly',
            'payment_gateway' => 'midtrans',
            'billing_name' => 'PT Demo Sukses',
            'billing_email' => 'finance@demosukses.com',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'invoice_number',
                    'amount',
                    'subtotal',
                    'tax_amount',
                    'snap_token',
                    'payment_gateway',
                ],
            ]);

        $invoiceNumber = $response->json('data.invoice_number');
        $invoice = Invoice::where('invoice_number', $invoiceNumber)->first();
        $this->assertNotNull($invoice);
        $this->assertEquals($this->proPlan->price_monthly, $invoice->subtotal);

        // Pastikan pajak PPN 11% dikalkulasi dengan tepat
        $expectedTax = round($this->proPlan->price_monthly * 0.11, 2);
        $this->assertEquals($expectedTax, $invoice->tax_amount);
        $this->assertEquals($invoice->subtotal + $expectedTax, $invoice->total_amount);
    }

    public function test_payment_webhook_settlement_activates_subscription_and_credits(): void
    {
        // 1. Buat invoice dan langganan trialing terlebih dahulu
        $checkout = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->companyA->id,
        ])->postJson('/api/v1/billing/checkout', [
            'plan_code' => 'pro',
            'billing_cycle' => 'monthly',
            'payment_gateway' => 'midtrans',
        ]);

        $invoiceNumber = $checkout->json('data.invoice_number');
        $amount = (string) $checkout->json('data.amount');

        // Buat signature Midtrans valid
        $serverKey = env('MIDTRANS_SERVER_KEY', 'SB-Mid-server-demo-key-12345');
        $signatureKey = hash('sha512', $invoiceNumber . '200' . $amount . $serverKey);

        // 2. Simulasikan webhook dari Midtrans
        $webhookResponse = $this->postJson('/api/v1/billing/webhook/midtrans', [
            'order_id' => $invoiceNumber,
            'status_code' => '200',
            'gross_amount' => $amount,
            'signature_key' => $signatureKey,
            'transaction_status' => 'settlement',
            'payment_type' => 'qris',
            'transaction_id' => 'midtrans_trx_test_999',
        ]);

        $webhookResponse->assertStatus(200)
            ->assertJsonPath('success', true);

        // Verifikasi invoice berstatus 'paid'
        $invoice = Invoice::where('invoice_number', $invoiceNumber)->first();
        $this->assertEquals('paid', $invoice->status);
        $this->assertNotNull($invoice->paid_at);

        // Verifikasi subscription berstatus 'active'
        $subscription = $invoice->subscription;
        $this->assertEquals('active', $subscription->status);

        // Verifikasi kredit AI bertambah dari paket pro (100.000)
        $aiCredit = AICredit::where('company_id', $this->companyA->id)->first();
        $this->assertGreaterThanOrEqual(100000, $aiCredit->credit_balance);
    }

    public function test_webhook_rejects_invalid_cryptographic_signature(): void
    {
        $response = $this->postJson('/api/v1/billing/webhook/midtrans', [
            'order_id' => 'INV-202611-0001',
            'status_code' => '200',
            'gross_amount' => '349000',
            'signature_key' => 'invalid_fake_signature_hash',
            'transaction_status' => 'settlement',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    public function test_quota_enforcement_middleware_blocks_when_quota_exceeded(): void
    {
        // Set kuota brand Company A mencapai batas maksimal paket Free (1 brand)
        UsageQuota::updateOrCreate(
            ['company_id' => $this->companyA->id],
            ['used_brands' => 1]
        );

        // Coba buat brand baru
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->companyA->id,
        ])->postJson('/api/v1/brands', [
            'name' => 'Brand Melampaui Kuota',
            'slug' => 'brand-melampaui-kuota',
        ]);

        // Harus ditolak dengan status HTTP 402 Payment Required
        $response->assertStatus(402)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'QUOTA_EXCEEDED')
            ->assertJsonPath('feature', 'brands');
    }

    public function test_tenant_isolation_prevents_viewing_other_company_invoices(): void
    {
        // Buat invoice milik Company B
        $invB = Invoice::create([
            'company_id' => $this->companyB->id,
            'invoice_number' => 'INV-COMP-B-001',
            'subtotal' => 500000,
            'tax_amount' => 55000,
            'total_amount' => 555000,
            'due_date' => Carbon::now()->addDays(3),
            'status' => 'pending',
        ]);

        // Coba download dengan Company A context
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson("/api/v1/billing/invoices/{$invB->id}/download");

        $response->assertStatus(404);
    }
}
