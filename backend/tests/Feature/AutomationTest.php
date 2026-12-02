<?php

namespace Tests\Feature;

use App\Modules\AI\Models\CompanyAiProvider;
use App\Modules\Auth\Models\User;
use App\Modules\Automation\Jobs\RunAutomationPipelineJob;
use App\Modules\Automation\Models\Automation;
use App\Modules\Automation\Models\AutomationExecution;
use App\Modules\Automation\Services\AutomationService;
use App\Modules\Brand\Models\Brand;
use App\Modules\Company\Models\Company;
use App\Modules\Social\Models\SocialAccount;
use App\Modules\Social\Models\SocialPlatform;
use App\Modules\Social\Models\SocialToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AutomationTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;
    protected User $user;
    protected Brand $brand;
    protected SocialAccount $account;
    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->company = Company::where('slug', 'awakai-workspace')->first() ?? Company::first();
        $this->user = User::where('email', 'admin@awakai.com')->first() ?? User::first();
        $this->token = $this->user->createToken('test_token')->plainTextToken;

        $provider = new CompanyAiProvider([
            'company_id' => $this->company->id,
            'provider_name' => 'gemini',
            'label' => 'Automation Gemini Provider',
            'default_model_code' => 'gemini-2.0-flash',
            'is_active' => true,
            'is_default' => true,
            'connection_status' => 'connected',
        ]);
        $provider->setApiKey('test-gemini-byok-key');
        $provider->save();
        $this->brand = Brand::firstOrCreate(
            ['company_id' => $this->company->id, 'slug' => 'demo-brand'],
            ['name' => 'Demo Brand Tech', 'is_active' => true]
        );

        $platform = SocialPlatform::where('code', 'linkedin')->firstOrFail();
        $this->account = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $platform->id,
            'platform_account_id' => 'li-org-1',
            'account_name' => 'AwakAi LinkedIn',
            'connection_status' => 'connected',
        ]);
        $tok = new SocialToken(['social_account_id' => $this->account->id]);
        $tok->setAccessToken('li-test-token');
        $tok->save();
    }

    public function test_manual_approval_automation_creates_pending_post_and_prevents_duplicates(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'title' => 'Enterprise AI Governance',
                            'master_caption' => 'Consistent governance powers scalable social teams.',
                            'master_hashtags' => ['#EnterpriseAI'],
                            'variants' => [[
                                'platform_code' => 'linkedin',
                                'caption' => 'Consistent governance powers scalable social teams.',
                                'hashtags' => ['#EnterpriseAI'],
                            ]],
                            'strategy_recommendation' => 'Post weekly thought-leadership breakdowns.',
                        ]),
                    ]]],
                ]],
                'usageMetadata' => ['promptTokenCount' => 60, 'candidatesTokenCount' => 50],
            ], 200),
        ]);

        $automation = Automation::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'name' => 'Weekly LinkedIn Thought Leadership',
            'status' => 'active',
            'approval_mode' => 'manual_approval',
            'topics' => ['Enterprise AI Governance'],
            'target_account_ids' => [$this->account->id],
            'daily_limit' => 5,
        ]);

        $service = app(AutomationService::class);

        // First execution creates pending_approval post
        $exec1 = AutomationExecution::create([
            'company_id' => $this->company->id,
            'automation_id' => $automation->id,
            'idempotency_key' => 'idem-1',
            'status' => 'queued',
        ]);
        $res1 = $service->executePipeline($exec1);
        $this->assertEquals('awaiting_approval', $res1->status);
        $this->assertDatabaseHas('content_posts', [
            'id' => $res1->content_post_id,
            'status' => 'pending_approval',
        ]);

        // Second execution with identical caption is detected as duplicate
        $exec2 = AutomationExecution::create([
            'company_id' => $this->company->id,
            'automation_id' => $automation->id,
            'idempotency_key' => 'idem-2',
            'status' => 'queued',
        ]);
        $res2 = $service->executePipeline($exec2);
        $this->assertEquals('skipped_duplicate', $res2->status);
    }

    public function test_emergency_stop_halts_active_automations_and_queued_executions(): void
    {
        Queue::fake();

        $headers = [
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ];

        $createRes = $this->withHeaders($headers)->postJson('/api/v1/automations', [
            'brand_id' => $this->brand->id,
            'name' => 'Daily Promo Bot',
            'approval_mode' => 'fully_autonomous',
            'topics' => ['New Product Features'],
            'target_account_ids' => [$this->account->id],
        ]);
        $createRes->assertStatus(201);
        $autoId = $createRes->json('data.id');

        $this->withHeaders($headers)->postJson("/api/v1/automations/{$autoId}/trigger", [
            'window_key' => '202612011500',
        ])->assertStatus(201);

        Queue::assertPushedOn('ai-automation', RunAutomationPipelineJob::class);

        $stopRes = $this->withHeaders($headers)->postJson('/api/v1/automations/emergency-stop', [
            'reason' => 'Campaign paused by compliance',
        ]);
        $stopRes->assertStatus(200);
        $this->assertDatabaseHas('automations', [
            'id' => $autoId,
            'status' => 'emergency_stopped',
        ]);
    }
}
