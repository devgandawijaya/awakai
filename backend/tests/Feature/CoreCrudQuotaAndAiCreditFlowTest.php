<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Company\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CoreCrudQuotaAndAiCreditFlowTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;
    protected User $admin;
    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->company = Company::where('slug', 'awakai-workspace')->firstOrFail();
        $this->admin = User::where('email', 'admin@awakai.com')->firstOrFail();
        $this->token = $this->admin->createToken('test_admin')->plainTextToken;
    }

    public function test_seeder_only_creates_admin_users_with_zero_fake_usage_quotas(): void
    {
        $this->assertEquals(2, User::count());
        $this->assertNotNull(User::where('email', 'superadmin@awakai.com')->first());
        $this->assertNotNull(User::where('email', 'admin@awakai.com')->first());
        $this->assertEquals(1, Company::count());

        $profileRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->getJson('/api/v1/company/profile');

        $profileRes->assertStatus(200)
            ->assertJsonPath('data.quotas.used_brands', 0)
            ->assertJsonPath('data.quotas.used_social_accounts', 0)
            ->assertJsonPath('data.quotas.used_monthly_posts', 0)
            ->assertJsonPath('data.quotas.has_connected_ai', false)
            ->assertJsonPath('data.quotas.ai_credit_balance', 0)
            ->assertJsonPath('data.quotas.ai_mode', 'unconnected');
    }

    public function test_brand_crud_and_search_succeeds_without_false_quota_error(): void
    {
        // Insert first brand
        $createRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/brands', [
            'name' => 'Awak Green Coffee',
            'brand_voice' => 'Hangat dan ramah lingkungan',
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.name', 'Awak Green Coffee');
        $brandId = $createRes->json('data.id');

        // Search hit & miss
        $searchHit = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->getJson('/api/v1/brands?search=green');
        $searchHit->assertStatus(200);
        $this->assertCount(1, $searchHit->json('data'));

        $searchMiss = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->getJson('/api/v1/brands?search=nonexistent');
        $searchMiss->assertStatus(200);
        $this->assertCount(0, $searchMiss->json('data'));

        // Update brand
        $updateRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->putJson("/api/v1/brands/{$brandId}", [
            'name' => 'Awak Green Roastery',
            'brand_voice' => 'Profesional',
        ]);
        $updateRes->assertStatus(200)
            ->assertJsonPath('data.name', 'Awak Green Roastery');

        // Delete brand & confirm quota returns to 0 so new brand can be added cleanly
        $delRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->deleteJson("/api/v1/brands/{$brandId}");
        $delRes->assertStatus(200);

        $recreateRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/brands', [
            'name' => 'Replacement Brand',
        ]);
        $recreateRes->assertStatus(201);
    }

    public function test_ai_credits_reflect_company_active_byok_provider_and_usage(): void
    {
        $brandRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/brands', ['name' => 'BYOK Brand']);
        $brandId = $brandRes->json('data.id');

        // Register company OpenAI BYOK provider
        $provRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/ai/providers', [
            'provider_name' => 'openai',
            'label' => 'Company OpenAI Key',
            'api_key' => 'sk-test-company-openai-123',
            'default_model_code' => 'gpt-4o-mini',
            'is_default' => true,
        ]);
        $provRes->assertStatus(201);

        // /ai/credits reflects company BYOK provider
        $creditsRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->getJson('/api/v1/ai/credits');
        $creditsRes->assertStatus(200)
            ->assertJsonPath('data.has_connected_ai', true)
            ->assertJsonPath('data.mode', 'byok')
            ->assertJsonPath('data.active_provider.provider_name', 'openai')
            ->assertJsonPath('data.active_provider.default_model_code', 'gpt-4o-mini');

        // /ai/models prioritizes company default model in meta
        $modelsRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->getJson('/api/v1/ai/models');
        $modelsRes->assertStatus(200)
            ->assertJsonPath('meta.has_byok', true)
            ->assertJsonPath('meta.company_default_model', 'gpt-4o-mini');

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [
                    ['message' => ['content' => json_encode([
                        'captions' => [[
                            'hook' => 'BYOK Hook',
                            'body' => 'Generated via company OpenAI key',
                            'call_to_action' => 'Try now',
                            'hashtags' => ['#byok'],
                        ]],
                    ])]],
                ],
                'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 80],
            ], 200),
        ]);

        // Generate caption deducts 0 platform credits and tracks company token/USD telemetry
        $genRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/ai/generate/caption', [
            'brand_id' => $brandId,
            'topic' => 'Launch BYOK',
            'model' => 'gpt-4o-mini',
        ]);
        $genRes->assertStatus(200)
            ->assertJsonPath('data.credits_used', 0)
            ->assertJsonPath('data.remaining_credits', 5000)
            ->assertJsonPath('data.is_byok', true);

        $afterCredits = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->getJson('/api/v1/ai/credits');
        $afterCredits->assertStatus(200)
            ->assertJsonPath('data.total_prompt_tokens', 120)
            ->assertJsonPath('data.total_completion_tokens', 80);
    }

    public function test_content_automation_and_search_crud_works_without_sql_errors(): void
    {
        $brandId = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/brands', ['name' => 'CRUD Brand'])->json('data.id');

        // Content Post Create -> Search -> Update -> Delete
        $postRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/content/posts', [
            'brand_id' => $brandId,
            'title' => 'Promo Panen Raya',
            'master_caption' => 'Diskon hijau spesial minggu ini',
        ]);
        $postRes->assertStatus(201);
        $postId = $postRes->json('data.id');

        $searchRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->getJson('/api/v1/content/posts?search=panen');
        $searchRes->assertStatus(200);
        $this->assertCount(1, $searchRes->json('data'));

        $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->putJson("/api/v1/content/posts/{$postId}", [
            'brand_id' => $brandId,
            'title' => 'Promo Panen Updated',
            'master_caption' => 'Caption diperbarui',
        ])->assertStatus(200)->assertJsonPath('data.title', 'Promo Panen Updated');

        $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->deleteJson("/api/v1/content/posts/{$postId}")->assertStatus(200);

        // Automation Create -> Search -> Delete
        $autoRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/automations', [
            'brand_id' => $brandId,
            'name' => 'Daily Green Tips',
            'approval_mode' => 'manual_approval',
            'topics' => ['Eco Living'],
            'target_account_ids' => [(string) \Illuminate\Support\Str::uuid()],
        ]);
        $autoRes->assertStatus(201);
        $autoId = $autoRes->json('data.id');

        $autoSearch = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->getJson('/api/v1/automations?search=green');
        $autoSearch->assertStatus(200);
        $this->assertCount(1, $autoSearch->json('data'));

        $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->deleteJson("/api/v1/automations/{$autoId}")->assertStatus(200);
    }

    public function test_flysystem_s3_driver_class_exists_and_media_upload_search_delete_works(): void
    {
        $this->assertTrue(class_exists(\League\Flysystem\AwsS3V3\PortableVisibilityConverter::class));
        \Illuminate\Support\Facades\Storage::fake('s3');

        $file = \Illuminate\Http\UploadedFile::fake()->image('hero_banner.png', 800, 600);
        $uploadRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->post('/api/v1/media/upload', ['file' => $file]);

        $uploadRes->assertStatus(202)
            ->assertJsonPath('data.original_filename', 'hero_banner.png');
        $assetId = $uploadRes->json('data.id');

        $searchRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->getJson('/api/v1/media/assets?search=hero');
        $searchRes->assertStatus(200);
        $this->assertCount(1, $searchRes->json('data'));

        $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->deleteJson("/api/v1/media/{$assetId}")->assertStatus(200);
    }
}
