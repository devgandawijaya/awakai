<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Company\Models\Company;
use App\Modules\VideoClipper\Jobs\ProcessVideoClipJob;
use App\Modules\VideoClipper\Models\VideoClip;
use App\Modules\VideoClipper\Models\VideoClipJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class VideoClipperTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;
    protected User $user;
    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->company = Company::where('slug', 'demo-brand-agency')->first() ?? Company::first();
        $this->user = User::where('email', 'owner@awakai.test')->first() ?? User::first();
        $this->token = $this->user->createToken('test_token')->plainTextToken;
    }

    public function test_authorized_url_clip_job_queues_async_without_blocking_http(): void
    {
        Queue::fake();

        $res = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/video-clipper/jobs', [
            'source_type' => 'authorized_url',
            'source_url' => 'https://cdn.example.com/videos/demo-webinar.mp4',
            'clip_count_target' => 3,
            'min_duration_sec' => 15,
            'max_duration_sec' => 45,
            'aspect_ratio' => '9:16',
        ]);

        $res->assertStatus(201);
        $res->assertJsonPath('data.status', 'queued');
        Queue::assertPushedOn('media-clipping', ProcessVideoClipJob::class);
    }

    public function test_ssrf_url_is_blocked_on_clip_import(): void
    {
        $res = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/video-clipper/jobs', [
            'source_type' => 'authorized_url',
            'source_url' => 'http://127.0.0.1/internal/secret.mp4',
        ]);

        $res->assertStatus(400);
    }

    public function test_clip_can_be_edited_and_saved_to_media_library(): void
    {
        $job = VideoClipJob::create([
            'company_id' => $this->company->id,
            'user_id' => $this->user->id,
            'source_type' => 'authorized_url',
            'source_url' => 'https://cdn.example.com/sample.mp4',
            'status' => 'completed',
            'progress_pct' => 100,
        ]);

        $clip = VideoClip::create([
            'company_id' => $this->company->id,
            'clip_job_id' => $job->id,
            'title' => 'Hook #1',
            'start_time_sec' => 0,
            'end_time_sec' => 25,
            'duration_sec' => 25,
            'virality_score' => 88,
            'aspect_ratio' => '9:16',
            'file_url' => 'https://cdn.example.com/clips/hook1.mp4',
            'status' => 'ready',
        ]);

        $headers = [
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ];

        $this->withHeaders($headers)->putJson("/api/v1/video-clipper/clips/{$clip->id}", [
            'title' => 'Hook #1 (Trimmed)',
            'start_time_sec' => 2,
            'end_time_sec' => 22,
        ])->assertStatus(200)->assertJsonPath('data.duration_sec', 20);

        $saveRes = $this->withHeaders($headers)->postJson("/api/v1/video-clipper/clips/{$clip->id}/save-to-library");
        $saveRes->assertStatus(201);
        $this->assertDatabaseHas('media_assets', ['id' => $saveRes->json('data.id'), 'company_id' => $this->company->id]);
    }
}
