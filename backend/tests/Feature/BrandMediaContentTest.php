<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Brand\Models\Brand;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Models\UsageQuota;
use App\Modules\Media\Models\MediaAsset;
use App\Modules\Social\Models\SocialPlatform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class BrandMediaContentTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;
    protected User $owner;
    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->seed(\Database\Seeders\SocialPlatformSeeder::class);
        Storage::fake('s3');

        $this->company = Company::create([
            'id' => (string) Str::uuid(),
            'name' => 'PT Media Kreasi Digital',
            'slug' => 'pt-media-kreasi-digital',
            'status' => 'active',
        ]);

        UsageQuota::create([
            'id' => (string) Str::uuid(),
            'company_id' => $this->company->id,
            'used_brands' => 0,
            'used_social_accounts' => 0,
            'used_team_members' => 1,
            'used_storage_bytes' => 0,
            'used_monthly_posts' => 0,
            'reset_at' => now()->addMonth(),
        ]);

        $this->owner = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Owner Media',
            'email' => 'owner@mediakreasi.com',
            'password_hash' => Hash::make('Password123!'),
            'status' => 'active',
        ]);

        $this->owner->companies()->attach($this->company->id, [
            'id' => (string) Str::uuid(),
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $this->token = $this->owner->createToken('test_token')->plainTextToken;
    }

    /**
     * Test pembuatan Brand baru dan peningkatan pemakaian kuota.
     */
    public function test_can_create_brand_and_increments_quota(): void
    {
        $payload = [
            'name' => 'Awak Sportswear',
            'brand_voice' => 'Enerjik, memotivasi, dan berorientasi performa',
            'brand_colors' => [['name' => 'primary', 'hex' => '#4F46E5']],
            'default_hashtags' => ['#AwakSport', '#FitLife'],
            'guidelines' => [
                'target_audience' => 'Penggemar olahraga usia 18-40',
                'writing_rules' => 'Gunakan kalimat ajakan bersemangat',
                'prohibited_words' => ['malas', 'rebahan'],
            ],
        ];

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/brands', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => [
                    'name' => 'Awak Sportswear',
                    'slug' => 'awak-sportswear',
                ],
            ]);

        $this->assertDatabaseHas('brands', ['name' => 'Awak Sportswear', 'company_id' => $this->company->id]);
        $this->assertDatabaseHas('brand_guidelines', ['target_audience' => 'Penggemar olahraga usia 18-40']);
        $this->assertDatabaseHas('usage_quotas', ['company_id' => $this->company->id, 'used_brands' => 1]);
    }

    /**
     * Test upload media dan mekanisme deduplikasi hash SHA-256.
     */
    public function test_media_upload_and_sha256_deduplication(): void
    {
        $file = UploadedFile::fake()->image('banner_promo.jpg', 1200, 630);

        // Upload pertama
        $res1 = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->post('/api/v1/media/upload', ['file' => $file]);

        $res1->assertStatus(202)
            ->assertJson(['success' => true]);

        $assetId = $res1->json('data.id');
        $this->assertDatabaseHas('media_assets', ['id' => $assetId, 'company_id' => $this->company->id]);

        // Upload kedua dengan file yang sama persis (harus deduplikasi otomatis)
        $res2 = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->post('/api/v1/media/upload', ['file' => $file]);

        $res2->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => ['id' => $assetId], // Mengembalikan record yang sama persis
            ]);

        // Pastikan hanya 1 record yang tersimpan di database
        $this->assertEquals(1, MediaAsset::where('company_id', $this->company->id)->count());
    }

    /**
     * Test pembuatan postingan dengan varian platform spesifik & alur persetujuan.
     */
    public function test_content_post_creation_variants_and_approval(): void
    {
        $brand = Brand::create([
            'id' => (string) Str::uuid(),
            'company_id' => $this->company->id,
            'name' => 'Awak Tech',
            'slug' => 'awak-tech',
        ]);

        $media = MediaAsset::create([
            'id' => (string) Str::uuid(),
            'company_id' => $this->company->id,
            'original_filename' => 'tech.jpg',
            'file_hash_sha256' => hash('sha256', 'mock_content'),
            'mime_type' => 'image/jpeg',
            'file_size_bytes' => 102400,
            'original_file_url' => 'https://s3/tech.jpg',
            'processing_status' => 'ready',
        ]);

        $payload = [
            'brand_id' => $brand->id,
            'title' => 'Peluncuran Produk Baru',
            'master_caption' => 'Teknologi masa depan kini hadir untuk Anda!',
            'master_hashtags' => ['#TechUpdate', '#Inovasi'],
            'scheduled_at' => now()->addDays(2)->toIso8601String(),
            'media_asset_ids' => [$media->id],
            'variants' => [
                [
                    'platform_code' => 'instagram',
                    'caption' => 'Teknologi masa depan kini hadir! 🔥 Cek bio kami untuk info pre-order.',
                    'hashtags' => ['#TechUpdate', '#Inovasi', '#IGTech'],
                    'specific_metadata' => ['first_comment' => 'Komentar MAU untuk dapat early bird.'],
                ],
                [
                    'platform_code' => 'tiktok',
                    'caption' => 'Gak nyangka gadget ini akhirnya rilis! #fyp #tech',
                    'hashtags' => ['#fyp', '#tech'],
                ],
            ],
        ];

        // 1. Simpan Konten
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/content/posts', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => [
                    'status' => 'draft',
                    'title' => 'Peluncuran Produk Baru',
                ],
            ]);

        $postId = $response->json('data.id');
        $this->assertDatabaseHas('content_posts', ['id' => $postId, 'status' => 'draft']);
        $this->assertDatabaseHas('content_variants', ['post_id' => $postId]);
        $this->assertDatabaseHas('content_post_media', ['post_id' => $postId, 'media_asset_id' => $media->id]);

        // 2. Ajukan Persetujuan (Submit Approval)
        $subResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson("/api/v1/content/posts/{$postId}/submit-approval");

        $subResponse->assertStatus(200)
            ->assertJson(['data' => ['post' => ['status' => 'pending_approval']]]);

        // 3. Setujui Konten (Approve Post)
        $appResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson("/api/v1/content/posts/{$postId}/approve");

        $appResponse->assertStatus(200)
            ->assertJson(['data' => ['status' => 'scheduled']]);
    }

    /**
     * Test penjadwalan kalender dan drag-and-drop rescheduling.
     */
    public function test_calendar_events_and_rescheduling(): void
    {
        $brand = Brand::create([
            'id' => (string) Str::uuid(),
            'company_id' => $this->company->id,
            'name' => 'Awak Food',
            'slug' => 'awak-food',
        ]);

        $originalDate = now()->addDays(3)->startOfHour();
        $newDate = now()->addDays(5)->startOfHour();

        $post = \App\Modules\Content\Models\ContentPost::create([
            'id' => (string) Str::uuid(),
            'company_id' => $this->company->id,
            'brand_id' => $brand->id,
            'author_user_id' => $this->owner->id,
            'title' => 'Promo Weekend Kuliner',
            'master_caption' => 'Nikmati diskon 30%!',
            'status' => 'scheduled',
            'scheduled_at' => $originalDate,
        ]);

        // 1. Ambil Event Kalender
        $calResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->getJson('/api/v1/calendar/events?' . http_build_query([
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(10)->toDateString(),
        ]));

        $calResponse->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertCount(1, $calResponse->json('data'));

        // 2. Drag-and-drop Reschedule
        $reschedResponse = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->patchJson("/api/v1/calendar/posts/{$post->id}/reschedule", [
            'new_scheduled_at' => $newDate->toIso8601String(),
        ]);

        $reschedResponse->assertStatus(200);

        $this->assertDatabaseHas('content_posts', [
            'id' => $post->id,
            'scheduled_at' => $newDate,
        ]);
    }
}
