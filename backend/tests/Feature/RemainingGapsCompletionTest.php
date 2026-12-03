<?php

namespace Tests\Feature;

use App\Mail\PasswordResetMail;
use App\Mail\TeamInvitationMail;
use App\Modules\AI\Adapters\OpenAIAdapter;
use App\Modules\AI\Jobs\AnalyzeVideoContentJob;
use App\Modules\AI\Models\CompanyAiProvider;
use App\Modules\Auth\Models\User;
use App\Modules\Brand\Models\Brand;
use App\Modules\Company\Models\Company;
use App\Modules\Publishing\DTOs\PublishPayloadDTO;
use App\Modules\Publishing\Jobs\PublishToSocialPlatformJob;
use App\Modules\Publishing\Models\PublishingJob;
use App\Modules\Social\Adapters\XAdapter;
use App\Modules\Social\Models\SocialAccount;
use App\Modules\Social\Models\SocialPlatform;
use App\Modules\Social\Models\SocialToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RemainingGapsCompletionTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;
    protected User $admin;
    protected User $superAdmin;
    protected Brand $brand;
    protected string $token;
    protected string $superAdminToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->company = Company::where('slug', 'awakai-workspace')->firstOrFail();
        $this->admin = User::where('email', 'admin@awakai.com')->firstOrFail();
        $this->superAdmin = User::where('email', 'superadmin@awakai.com')->firstOrFail();
        $this->token = $this->admin->createToken('test_admin')->plainTextToken;
        $this->superAdminToken = $this->superAdmin->createToken('test_sa')->plainTextToken;

        $this->brand = Brand::create([
            'company_id' => $this->company->id,
            'name' => 'Gaps Test Brand',
            'slug' => 'gaps-test-brand',
            'is_active' => true,
        ]);
    }

    public function test_video_generation_endpoint_dispatches_async_job_and_exposes_status_polling(): void
    {
        Queue::fake();

        $videoFile = UploadedFile::fake()->create('demo.mp4', 512, 'video/mp4');

        $res = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->post('/api/v1/ai/generate/from-video', [
            'brand_id' => $this->brand->id,
            'video' => $videoFile,
        ]);

        $res->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'queued');

        $jobId = $res->json('data.job_id');
        $this->assertNotEmpty($jobId);

        Queue::assertPushedOn('media-processing', AnalyzeVideoContentJob::class, function ($job) use ($jobId) {
            return $job->jobId === $jobId && $job->companyId === $this->company->id;
        });

        $pollRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->getJson("/api/v1/ai/video-jobs/{$jobId}");

        $pollRes->assertStatus(200)
            ->assertJsonPath('data.job_id', $jobId)
            ->assertJsonPath('data.status', 'queued');
    }

    public function test_ai_image_generation_and_whisper_transcription_work_with_openai(): void
    {
        $provider = new CompanyAiProvider([
            'company_id' => $this->company->id,
            'provider_name' => 'openai',
            'label' => 'Company OpenAI Key',
            'default_model_code' => 'gpt-4o-mini',
            'is_active' => true,
            'is_default' => true,
            'connection_status' => 'connected',
        ]);
        $provider->setApiKey('sk-openai-test-123');
        $provider->save();

        // Tiny valid 1x1 PNG encoded in base64
        $tinyPngB64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

        Http::fake([
            'https://api.openai.com/v1/images/generations' => Http::response([
                'data' => [[
                    'b64_json' => $tinyPngB64,
                    'revised_prompt' => 'Minimalist green SaaS banner',
                ]],
            ], 200),
            'https://api.openai.com/v1/audio/transcriptions' => Http::response([
                'text' => 'Halo semuanya ini demo transkrip Whisper.',
                'segments' => [
                    ['start' => 0.0, 'end' => 2.5, 'text' => 'Halo semuanya ini demo transkrip Whisper.'],
                ],
            ], 200),
        ]);

        $imgRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/ai/generate/image', [
            'prompt' => 'Modern green SaaS workspace illustration',
            'aspect_ratio' => '1:1',
            'save_to_media_library' => false,
        ]);

        $imgRes->assertStatus(200)
            ->assertJsonPath('data.provider_name', 'openai')
            ->assertJsonPath('data.model_used', 'dall-e-3');
        $this->assertStringStartsWith('data:image/png;base64,', (string) $imgRes->json('data.image_url'));

        // Test Whisper transcription helper directly on temp audio file
        $tmpAudio = tempnam(sys_get_temp_dir(), 'whisper_');
        file_put_contents($tmpAudio, 'MOCK_MP3_BYTES');
        $whisper = (new OpenAIAdapter())->transcribeAudio($tmpAudio, $this->company->id, 'id');
        @unlink($tmpAudio);

        $this->assertTrue($whisper['success']);
        $this->assertCount(1, $whisper['segments']);
        $this->assertEquals('Halo semuanya ini demo transkrip Whisper.', $whisper['text']);
    }

    public function test_forgot_password_and_team_invitation_dispatch_real_mailables(): void
    {
        Mail::fake();
        \App\Modules\Company\Models\UsageQuota::where('company_id', $this->company->id)->update(['used_team_members' => 0]);

        $forgotRes = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => $this->admin->email,
        ]);
        $forgotRes->assertStatus(200);
        Mail::assertSent(PasswordResetMail::class, fn ($mail) => $mail->hasTo($this->admin->email));

        $inviteRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/team/members/invite', [
            'email' => 'newmember@awakai.com',
            'name' => 'New Member',
            'role' => 'content_creator',
        ]);
        $inviteRes->assertStatus(201);
        Mail::assertSent(TeamInvitationMail::class, fn ($mail) => $mail->hasTo('newmember@awakai.com'));
    }

    public function test_x_media_upload_and_pinterest_boards_endpoint(): void
    {
        $xPlat = SocialPlatform::where('code', 'x')->firstOrFail();
        $xAccount = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $xPlat->id,
            'platform_account_id' => 'x-acc-1',
            'account_name' => 'AwakAi X',
            'username' => 'awakai_id',
            'connection_status' => 'connected',
        ]);
        $xTok = new SocialToken(['social_account_id' => $xAccount->id]);
        $xTok->setAccessToken('x-token-123');
        $xTok->save();

        $pinPlat = SocialPlatform::where('code', 'pinterest')->firstOrFail();
        $pinAccount = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $pinPlat->id,
            'platform_account_id' => 'pin-acc-1',
            'account_name' => 'AwakAi Pinterest',
            'connection_status' => 'connected',
        ]);
        $pinTok = new SocialToken(['social_account_id' => $pinAccount->id]);
        $pinTok->setAccessToken('pin-token-123');
        $pinTok->save();

        Http::fake([
            'https://awakai.test/banner.jpg' => Http::response('MOCK_IMAGE_BYTES', 200),
            'https://upload.twitter.com/1.1/media/upload.json' => Http::response([
                'media_id_string' => '9988776655',
            ], 200),
            'https://api.twitter.com/2/tweets' => Http::response([
                'data' => ['id' => 'tweet_12345'],
            ], 201),
            'https://api.pinterest.com/v5/boards*' => Http::response([
                'items' => [
                    ['id' => 'board_001', 'name' => 'Marketing Ideas', 'privacy' => 'PUBLIC'],
                ],
            ], 200),
        ]);

        $pubResult = (new XAdapter())->publish($xAccount, new PublishPayloadDTO(
            postId: 'post-x-1',
            caption: 'Hello X with media!',
            mediaUrls: ['https://awakai.test/banner.jpg'],
            mediaType: 'image'
        ));
        $this->assertTrue($pubResult->success);
        $this->assertEquals('tweet_12345', $pubResult->platformPostId);

        $boardsRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->getJson("/api/v1/social/accounts/{$pinAccount->id}/boards");

        $boardsRes->assertStatus(200)
            ->assertJsonPath('data.0.id', 'board_001')
            ->assertJsonPath('data.0.name', 'Marketing Ideas');
    }

    public function test_super_admin_can_retry_queue_job_and_manage_system_settings(): void
    {
        Queue::fake();

        $plat = SocialPlatform::where('code', 'instagram')->firstOrFail();
        $acc = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $plat->id,
            'platform_account_id' => 'ig-acc-retry',
            'account_name' => 'IG Retry Account',
            'connection_status' => 'connected',
        ]);

        $post = \App\Modules\Content\Models\ContentPost::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'author_user_id' => $this->admin->id,
            'title' => 'Failed Post Retry',
            'master_caption' => 'Retry caption',
            'status' => 'failed',
        ]);

        $job = PublishingJob::create([
            'company_id' => $this->company->id,
            'post_id' => $post->id,
            'social_account_id' => $acc->id,
            'queue_name' => 'publish-instagram',
            'idempotency_key' => 'retry-idem-1',
            'status' => 'failed',
            'error_message' => 'Simulated timeout',
            'scheduled_at' => now()->subMinute(),
        ]);

        $retryRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->superAdminToken}",
        ])->postJson("/api/v1/admin/queue-jobs/{$job->id}/retry");

        $retryRes->assertStatus(200)
            ->assertJsonPath('data.status', 'queued');

        Queue::assertPushed(PublishToSocialPlatformJob::class);

        $putSetting = $this->withHeaders([
            'Authorization' => "Bearer {$this->superAdminToken}",
        ])->putJson('/api/v1/admin/system-settings', [
            'key' => 'maintenance_mode',
            'value' => ['enabled' => false],
            'description' => 'Global maintenance flag',
        ]);

        $putSetting->assertStatus(200)
            ->assertJsonPath('data.key', 'maintenance_mode');

        $getSettings = $this->withHeaders([
            'Authorization' => "Bearer {$this->superAdminToken}",
        ])->getJson('/api/v1/admin/system-settings');

        $getSettings->assertStatus(200);
        $this->assertTrue(collect($getSettings->json('data'))->contains('key', 'maintenance_mode'));
    }
}
