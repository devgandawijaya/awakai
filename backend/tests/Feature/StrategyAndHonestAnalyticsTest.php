<?php

namespace Tests\Feature;

use App\Modules\AI\Models\CompanyAiProvider;
use App\Modules\Analytics\Services\MetricsSyncService;
use App\Modules\Auth\Models\User;
use App\Modules\Brand\Models\Brand;
use App\Modules\Company\Models\Company;
use App\Modules\Content\Models\ContentPost;
use App\Modules\Publishing\Models\PublishingJob;
use App\Modules\Publishing\Models\PublishingResult;
use App\Modules\Social\Models\SocialAccount;
use App\Modules\Social\Models\SocialPlatform;
use App\Modules\Social\Models\SocialToken;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StrategyAndHonestAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;
    protected User $user;
    protected Brand $brand;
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
            'label' => 'Strategy Gemini Provider',
            'default_model_code' => 'gemini-2.0-flash',
            'is_active' => true,
            'is_default' => true,
            'connection_status' => 'connected',
        ]);
        $provider->setApiKey('test-gemini-strategy-key');
        $provider->save();
        $this->brand = Brand::firstOrCreate(
            ['company_id' => $this->company->id, 'slug' => 'demo-brand'],
            ['name' => 'Demo Brand Tech', 'is_active' => true]
        );
    }

    public function test_metrics_sync_does_not_fabricate_unavailable_reach_or_impressions(): void
    {
        $platform = SocialPlatform::where('code', 'instagram')->firstOrFail();
        $account = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $platform->id,
            'platform_account_id' => 'ig_honest_1',
            'account_name' => 'Honest IG',
            'connection_status' => 'connected',
        ]);
        $tok = new SocialToken(['social_account_id' => $account->id]);
        $tok->setAccessToken('ig-token');
        $tok->save();

        $post = ContentPost::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'author_user_id' => $this->user->id,
            'title' => 'Honest Metric Post',
            'status' => 'published',
            'published_at' => Carbon::now()->subHour(),
        ]);

        $job = PublishingJob::create([
            'company_id' => $this->company->id,
            'post_id' => $post->id,
            'social_account_id' => $account->id,
            'queue_name' => 'queue:publish-instagram',
            'idempotency_key' => 'idem_honest_1',
            'status' => 'success',
            'scheduled_at' => Carbon::now()->subHour(),
        ]);

        $result = PublishingResult::create([
            'publishing_job_id' => $job->id,
            'platform_post_id' => 'ig_media_777',
            'published_at' => Carbon::now()->subHour(),
        ]);

        // Instagram basic API returns only like_count and comments_count (no reach/impressions)
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'id' => 'ig_media_777',
                'like_count' => 100,
                'comments_count' => 25,
            ], 200),
        ]);

        $metric = app(MetricsSyncService::class)->syncSingleResult($result);
        $this->assertEquals(100, $metric->likes_count);
        $this->assertEquals(25, $metric->comments_count);
        $this->assertEquals(0, $metric->reach_count);
        $this->assertEquals(0, $metric->impressions_count);
        $this->assertEquals('available', $metric->metric_availability['likes']);
        $this->assertEquals('unavailable', $metric->metric_availability['reach']);
        $this->assertEquals('unavailable', $metric->metric_availability['impressions']);
    }

    public function test_ai_content_strategy_generates_plan_and_promotes_item_to_draft(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'title' => 'Q4 Weekly Growth Strategy',
                            'topic_recommendations' => [
                                ['topic' => 'Customer Case Study', 'rationale' => 'High saves potential', 'basis' => 'estimate'],
                            ],
                            'keyword_recommendations' => ['#SaaS', '#Automation'],
                            'audience_insights' => ['summary' => 'Decision makers', 'data_basis' => 'estimated_from_brand_profile'],
                            'content_gaps' => [['gap' => 'Short video tutorials', 'opportunity' => '9:16 Reels']],
                            'performance_evaluation' => ['summary' => 'Limited historical metrics', 'assumptions' => ['Baseline 2 posts/week']],
                            'ai_recommendations' => ['Test 9:16 product walkthroughs'],
                            'planned_items' => [
                                [
                                    'day_offset' => 1,
                                    'platform_code' => 'instagram',
                                    'content_format' => 'carousel',
                                    'topic' => '5 Ways to Automate Content',
                                    'keywords' => ['#AwakAi', '#Workflow'],
                                    'brief' => '5-slide carousel showing before/after workflow.',
                                ],
                            ],
                        ]),
                    ]]],
                ]],
                'usageMetadata' => ['promptTokenCount' => 90, 'candidatesTokenCount' => 110],
            ], 200),
        ]);

        $headers = [
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ];

        $genRes = $this->withHeaders($headers)->postJson('/api/v1/strategy/generate', [
            'brand_id' => $this->brand->id,
            'period_type' => 'weekly',
            'goals' => ['Increase qualified leads'],
        ]);

        $genRes->assertStatus(201);
        $genRes->assertJsonPath('data.title', 'Q4 Weekly Growth Strategy');
        $itemId = $genRes->json('data.items.0.id');
        $this->assertNotEmpty($itemId);

        $promoteRes = $this->withHeaders($headers)->postJson("/api/v1/strategy/items/{$itemId}/promote");
        $promoteRes->assertStatus(201);
        $promoteRes->assertJsonPath('data.status', 'drafted');
    }
}
