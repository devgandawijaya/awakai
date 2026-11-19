<?php

namespace App\Modules\Publishing\Services;

use App\Modules\Content\Models\ContentPost;
use App\Modules\Publishing\Jobs\PublishToSocialPlatformJob;
use App\Modules\Publishing\Models\PublishingJob;
use App\Modules\Publishing\Models\PublishingLog;
use App\Modules\Social\Models\SocialAccount;
use Carbon\Carbon;
use Exception;
use Illuminate\Pagination\LengthAwarePaginator;

class PublishingService
{
    /**
     * Trigger immediate publishing (Publish Now) across selected social accounts.
     */
    public function publishNow(string $companyId, string $postId, array $targetAccountIds): array
    {
        $post = ContentPost::where('company_id', $companyId)->findOrFail($postId);

        if (empty($targetAccountIds)) {
            throw new Exception('At least one target social account must be selected for publishing.');
        }

        $accounts = SocialAccount::where('company_id', $companyId)
            ->whereIn('id', $targetAccountIds)
            ->where('connection_status', 'connected')
            ->with('platform')
            ->get();

        if ($accounts->isEmpty()) {
            throw new Exception('No valid active social accounts found among the selected targets.');
        }

        $post->update([
            'status' => 'publishing',
            'scheduled_at' => Carbon::now(),
        ]);

        $dispatchedJobs = [];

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

            PublishToSocialPlatformJob::dispatch($jobRecord->id)->onQueue($queueName);

            $dispatchedJobs[] = [
                'job_id' => $jobRecord->id,
                'platform' => $platformCode,
                'account_name' => $account->account_name,
                'queue' => $queueName,
            ];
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

        if ($job->status === 'success') {
            throw new Exception('Job has already published successfully.');
        }

        $job->update([
            'status' => 'queued',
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

        return $job;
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
                'post.postMedia.asset',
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
