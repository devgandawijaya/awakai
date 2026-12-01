<?php

namespace App\Modules\Publishing\Services;

use App\Modules\Billing\Services\QuotaEnforcementService;
use App\Modules\Company\Services\CompanyService;
use App\Modules\Content\Models\ContentPost;
use App\Modules\Publishing\Jobs\PublishToSocialPlatformJob;
use App\Modules\Publishing\Models\PublishingJob;
use App\Modules\Publishing\Models\PublishingLog;
use App\Modules\Social\Models\SocialAccount;
use Carbon\Carbon;
use Exception;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class PublishingService
{
    public function __construct(
        protected QuotaEnforcementService $quotaService
    ) {}

    /**
     * Trigger immediate publishing (Publish Now) across selected social accounts.
     */
    public function publishNow(string $companyId, string $postId, array $targetAccountIds): array
    {
        $post = ContentPost::where('company_id', $companyId)->findOrFail($postId);

        if (in_array($post->status, ['pending_approval', 'rejected', 'revision_requested', 'revision_required'])) {
            throw new Exception("Konten berstatus [{$post->status}] belum disetujui untuk diterbitkan.");
        }

        if (empty($targetAccountIds)) {
            throw new Exception('At least one target social account must be selected for publishing.');
        }

        $accounts = SocialAccount::where('company_id', $companyId)
            ->where('brand_id', $post->brand_id)
            ->whereIn('id', $targetAccountIds)
            ->where('connection_status', 'connected')
            ->with('platform')
            ->get();

        if ($accounts->isEmpty()) {
            throw new Exception('No valid active social accounts for this brand found among the selected targets.');
        }

        $dispatchedJobs = DB::transaction(function () use ($companyId, $postId, $post, $accounts) {
            $post->update([
                'status' => 'publishing',
                'scheduled_at' => Carbon::now(),
            ]);

            $jobs = [];

            foreach ($accounts as $account) {
                $platformCode = $account->platform?->code ?? 'general';
                $queueName = "queue:publish-{$platformCode}";
                $idempotencyKey = hash('sha256', "{$companyId}:{$postId}:{$account->id}:" . now()->timestamp . ':' . rand(1000, 9999));

                $jobRecord = PublishingJob::create([
                    'company_id' => $companyId,
                    'post_id' => $post->id,
                    'social_account_id' => $account->id,
                    'queue_name' => $queueName,
                    'idempotency_key' => $idempotencyKey,
                    'attempt_count' => 0,
                    'scheduled_at' => Carbon::now(),
                    'status' => 'queued',
                ]);

                PublishingLog::create([
                    'publishing_job_id' => $jobRecord->id,
                    'level' => 'info',
                    'message' => "Publish Now triggered manually. Dispatched to queue [{$queueName}].",
                ]);

                $jobs[] = [
                    'job_id' => $jobRecord->id,
                    'platform' => $platformCode,
                    'account_name' => $account->account_name,
                    'queue' => $queueName,
                ];
            }

            $this->quotaService->incrementMonthlyPosts($companyId);

            CompanyService::recordAudit(
                companyId: $companyId,
                actorUserId: auth()->id(),
                action: 'publishing.publish_now',
                targetEntity: 'content_post',
                targetId: $post->id,
                newValues: ['dispatched_count' => count($jobs)]
            );

            return $jobs;
        });

        foreach ($dispatchedJobs as $jobItem) {
            PublishToSocialPlatformJob::dispatch($jobItem['job_id'])->onQueue($jobItem['queue']);
        }

        return [
            'post_id' => $post->id,
            'status' => 'publishing',
            'dispatched_count' => count($dispatchedJobs),
            'jobs' => $dispatchedJobs,
        ];
    }

    /**
     * Manually retry a failed or stalled publishing job.
     */
    public function retryJob(string $companyId, string $jobId): PublishingJob
    {
        $job = PublishingJob::where('company_id', $companyId)->findOrFail($jobId);

        if (!in_array($job->status, ['failed', 'cancelled'])) {
            throw new Exception("Job dengan status [{$job->status}] tidak dapat dijadwalkan ulang.");
        }

        $job->update([
            'status' => 'queued',
            'attempt_count' => 0,
            'error_message' => null,
            'completed_at' => null,
        ]);

        PublishingLog::create([
            'publishing_job_id' => $job->id,
            'level' => 'info',
            'message' => 'Manual retry requested by user. Job re-queued.',
        ]);

        PublishToSocialPlatformJob::dispatch($job->id)->onQueue($job->queue_name);

        return $job->load(['socialAccount.platform', 'result', 'logs']);
    }

    /**
     * Cancel a queued publishing job.
     */
    public function cancelJob(string $companyId, string $jobId): PublishingJob
    {
        $job = PublishingJob::where('company_id', $companyId)->findOrFail($jobId);

        if (!in_array($job->status, ['queued'])) {
            throw new Exception("Cannot cancel job in [{$job->status}] state.");
        }

        $job->update([
            'status' => 'cancelled',
            'completed_at' => Carbon::now(),
            'error_message' => 'Job cancelled by user before execution.',
        ]);

        PublishingLog::create([
            'publishing_job_id' => $job->id,
            'level' => 'warning',
            'message' => 'Publishing job cancelled by user.',
        ]);

        // Sinkronkan status induk ContentPost jika tidak ada lagi job yang sedang antre/proses
        $siblingJobs = PublishingJob::where('post_id', $job->post_id)->get();
        $hasPending = $siblingJobs->contains(fn ($j) => in_array($j->status, ['queued', 'processing']));
        if (!$hasPending && $job->post) {
            if ($siblingJobs->contains(fn ($j) => $j->status === 'success')) {
                $job->post->update(['status' => 'published']);
            } elseif ($siblingJobs->contains(fn ($j) => $j->status === 'failed')) {
                $job->post->update(['status' => 'failed']);
            } else {
                $job->post->update(['status' => 'cancelled']);
            }
        }

        return $job->load(['socialAccount.platform', 'result', 'logs']);
    }

    /**
     * Get paginated publishing jobs for monitoring.
     */
    public function getJobs(string $companyId, ?string $postId = null, ?string $status = null, int $perPage = 20)
    {
        $query = PublishingJob::where('company_id', $companyId)
            ->with([
                'post',
                'socialAccount.platform',
                'result',
            ])
            ->orderBy('created_at', 'desc');

        if ($postId) {
            $query->where('post_id', $postId);
        }

        if ($status && $status !== 'all') {
            $query->where('status', $status);
        }

        return $query->paginate($perPage);
    }

    /**
     * Get full detail and logs for a single job.
     */
    public function getJobDetails(string $companyId, string $jobId): PublishingJob
    {
        return PublishingJob::where('company_id', $companyId)
            ->with([
                'post.variants',
                'post.mediaAssets',
                'socialAccount.platform',
                'result',
                'logs',
            ])
            ->findOrFail($jobId);
    }

    /**
     * Get summary metrics for publishing monitor dashboard.
     */
    public function getStats(string $companyId): array
    {
        $counts = PublishingJob::where('company_id', $companyId)
            ->selectRaw("
                COUNT(*) as total,
                COUNT(CASE WHEN status = 'queued' THEN 1 END) as queued,
                COUNT(CASE WHEN status = 'processing' THEN 1 END) as processing,
                COUNT(CASE WHEN status = 'success' THEN 1 END) as success,
                COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed,
                COUNT(CASE WHEN status = 'cancelled' THEN 1 END) as cancelled
            ")
            ->first();

        return [
            'total' => (int)($counts->total ?? 0),
            'queued' => (int)($counts->queued ?? 0),
            'processing' => (int)($counts->processing ?? 0),
            'success' => (int)($counts->success ?? 0),
            'failed' => (int)($counts->failed ?? 0),
            'cancelled' => (int)($counts->cancelled ?? 0),
        ];
    }
}
