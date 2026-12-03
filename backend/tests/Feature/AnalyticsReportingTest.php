<?php

namespace Tests\Feature;

use App\Modules\Analytics\Models\AnalyticsReport;
use App\Modules\Analytics\Models\PostMetric;
use App\Modules\Analytics\Models\SocialAccountMetric;
use App\Modules\Company\Models\Company;
use App\Modules\Auth\Models\User;
use App\Modules\Brand\Models\Brand;
use App\Modules\Content\Models\ContentPost;
use App\Modules\Publishing\Models\PublishingJob;
use App\Modules\Publishing\Models\PublishingResult;
use App\Modules\Social\Models\SocialAccount;
use App\Modules\Social\Models\SocialPlatform;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AnalyticsReportingTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Company $companyA;
    protected Company $companyB;
    protected Brand $brandA;
    protected string $token;
    protected ContentPost $postA;
    protected SocialAccount $accountA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->companyA = Company::where('slug', 'awakai-workspace')->first() ?? Company::first();
        $this->companyB = Company::create([
            'name' => 'Company Rival Ltd',
            'slug' => 'company-rival',
            'status' => 'active',
        ]);

        $this->user = User::where('email', 'admin@awakai.com')->first() ?? User::first();
        $this->token = $this->user->createToken('test_token')->plainTextToken;

        $this->brandA = Brand::firstOrCreate(
            ['company_id' => $this->companyA->id, 'slug' => 'demo-brand-analytics'],
            ['name' => 'Demo Brand Analytics', 'is_active' => true]
        );

        $platform = SocialPlatform::firstOrCreate(
            ['code' => 'instagram'],
            ['name' => 'Instagram', 'is_active' => true]
        );

        $this->accountA = SocialAccount::create([
            'company_id' => $this->companyA->id,
            'brand_id' => $this->brandA->id,
            'platform_id' => $platform->id,
            'platform_account_id' => 'ig_123456789',
            'account_name' => 'Demo Instagram Business',
            'username' => 'demobiz_ig',
            'account_type' => 'business',
            'connection_status' => 'connected',
            'connected_at' => Carbon::now(),
        ]);

        $this->postA = ContentPost::create([
            'company_id' => $this->companyA->id,
            'brand_id' => $this->brandA->id,
            'author_user_id' => $this->user->id,
            'title' => 'Top Performing Product Launch Post',
            'master_caption' => 'Peluncuran produk unggulan terbaru!',
            'status' => 'published',
            'published_at' => Carbon::now()->subDays(2),
        ]);

        $job = PublishingJob::create([
            'company_id' => $this->companyA->id,
            'post_id' => $this->postA->id,
            'social_account_id' => $this->accountA->id,
            'queue_name' => 'queue:publish-instagram',
            'idempotency_key' => 'idemp_analytics_test_1',
            'status' => 'success',
            'scheduled_at' => Carbon::now()->subDays(2),
            'completed_at' => Carbon::now()->subDays(2),
        ]);

        $result = PublishingResult::create([
            'publishing_job_id' => $job->id,
            'platform_post_id' => 'ig_post_999888',
            'external_post_url' => 'https://instagram.com/p/ig_post_999888',
            'performance_metrics' => [
                'likes' => 1250,
                'comments' => 140,
                'shares' => 85,
                'reach' => 18500,
                'impressions' => 24000,
            ],
            'published_at' => Carbon::now()->subDays(2),
        ]);

        // Rekam metrik ke post_metrics
        PostMetric::create([
            'company_id' => $this->companyA->id,
            'content_post_id' => $this->postA->id,
            'publishing_result_id' => $result->id,
            'social_account_id' => $this->accountA->id,
            'platform_post_id' => 'ig_post_999888',
            'platform' => 'instagram',
            'views_count' => 5200,
            'likes_count' => 1250,
            'comments_count' => 140,
            'shares_count' => 85,
            'reach_count' => 18500,
            'impressions_count' => 24000,
            'engagement_rate' => 7.97,
            'recorded_date' => Carbon::today()->subDays(2)->toDateString(),
        ]);
    }

    public function test_get_analytics_overview_calculates_correct_totals(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson('/api/v1/analytics/overview?period=7d');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'period' => ['start_date', 'end_date', 'days'],
                    'totals' => ['reach', 'impressions', 'views', 'interactions', 'likes', 'comments', 'shares', 'engagement_rate', 'published_posts'],
                    'growth_percentage' => ['reach', 'impressions', 'views', 'interactions', 'engagement_rate'],
                ],
            ]);

        $this->assertEquals(18500, $response->json('data.totals.reach'));
        $this->assertEquals(24000, $response->json('data.totals.impressions'));
        $this->assertEquals(1475, $response->json('data.totals.interactions')); // 1250 + 140 + 85
    }

    public function test_tenant_isolation_prevents_cross_company_metric_leak(): void
    {
        // Masukkan metrik untuk Company B
        $brandB = Brand::create([
            'company_id' => $this->companyB->id,
            'name' => 'Rival Brand B',
            'slug' => 'rival-brand-b',
            'is_active' => true,
        ]);

        $postB = ContentPost::create([
            'company_id' => $this->companyB->id,
            'brand_id' => $brandB->id,
            'author_user_id' => $this->user->id,
            'title' => 'Rival Company Post',
            'master_caption' => 'Confidential post content',
            'status' => 'published',
        ]);

        PostMetric::create([
            'company_id' => $this->companyB->id,
            'content_post_id' => $postB->id,
            'social_account_id' => $this->accountA->id,
            'platform_post_id' => 'rival_post_001',
            'platform' => 'instagram',
            'views_count' => 99999,
            'likes_count' => 88888,
            'comments_count' => 777,
            'shares_count' => 666,
            'reach_count' => 500000,
            'impressions_count' => 750000,
            'engagement_rate' => 18.0,
            'recorded_date' => Carbon::today()->toDateString(),
        ]);

        // Panggil endpoint menggunakan Company A context
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson('/api/v1/analytics/overview?period=7d');

        $response->assertStatus(200);
        // Total reach Company A tidak boleh tercampur dengan 500.000 reach Company B
        $this->assertEquals(18500, $response->json('data.totals.reach'));
    }

    public function test_get_platform_comparison_returns_breakdown(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson('/api/v1/analytics/platforms');

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $platforms = $response->json('data');
        $this->assertIsArray($platforms);
        $this->assertNotEmpty($platforms);

        $instagram = collect($platforms)->firstWhere('platform', 'instagram');
        $this->assertNotNull($instagram);
        $this->assertEquals(18500, $instagram['reach']);
    }

    public function test_get_time_series_returns_continuous_data(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson('/api/v1/analytics/time-series?period=7d');

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $series = $response->json('data');
        $this->assertCount(7, $series);
        $this->assertArrayHasKey('reach', $series[0]);
        $this->assertArrayHasKey('formatted_date', $series[0]);
    }

    public function test_get_top_performing_posts_lists_ranked_content(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson('/api/v1/analytics/top-posts?limit=5');

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $topPosts = $response->json('data');
        $this->assertNotEmpty($topPosts);
        $this->assertEquals('Top Performing Product Launch Post', $topPosts[0]['title']);
        $this->assertEquals(1250, $topPosts[0]['likes']);
    }

    public function test_generate_report_and_download_flow(): void
    {
        // 1. Generate Report Record
        $createResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->companyA->id,
        ])->postJson('/api/v1/analytics/reports/generate', [
            'export_format' => 'pdf',
            'report_type' => 'monthly',
            'title' => 'Laporan Kinerja Bulanan Resmi',
        ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.export_format', 'pdf');

        $reportId = $createResponse->json('data.id');

        // 2. Download Report
        $downloadResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->companyA->id,
        ])->get("/api/v1/analytics/reports/{$reportId}/download");

        $downloadResponse->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $downloadResponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $downloadResponse->streamedContent());

        // 3. Direct XLSX Export
        $xlsxResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->companyA->id,
        ])->post('/api/v1/analytics/export/excel');

        $xlsxResponse->assertStatus(200);
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $xlsxResponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('PK', $xlsxResponse->streamedContent());
    }

    public function test_sync_now_triggers_official_platform_sync(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'like_count' => 1500,
                'comments_count' => 200,
            ], 200),
        ]);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->companyA->id,
        ])->postJson('/api/v1/analytics/sync-now');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => ['synced_count', 'failed_count', 'errors'],
            ]);
    }
}
