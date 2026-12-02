<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Brand\Models\Brand;
use App\Modules\Company\Models\Company;
use App\Modules\Publishing\DTOs\PublishPayloadDTO;
use App\Modules\Social\Adapters\SocialPublisherFactory;
use App\Modules\Social\Models\SocialAccount;
use App\Modules\Social\Models\SocialPlatform;
use App\Modules\Social\Models\SocialToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SocialExtendedAndContentVersioningTest extends TestCase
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

        $this->company = Company::where('slug', 'demo-brand-agency')->first() ?? Company::first();
        $this->user = User::where('email', 'owner@awakai.test')->first() ?? User::first();
        $this->token = $this->user->createToken('test_token')->plainTextToken;
        $this->brand = Brand::firstOrCreate(
            ['company_id' => $this->company->id, 'slug' => 'demo-brand'],
            ['name' => 'Demo Brand Tech', 'is_active' => true]
        );
    }

    public function test_x_and_pinterest_platforms_and_adapters_work(): void
    {
        $res = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->getJson('/api/v1/social/platforms');

        $res->assertStatus(200);
        $codes = collect($res->json('data'))->pluck('code')->all();
        $this->assertContains('x', $codes);
        $this->assertContains('pinterest', $codes);

        // Register all social HTTP fakes once
        Http::fake([
            'https://api.twitter.com/2/tweets' => Http::response([
                'data' => ['id' => '189000123456', 'text' => 'Hello X!'],
            ], 201),
            'https://api.pinterest.com/v5/pins' => Http::response([
                'id' => 'pin-998877',
            ], 201),
        ]);

        $xPlatform = SocialPlatform::where('code', 'x')->firstOrFail();
        $xAccount = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $xPlatform->id,
            'platform_account_id' => 'x-user-1',
            'account_name' => 'AwakAi X',
            'username' => 'awakai_hq',
            'connection_status' => 'connected',
        ]);
        $xToken = new SocialToken(['social_account_id' => $xAccount->id]);
        $xToken->setAccessToken('x-access-token');
        $xToken->save();

        $xAdapter = SocialPublisherFactory::make('x');
        $xResult = $xAdapter->publish($xAccount->load('token'), new PublishPayloadDTO(
            postId: 'test-post-x-1',
            caption: 'Hello X from AwakAi!',
            hashtags: ['#SaaS'],
            mediaUrls: [],
            mediaType: 'text'
        ));
        $this->assertTrue($xResult->success);
        $this->assertEquals('189000123456', $xResult->platformPostId);

        // Test PinterestAdapter validation & publishing

        $pinPlatform = SocialPlatform::where('code', 'pinterest')->firstOrFail();
        $pinAccount = SocialAccount::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'platform_id' => $pinPlatform->id,
            'platform_account_id' => 'pin-user-1',
            'account_name' => 'AwakAi Pins',
            'connection_status' => 'connected',
            'meta_data' => ['default_board_id' => 'board-123'],
        ]);
        $pinToken = new SocialToken(['social_account_id' => $pinAccount->id]);
        $pinToken->setAccessToken('pin-access-token');
        $pinToken->save();

        $pinAdapter = SocialPublisherFactory::make('pinterest');
        $pinResult = $pinAdapter->publish($pinAccount->load('token'), new PublishPayloadDTO(
            postId: 'test-post-pin-1',
            caption: 'Enterprise AI Workflow Visual',
            hashtags: ['#AI'],
            mediaUrls: ['https://cdn.awakai.test/pin.png'],
            mediaType: 'image',
            specificMetadata: ['title' => 'AI Automation Guide', 'board_id' => 'board-123']
        ));
        $this->assertTrue($pinResult->success);
        $this->assertEquals('pin-998877', $pinResult->platformPostId);
    }

    public function test_content_categories_tags_version_history_and_restore(): void
    {
        $headers = [
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ];

        $catRes = $this->withHeaders($headers)->postJson('/api/v1/content/categories', ['name' => 'Product Launch']);
        $catRes->assertStatus(201);
        $catId = $catRes->json('data.id');

        $tagRes = $this->withHeaders($headers)->postJson('/api/v1/content/tags', ['name' => 'Q4 Campaign']);
        $tagRes->assertStatus(201);
        $tagId = $tagRes->json('data.id');

        $postRes = $this->withHeaders($headers)->postJson('/api/v1/content/posts', [
            'brand_id' => $this->brand->id,
            'category_id' => $catId,
            'tag_ids' => [$tagId],
            'content_format' => 'product_promo',
            'title' => 'Launch V1',
            'master_caption' => 'Original V1 caption',
            'provenance_metadata' => ['provider' => 'anthropic', 'model' => 'claude-3-5-sonnet-latest'],
        ]);
        $postRes->assertStatus(201);
        $postId = $postRes->json('data.id');

        $this->withHeaders($headers)->putJson("/api/v1/content/posts/{$postId}", [
            'brand_id' => $this->brand->id,
            'title' => 'Launch V2',
            'master_caption' => 'Updated V2 caption',
            'change_reason' => 'Improved CTA',
        ])->assertStatus(200);

        $versionsRes = $this->withHeaders($headers)->getJson("/api/v1/content/posts/{$postId}/versions");
        $versionsRes->assertStatus(200);
        $versions = $versionsRes->json('data');
        $this->assertCount(2, $versions);

        $v1 = collect($versions)->firstWhere('version_number', 1);
        $restoreRes = $this->withHeaders($headers)->postJson("/api/v1/content/posts/{$postId}/versions/{$v1['id']}/restore");
        $restoreRes->assertStatus(200);
        $restoreRes->assertJsonPath('data.master_caption', 'Original V1 caption');
    }
}
