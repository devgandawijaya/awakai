<?php

namespace Tests\Feature;

use App\Modules\Company\Models\Company;
use App\Modules\Auth\Models\User;
use App\Modules\Brand\Models\Brand;
use App\Modules\Publishing\DTOs\PublishPayloadDTO;
use App\Modules\Social\Adapters\FacebookAdapter;
use App\Modules\Social\Adapters\InstagramAdapter;
use App\Modules\Social\Adapters\LinkedInAdapter;
use App\Modules\Social\Adapters\SocialPublisherFactory;
use App\Modules\Social\Adapters\TelegramAdapter;
use App\Modules\Social\Adapters\TikTokAdapter;
use App\Modules\Social\Adapters\YouTubeAdapter;
use App\Modules\Social\Models\IntegrationCredential;
use App\Modules\Social\Models\SocialAccount;
use App\Modules\Social\Models\SocialPlatform;
use App\Modules\Social\Models\SocialToken;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SocialIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Company $company;
    protected Brand $brand;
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
                'brand_voice' => 'Professional and friendly',
                'is_active' => true,
            ]
        );
    }

    public function test_oauth_redirect_url_generation(): void
    {
        $platform = SocialPlatform::where('code', 'instagram')->first();
        IntegrationCredential::updateOrCreate(
            ['platform_id' => $platform->id],
            [
                'client_id' => 'meta_test_client_id',
                'encrypted_client_secret' => Crypt::encryptString('meta_test_secret'),
                'redirect_url' => 'https://awakai.test/api/v1/social/oauth/instagram/callback',
            ]
        );

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->getJson("/api/v1/social/oauth/instagram/redirect?brand_id={$this->brand->id}");

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'data' => ['auth_url'],
        ]);

        $this->assertStringContainsString('https://www.facebook.com/v19.0/dialog/oauth', $response->json('data.auth_url'));
        $this->assertStringContainsString('client_id=meta_test_client_id', $response->json('data.auth_url'));
    }

    public function test_telegram_bot_connection(): void
    {
        Http::fake([
            'https://api.telegram.org/bot123456789:TEST_BOT_TOKEN/getMe' => Http::response([
                'ok' => true,
                'result' => [
                    'id' => 123456789,
                    'is_bot' => true,
                    'first_name' => 'AwakAi Test Bot',
                    'username' => 'awakai_test_bot',
                ],
            ], 200),
        ]);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/social/accounts/telegram', [
            'brand_id' => $this->brand->id,
            'bot_token' => '123456789:TEST_BOT_TOKEN',
            'chat_id' => '@awakai_channel',
            'account_name' => 'AwakAi Official Telegram',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.account_name', 'AwakAi Official Telegram');
        $response->assertJsonPath('data.connection_status', 'connected');

        $accountId = $response->json('data.id');
        $account = SocialAccount::find($accountId);
        $this->assertNotNull($account);
        $this->assertEquals('123456789:TEST_BOT_TOKEN', $account->token->getAccessToken());
    }

    public function test_social_account_health_check_and_disconnect(): void
    {
        $platform = SocialPlatform::where('code', 'telegram')->first();
        $account = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $platform->id,
            'platform_account_id' => '@test_channel',
            'account_name' => 'Test Channel',
            'connection_status' => 'connected',
        ]);

        $socialToken = new SocialToken(['social_account_id' => $account->id]);
        $socialToken->setAccessToken('123456789:MOCK_TOKEN');
        $socialToken->save();

        Http::fake([
            'https://api.telegram.org/bot123456789:MOCK_TOKEN/getMe' => Http::response([
                'ok' => true,
                'result' => ['id' => 123456789, 'is_bot' => true],
            ], 200),
        ]);

        // Health check
        $healthRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson("/api/v1/social/accounts/{$account->id}/health-check");

        $healthRes->assertStatus(200);
        $healthRes->assertJsonPath('data.token_valid', true);

        // Disconnect
        $deleteRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->deleteJson("/api/v1/social/accounts/{$account->id}");

        $deleteRes->assertStatus(200);
        $this->assertDatabaseMissing('social_accounts', ['id' => $account->id]);
    }

    public function test_instagram_adapter_validation_and_publishing(): void
    {
        $adapter = SocialPublisherFactory::make('instagram');

        // Validation test: text only should fail on Instagram
        $invalidPayload = new PublishPayloadDTO(
            postId: 'test-post-1',
            caption: 'Text only post',
            mediaUrls: [],
            mediaType: 'text'
        );
        $validation = $adapter->validate($invalidPayload);
        $this->assertFalse($validation->isValid);
        $this->assertStringContainsString('requires at least one image or video', $validation->errors[0]);

        // Publishing test with image
        $validPayload = new PublishPayloadDTO(
            postId: 'test-post-2',
            caption: 'Beautiful sunset photo! #nature #sunset',
            hashtags: ['#nature', '#sunset'],
            mediaUrls: ['https://awakai.test/storage/sunset.jpg'],
            mediaType: 'image'
        );

        $platform = SocialPlatform::where('code', 'instagram')->first();
        $account = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $platform->id,
            'platform_account_id' => '178414000000000',
            'account_name' => 'Demo IG Business',
            'connection_status' => 'connected',
        ]);
        $token = new SocialToken(['social_account_id' => $account->id]);
        $token->setAccessToken('EAA_IG_MOCK_TOKEN');
        $token->save();

        Http::fake([
            'https://graph.facebook.com/v19.0/178414000000000/media' => Http::response(['id' => '179999999999999'], 200),
            'https://graph.facebook.com/v19.0/178414000000000/media_publish' => Http::response(['id' => '180000000000001'], 200),
        ]);

        $publishResult = $adapter->publish($account, $validPayload);
        $this->assertTrue($publishResult->success);
        $this->assertEquals('180000000000001', $publishResult->platformPostId);
        $this->assertStringContainsString('https://www.instagram.com/p/180000000000001/', $publishResult->externalUrl);
    }

    public function test_facebook_adapter_publishing(): void
    {
        $adapter = SocialPublisherFactory::make('facebook');
        $platform = SocialPlatform::where('code', 'facebook')->first();

        $account = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $platform->id,
            'platform_account_id' => '1029384756',
            'account_name' => 'Demo FB Page',
            'connection_status' => 'connected',
        ]);
        $token = new SocialToken(['social_account_id' => $account->id]);
        $token->setAccessToken('EAA_FB_PAGE_TOKEN');
        $token->save();

        $payload = new PublishPayloadDTO(
            postId: 'fb-post-1',
            caption: 'Exciting announcement from AwakAi!',
            mediaUrls: [],
            mediaType: 'text'
        );

        Http::fake([
            'https://graph.facebook.com/v19.0/1029384756/feed' => Http::response(['id' => '1029384756_99887766'], 200),
        ]);

        $result = $adapter->publish($account, $payload);
        $this->assertTrue($result->success);
        $this->assertEquals('1029384756_99887766', $result->platformPostId);
    }

    public function test_youtube_adapter_resumable_upload(): void
    {
        $adapter = SocialPublisherFactory::make('youtube');
        $platform = SocialPlatform::where('code', 'youtube')->first();

        $account = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $platform->id,
            'platform_account_id' => 'UC_TEST_CHANNEL_123',
            'account_name' => 'AwakAi YouTube Channel',
            'connection_status' => 'connected',
        ]);
        $token = new SocialToken(['social_account_id' => $account->id]);
        $token->setAccessToken('ya29.MOCK_GOOGLE_TOKEN');
        $token->save();

        $payload = new PublishPayloadDTO(
            postId: 'yt-post-1',
            caption: 'Check out our latest product demo! In-depth tutorial.',
            mediaUrls: ['https://awakai.test/storage/video.mp4'],
            mediaType: 'video',
            videoDurationSeconds: 45, // Shorts detection check
            specificMetadata: ['video_title' => 'Quick AwakAi Demo']
        );

        Http::fake([
            'https://www.googleapis.com/upload/youtube/v3/videos?upload_id=yt_sess_123' => Http::response([
                'id' => 'yt_video_abc987',
                'snippet' => ['title' => 'Quick AwakAi Demo #Shorts'],
            ], 200),
            'https://www.googleapis.com/upload/youtube/v3/videos*' => Http::response([], 200, [
                'Location' => 'https://www.googleapis.com/upload/youtube/v3/videos?upload_id=yt_sess_123',
            ]),
            'https://awakai.test/storage/video.mp4' => Http::response('MOCK_VIDEO_DATA', 200),
        ]);

        $result = $adapter->publish($account, $payload);
        $this->assertTrue($result->success);
        $this->assertEquals('yt_video_abc987', $result->platformPostId);
        $this->assertStringContainsString('https://www.youtube.com/watch?v=yt_video_abc987', $result->externalUrl);
    }

    public function test_tiktok_adapter_direct_video_post(): void
    {
        $adapter = SocialPublisherFactory::make('tiktok');
        $platform = SocialPlatform::where('code', 'tiktok')->first();

        $account = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $platform->id,
            'platform_account_id' => 'open_id_tiktok_123',
            'account_name' => 'AwakAi TikTok',
            'username' => 'awakaitok',
            'connection_status' => 'connected',
        ]);
        $token = new SocialToken(['social_account_id' => $account->id]);
        $token->setAccessToken('act.mock_tiktok_token');
        $token->save();

        $payload = new PublishPayloadDTO(
            postId: 'tt-post-1',
            caption: 'Viral social media hacks with AI! #AI #Marketing',
            mediaUrls: ['https://awakai.test/storage/tiktok_video.mp4'],
            mediaType: 'video',
            videoDurationSeconds: 30
        );

        Http::fake([
            'https://open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([
                'data' => [
                    'publish_id' => 'v_pub_tiktok_456',
                    'upload_url' => 'https://open-upload.tiktokapis.com/upload/v_pub_tiktok_456',
                ],
                'error' => ['code' => 'ok', 'message' => ''],
            ], 200),
            'https://awakai.test/storage/tiktok_video.mp4' => Http::response('MOCK_VIDEO_STREAM', 200),
            'https://open-upload.tiktokapis.com/upload/v_pub_tiktok_456' => Http::response([], 200),
        ]);

        $result = $adapter->publish($account, $payload);
        $this->assertTrue($result->success);
        $this->assertEquals('v_pub_tiktok_456', $result->platformPostId);
    }

    public function test_linkedin_adapter_post_creation(): void
    {
        $adapter = SocialPublisherFactory::make('linkedin');
        $platform = SocialPlatform::where('code', 'linkedin')->first();

        $account = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $platform->id,
            'platform_account_id' => '98765432',
            'account_name' => 'AwakAi Corp',
            'account_type' => 'page',
            'connection_status' => 'connected',
        ]);
        $token = new SocialToken(['social_account_id' => $account->id]);
        $token->setAccessToken('AQV_MOCK_LINKEDIN_TOKEN');
        $token->save();

        $payload = new PublishPayloadDTO(
            postId: 'li-post-1',
            caption: 'We are thrilled to announce AwakAi v1.0 Launch!',
            mediaUrls: [],
            mediaType: 'text'
        );

        Http::fake([
            'https://api.linkedin.com/rest/posts' => Http::response(['id' => 'urn:li:share:123456789'], 201, [
                'x-restli-id' => 'urn:li:share:123456789',
            ]),
        ]);

        $result = $adapter->publish($account, $payload);
        $this->assertTrue($result->success);
        $this->assertEquals('urn:li:share:123456789', $result->platformPostId);
    }

    public function test_refresh_social_tokens_command(): void
    {
        $platform = SocialPlatform::where('code', 'telegram')->first();
        $account = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $platform->id,
            'platform_account_id' => '@expiring_channel',
            'account_name' => 'Expiring Bot Channel',
            'connection_status' => 'connected',
        ]);

        $token = new SocialToken([
            'social_account_id' => $account->id,
            'token_expires_at' => Carbon::now()->addHours(12), // Expiring in 12 hours
        ]);
        $token->setAccessToken('123456789:BOT_TOKEN');
        $token->save();

        Http::fake([
            'https://api.telegram.org/bot123456789:BOT_TOKEN/getMe' => Http::response(['ok' => true], 200),
        ]);

        $exitCode = Artisan::call('social:refresh-tokens', ['--hours' => 72]);
        $this->assertEquals(0, $exitCode);
    }
}
