<?php

namespace Tests\Feature;

use App\Modules\Company\Models\Company;
use App\Modules\Auth\Models\User;
use App\Modules\Brand\Models\Brand;
use App\Modules\Content\Models\ContentPost;
use App\Modules\Publishing\Jobs\PublishToSocialPlatformJob;
use App\Modules\Publishing\Models\PublishingJob;
use App\Modules\Publishing\Models\PublishingResult;
use App\Modules\Social\Models\SocialAccount;
use App\Modules\Social\Models\SocialPlatform;
use App\Modules\Social\Models\SocialToken;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PublishingEngineTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Company $company;
    protected Brand $brand;
    protected SocialAccount $igAccount;
    protected SocialAccount $tgAccount;
    protected ContentPost $post;
    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->company = Company::where('slug', 'demo-brand-agency')->first() ?? Company::first();
        $this->user = User::where('email', 'owner@awakai.test')->first() ?? User::first();
        $this->token = $this->user->createToken('test_token')->plainTextToken;

        $this->brand = Brand::firstOrCreate(
            ['company_id' => $this->company->id, 'slug' => 'demo-brand'],
            [
                'name' => 'Demo Brand',
                'brand_voice' => 'Empowering and dynamic',
                'is_active' => true,
            ]
        );

        $igPlatform = SocialPlatform::where('code', 'instagram')->first();
        $this->igAccount = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $igPlatform->id,
            'platform_account_id' => '178414000000000',
            'account_name' => 'Demo IG Business',
            'connection_status' => 'connected',
        ]);
        (new SocialToken(['social_account_id' => $this->igAccount->id]))->setAccessToken('MOCK_IG_TOKEN')->save();

        $tgPlatform = SocialPlatform::where('code', 'telegram')->first();
        $this->tgAccount = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $tgPlatform->id,
            'platform_account_id' => '@demo_channel',
            'account_name' => 'Demo TG Channel',
            'connection_status' => 'connected',
        ]);
        (new SocialToken(['social_account_id' => $this->tgAccount->id]))->setAccessToken('123456789:TG_TOKEN')->save();

        $this->post = ContentPost::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'author_user_id' => $this->user->id,
            'title' => 'Product Launch Announcement',
            'master_caption' => 'Exciting news! Our new AI feature is live.',
            'master_hashtags' => ['#AI', '#Launch'],
            'status' => 'approved',
            'scheduled_at' => Carbon::now()->subMinutes(5), // Ready to publish
        ]);
    }

    public function test_publish_now_queues_jobs_to_dedicated_platform_queues(): void
    {
        Queue::fake();

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/publishing/publish-now', [
            'post_id' => $this->post->id,
            'target_account_ids' => [$this->igAccount->id, $this->tgAccount->id],
        ]);

        $response->assertStatus(202);
        $response->assertJsonPath('data.dispatched_count', 2);
        $response->assertJsonPath('data.status', 'publishing');

        Queue::assertPushedOn('queue:publish-instagram', PublishToSocialPlatformJob::class);
        Queue::assertPushedOn('queue:publish-telegram', PublishToSocialPlatformJob::class);

        $this->assertDatabaseHas('publishing_jobs', [
            'post_id' => $this->post->id,
            'social_account_id' => $this->igAccount->id,
            'queue_name' => 'queue:publish-instagram',
            'status' => 'queued',
        ]);

        $this->assertDatabaseHas('publishing_jobs', [
            'post_id' => $this->post->id,
            'social_account_id' => $this->tgAccount->id,
            'queue_name' => 'queue:publish-telegram',
            'status' => 'queued',
        ]);
    }

    public function test_publish_job_execution_with_atomic_lock_and_success_flow(): void
    {
        // Test with Telegram text post
        $jobRecord = PublishingJob::create([
            'company_id' => $this->company->id,
            'post_id' => $this->post->id,
            'social_account_id' => $this->tgAccount->id,
            'queue_name' => 'queue:publish-telegram',
            'idempotency_key' => 'unique_key_1',
            'attempt_count' => 0,
            'scheduled_at' => Carbon::now(),
            'status' => 'queued',
        ]);

        Http::fake([
            'https://api.telegram.org/bot123456789:TG_TOKEN/sendMessage' => Http::response([
                'ok' => true,
                'result' => [
                    'message_id' => 998877,
                    'chat' => ['id' => 123456, 'title' => 'Demo TG Channel'],
                ],
            ], 200),
        ]);

        $job = new PublishToSocialPlatformJob($jobRecord->id);
        $job->handle();

        $jobRecord->refresh();
        $this->assertEquals('success', $jobRecord->status);
        $this->assertNotNull($jobRecord->completed_at);
        $this->assertEquals(1, $jobRecord->attempt_count);

        $this->assertDatabaseHas('publishing_results', [
            'publishing_job_id' => $jobRecord->id,
            'platform_post_id' => '998877',
        ]);

        $this->assertDatabaseHas('publishing_logs', [
            'publishing_job_id' => $jobRecord->id,
            'level' => 'info',
        ]);

        $this->post->refresh();
        $this->assertEquals('published', $this->post->status);
    }

    public function test_publish_job_idempotency_prevents_duplicate_post(): void
    {
        $jobRecord = PublishingJob::create([
            'company_id' => $this->company->id,
            'post_id' => $this->post->id,
            'social_account_id' => $this->tgAccount->id,
            'queue_name' => 'queue:publish-telegram',
            'idempotency_key' => 'unique_key_idempotent',
            'attempt_count' => 1,
            'scheduled_at' => Carbon::now(),
            'status' => 'success', // Already succeeded
            'completed_at' => Carbon::now(),
        ]);

        Http::fake();

        $job = new PublishToSocialPlatformJob($jobRecord->id);
        $job->handle();

        // Http should NOT have received any requests
        Http::assertNothingSent();
    }

    public function test_manual_retry_endpoint(): void
    {
        Queue::fake();

        $jobRecord = PublishingJob::create([
            'company_id' => $this->company->id,
            'post_id' => $this->post->id,
            'social_account_id' => $this->tgAccount->id,
            'queue_name' => 'queue:publish-telegram',
            'idempotency_key' => 'unique_key_failed',
            'attempt_count' => 1,
            'scheduled_at' => Carbon::now(),
            'status' => 'failed',
            'error_message' => 'Simulated API network timeout',
        ]);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson("/api/v1/publishing/jobs/{$jobRecord->id}/retry");

        $response->assertStatus(202);
        $jobRecord->refresh();
        $this->assertEquals('queued', $jobRecord->status);
        $this->assertNull($jobRecord->error_message);

        Queue::assertPushedOn('queue:publish-telegram', PublishToSocialPlatformJob::class);
    }

    public function test_cancel_queued_job(): void
    {
        $jobRecord = PublishingJob::create([
            'company_id' => $this->company->id,
            'post_id' => $this->post->id,
            'social_account_id' => $this->tgAccount->id,
            'queue_name' => 'queue:publish-telegram',
            'idempotency_key' => 'unique_key_cancel',
            'attempt_count' => 0,
            'scheduled_at' => Carbon::now()->addHour(),
            'status' => 'queued',
        ]);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson("/api/v1/publishing/jobs/{$jobRecord->id}/cancel");

        $response->assertStatus(200);
        $jobRecord->refresh();
        $this->assertEquals('cancelled', $jobRecord->status);
    }

    public function test_dispatch_scheduled_posts_command(): void
    {
        Queue::fake();

        // Ensure post has variant for Instagram
        $this->post->variants()->create([
            'platform_id' => $this->igAccount->platform_id,
            'custom_caption' => 'Custom IG Scheduled caption',
        ]);

        $exitCode = Artisan::call('publishing:dispatch-scheduled');
        $this->assertEquals(0, $exitCode);

        $this->post->refresh();
        $this->assertEquals('publishing', $this->post->status);

        Queue::assertPushedOn('queue:publish-instagram', PublishToSocialPlatformJob::class);
    }
}
