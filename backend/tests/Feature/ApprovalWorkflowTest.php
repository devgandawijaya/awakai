<?php

namespace Tests\Feature;

use App\Modules\Approval\Models\ContentApproval;
use App\Modules\Company\Models\Company;
use App\Modules\Auth\Models\User;
use App\Modules\Brand\Models\Brand;
use App\Modules\Content\Models\ContentPost;
use App\Modules\Notification\Models\Notification;
use App\Modules\RBAC\Models\Role;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected User $creator;
    protected User $manager;
    protected Company $company;
    protected Brand $brand;
    protected ContentPost $post;
    protected string $creatorToken;
    protected string $managerToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->company = Company::where('slug', 'awakai-workspace')->first() ?? Company::first();

        $this->creator = User::factory()->create(['email' => 'creator@awakai.test']);
        $this->creator->companies()->syncWithoutDetaching([
            $this->company->id => ['id' => (string) Str::uuid(), 'status' => 'active', 'joined_at' => now()],
        ]);
        $creatorRole = Role::where('name', 'content_creator')->first();
        if ($creatorRole) {
            DB::table('user_roles')->updateOrInsert(
                ['user_id' => $this->creator->id, 'role_id' => $creatorRole->id, 'company_id' => $this->company->id],
                ['id' => (string) Str::uuid()]
            );
        }

        $this->manager = User::where('email', 'admin@awakai.com')->firstOrFail();

        $this->creatorToken = $this->creator->createToken('creator_tok')->plainTextToken;
        $this->managerToken = $this->manager->createToken('manager_tok')->plainTextToken;

        $this->brand = Brand::firstOrCreate(
            ['company_id' => $this->company->id, 'slug' => 'demo-brand'],
            ['name' => 'Demo Brand Approval', 'is_active' => true]
        );

        $this->post = ContentPost::create([
            'company_id' => $this->company->id,
            'brand_id' => $this->brand->id,
            'author_user_id' => $this->creator->id,
            'title' => 'Konten Peluncuran Produk',
            'master_caption' => 'Draf pertama postingan peluncuran produk baru.',
            'status' => 'draft',
            'scheduled_at' => Carbon::now()->addDays(2),
        ]);
    }

    public function test_submit_for_approval_creates_approval_record_and_notifies_team(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->creatorToken}",
            'X-Company-ID' => $this->company->id,
        ])->postJson("/api/v1/content/posts/{$this->post->id}/submit-approval", [
            'comments' => 'Tolong dicek untuk visual dan captionnya ya.',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.approval_status', 'pending');

        $this->post->refresh();
        $this->assertEquals('pending_approval', $this->post->status);

        $this->assertDatabaseHas('content_approvals', [
            'post_id' => $this->post->id,
            'approval_status' => 'pending',
        ]);

        $this->assertDatabaseHas('approval_histories', [
            'actor_user_id' => $this->creator->id,
            'action' => 'submitted',
        ]);

        $this->assertDatabaseHas('notifications', [
            'company_id' => $this->company->id,
            'type' => 'post_submitted',
        ]);
    }

    public function test_manager_approves_post_and_notifies_creator(): void
    {
        // First submit post
        $this->withHeaders([
            'Authorization' => "Bearer {$this->creatorToken}",
            'X-Company-ID' => $this->company->id,
        ])->postJson("/api/v1/content/posts/{$this->post->id}/submit-approval");

        // Manager reviews and approves
        app('auth')->forgetGuards();
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->managerToken}",
            'X-Company-ID' => $this->company->id,
        ])->postJson("/api/v1/content/posts/{$this->post->id}/review", [
            'action' => 'approved',
            'notes' => 'Sudah bagus, disetujui untuk diterbitkan terjadwal.',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.approval_status', 'approved');

        $this->post->refresh();
        $this->assertEquals('scheduled', $this->post->status);

        $this->assertDatabaseHas('approval_histories', [
            'actor_user_id' => $this->manager->id,
            'action' => 'approved',
        ]);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->creator->id,
            'type' => 'post_approved',
        ]);
    }

    public function test_manager_requests_revision_with_feedback(): void
    {
        $this->withHeaders([
            'Authorization' => "Bearer {$this->creatorToken}",
            'X-Company-ID' => $this->company->id,
        ])->postJson("/api/v1/content/posts/{$this->post->id}/submit-approval");

        app('auth')->forgetGuards();
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->managerToken}",
            'X-Company-ID' => $this->company->id,
        ])->postJson("/api/v1/content/posts/{$this->post->id}/review", [
            'action' => 'revision_requested',
            'notes' => 'Tolong tambahkan Call-To-Action yang lebih jelas di akhir caption.',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.approval_status', 'revision_requested');

        $this->post->refresh();
        $this->assertEquals('revision_requested', $this->post->status);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->creator->id,
            'type' => 'revision_requested',
        ]);
    }

    public function test_internal_post_comments_thread(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->managerToken}",
            'X-Company-ID' => $this->company->id,
        ])->postJson("/api/v1/content/posts/{$this->post->id}/comments", [
            'comment' => 'Visual pada slide 2 tolong diperjelas resolusinya.',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.comment', 'Visual pada slide 2 tolong diperjelas resolusinya.');

        $this->assertDatabaseHas('post_comments', [
            'post_id' => $this->post->id,
            'user_id' => $this->manager->id,
        ]);

        // Get comments list
        $listRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->creatorToken}",
            'X-Company-ID' => $this->company->id,
        ])->getJson("/api/v1/content/posts/{$this->post->id}/comments");

        $listRes->assertStatus(200);
        $this->assertCount(1, $listRes->json('data'));
    }

    public function test_notifications_list_and_mark_as_read(): void
    {
        // Create 2 unread notifications for creator
        Notification::create([
            'company_id' => $this->company->id,
            'user_id' => $this->creator->id,
            'type' => 'test_notif',
            'title' => 'Test Notification 1',
            'message' => 'Detail notifikasi pertama',
        ]);

        $notif2 = Notification::create([
            'company_id' => $this->company->id,
            'user_id' => $this->creator->id,
            'type' => 'test_notif',
            'title' => 'Test Notification 2',
            'message' => 'Detail notifikasi kedua',
        ]);

        $listRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->creatorToken}",
            'X-Company-ID' => $this->company->id,
        ])->getJson('/api/v1/notifications');

        $listRes->assertStatus(200);
        $listRes->assertJsonPath('data.unread_count', 2);

        // Mark single as read
        $readRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->creatorToken}",
            'X-Company-ID' => $this->company->id,
        ])->postJson("/api/v1/notifications/{$notif2->id}/read");

        $readRes->assertStatus(200);
        $notif2->refresh();
        $this->assertNotNull($notif2->read_at);

        // Mark all as read
        $allRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->creatorToken}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/notifications/read-all');

        $allRes->assertStatus(200);
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $this->creator->id,
            'read_at' => null,
        ]);
    }
}
