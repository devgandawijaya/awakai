<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Brand\Models\Brand;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Models\CompanyUser;
use App\Modules\RBAC\Models\Role;
use App\Modules\Social\Models\IntegrationCredential;
use App\Modules\Social\Models\SocialPlatform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CompanySocialOAuthCredentialTest extends TestCase
{
    use RefreshDatabase;

    protected Company $companyA;
    protected Company $companyB;
    protected Brand $brandA;
    protected Brand $brandB;
    protected User $ownerA;
    protected User $ownerB;
    protected string $tokenA;
    protected string $tokenB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->companyA = Company::where('slug', 'demo-brand-agency')->first() ?? Company::first();
        $this->ownerA = User::where('email', 'owner@awakai.test')->first() ?? User::first();
        $this->tokenA = $this->ownerA->createToken('test_token_a')->plainTextToken;

        $this->brandA = Brand::firstOrCreate(
            ['company_id' => $this->companyA->id, 'slug' => 'brand-a'],
            ['name' => 'Brand A', 'is_active' => true]
        );

        $this->companyB = Company::create([
            'name' => 'Company B Social',
            'slug' => 'company-b-social',
            'status' => 'active',
        ]);

        $this->brandB = Brand::create([
            'company_id' => $this->companyB->id,
            'name' => 'Brand B',
            'slug' => 'brand-b',
            'is_active' => true,
        ]);

        $this->ownerB = User::create([
            'name' => 'Owner B',
            'email' => 'ownerb@awakai.test',
            'password_hash' => Hash::make('password123'),
            'status' => 'active',
        ]);

        $ownerRole = Role::where('name', 'company_owner')->first();
        CompanyUser::create([
            'company_id' => $this->companyB->id,
            'user_id' => $this->ownerB->id,
            'role_id' => $ownerRole->id,
            'status' => 'active',
        ]);

        $this->tokenB = $this->ownerB->createToken('test_token_b')->plainTextToken;
    }

    public function test_company_can_configure_update_and_delete_own_oauth_credentials_with_tenant_isolation(): void
    {
        // Initially not configured (unless global/env set)
        $listRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->tokenA}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson('/api/v1/social/oauth-credentials');

        $listRes->assertStatus(200);
        $this->assertNotEmpty($listRes->json('data'));

        // Company A redirects without configured credentials -> helpful 400 error (no mock hardcode)
        $missingRedirect = $this->withHeaders([
            'Authorization' => "Bearer {$this->tokenA}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson("/api/v1/social/oauth/instagram/redirect?brand_id={$this->brandA->id}");

        $missingRedirect->assertStatus(400);
        $this->assertStringContainsString('belum dikonfigurasi', strtolower($missingRedirect->json('message')));

        // Company A saves its own Instagram OAuth App credentials in-app
        $saveRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->tokenA}",
            'X-Company-ID' => $this->companyA->id,
        ])->putJson('/api/v1/social/oauth-credentials/instagram', [
            'client_id' => 'company_a_ig_client_123',
            'client_secret' => 'super_secret_company_a_value',
            'app_id' => '9988776655',
            'redirect_url' => 'https://app.companya.test/api/v1/social/oauth/instagram/callback',
            'default_scopes' => ['instagram_basic', 'instagram_content_publish'],
            'environment' => 'production',
        ]);

        $saveRes->assertStatus(200)
            ->assertJsonPath('data.platform_code', 'instagram')
            ->assertJsonPath('data.source', 'company')
            ->assertJsonPath('data.is_configured', true)
            ->assertJsonPath('data.client_id', 'company_a_ig_client_123');

        // Plaintext secret is never exposed in API payload
        $this->assertStringNotContainsString('super_secret_company_a_value', $saveRes->getContent());

        // Stored encrypted in DB for Company A
        $platform = SocialPlatform::where('code', 'instagram')->first();
        $dbCred = IntegrationCredential::where('company_id', $this->companyA->id)
            ->where('platform_id', $platform->id)
            ->first();
        $this->assertNotNull($dbCred);
        $this->assertEquals('super_secret_company_a_value', $dbCred->getClientSecret());
        $this->assertNotEquals('super_secret_company_a_value', $dbCred->encrypted_client_secret);

        // Redirect for Company A now uses Company A's client_id & redirect_url
        $redirectA = $this->withHeaders([
            'Authorization' => "Bearer {$this->tokenA}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson("/api/v1/social/oauth/instagram/redirect?brand_id={$this->brandA->id}");

        $redirectA->assertStatus(200);
        $this->assertStringContainsString('client_id=company_a_ig_client_123', $redirectA->json('data.auth_url'));

        // Tenant Isolation: Company B does NOT see Company A's credential and cannot use it
        $listB = $this->withHeaders([
            'Authorization' => "Bearer {$this->tokenB}",
            'X-Company-ID' => $this->companyB->id,
        ])->getJson('/api/v1/social/oauth-credentials');

        $listB->assertStatus(200);
        $igForB = collect($listB->json('data'))->firstWhere('platform_code', 'instagram');
        $this->assertFalse($igForB['has_company_credential']);
        $this->assertNull($igForB['client_id']);

        $redirectB = $this->withHeaders([
            'Authorization' => "Bearer {$this->tokenB}",
            'X-Company-ID' => $this->companyB->id,
        ])->getJson("/api/v1/social/oauth/instagram/redirect?brand_id={$this->brandB->id}");
        $redirectB->assertStatus(400);

        // Updating without re-submitting client_secret preserves existing secret
        $updateRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->tokenA}",
            'X-Company-ID' => $this->companyA->id,
        ])->putJson('/api/v1/social/oauth-credentials/instagram', [
            'client_id' => 'company_a_ig_client_updated',
            'environment' => 'sandbox',
        ]);

        $updateRes->assertStatus(200)
            ->assertJsonPath('data.client_id', 'company_a_ig_client_updated')
            ->assertJsonPath('data.environment', 'sandbox')
            ->assertJsonPath('data.has_client_secret', true);

        $dbCred->refresh();
        $this->assertEquals('super_secret_company_a_value', $dbCred->getClientSecret());

        // Delete company credential
        $delRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->tokenA}",
            'X-Company-ID' => $this->companyA->id,
        ])->deleteJson('/api/v1/social/oauth-credentials/instagram');

        $delRes->assertStatus(200);
        $this->assertDatabaseMissing('integration_credentials', ['id' => $dbCred->id]);
    }
}
