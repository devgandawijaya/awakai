<?php

namespace App\Modules\Publishing\Jobs;

use App\Modules\Publishing\DTOs\PublishPayloadDTO;
use App\Modules\Publishing\Models\PublishingJob;
use App\Modules\Publishing\Models\PublishingLog;
use App\Modules\Publishing\Models\PublishingResult;
use App\Modules\Social\Adapters\SocialPublisherFactory;
use Carbon\Carbon;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class PublishToSocialPlatformJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;
    public int $maxExceptions = 5;
    public int $timeout = 180;

    public function __construct(
        public string $publishingJobId
    ) {}

    public function handle(): void
    {
        $jobRecord = PublishingJob::withoutGlobalScopes()
            ->with([
                'post.variants',
                'post.mediaAssets',
                'socialAccount.platform',
                'socialAccount.token'
            ])
            ->find($this->publishingJobId);

        if (!$jobRecord) {
            Log::error("PublishingJob record [{$this->publishingJobId}] not found.");
            return;
        }

        // Idempotency: Don't execute if already succeeded or cancelled
        if (in_array($jobRecord->status, ['success', 'cancelled'])) {
            return;
        }

        // Redis Atomic Lock (10 minutes) to prevent concurrent duplicate dispatch
        $lockKey = "publish:lock:{$jobRecord->idempotency_key}";
        $lock = Cache::lock($lockKey, 600);

        if (!$lock->get()) {
            Log::warning("PublishingJob [{$jobRecord->id}] is currently locked by another worker. Skipping.");
            return;
        }

        try {
            $jobRecord->increment('attempt_count');
            $jobRecord->update([
                'status' => 'processing',
                'started_at' => Carbon::now(),
            ]);

            $this->logJob($jobRecord, 'info', "Publishing attempt #{$jobRecord->attempt_count} started.");

            $post = $jobRecord->post;
            $socialAccount = $jobRecord->socialAccount;
            $platformCode = $socialAccount->platform?->code;

            if (!$platformCode) {
                throw new Exception("Social platform not associated with account [{$socialAccount->id}].");
            }

            // Find platform-specific variant if configured
            $variant = $post->variants->firstWhere('platform_id', $socialAccount->platform_id);
            $caption = $variant?->platform_caption ?: ($post->master_caption ?? '');
            $hashtags = $variant?->platform_hashtags ?: ($post->master_hashtags ?? []);
            $specificMetadata = $variant?->platform_specific_metadata ?: [];

            // Gather media URLs
            $mediaUrls = [];
            $mediaType = 'text';
            $duration = null;
            $width = null;
            $height = null;

            if ($post->mediaAssets && $post->mediaAssets->isNotEmpty()) {
                $orderedMedia = $post->mediaAssets->sortBy('pivot.display_order');
                foreach ($orderedMedia as $asset) {
                    $url = $asset->processed_file_url ?: $asset->original_file_url;
                    if ($url) {
                        $mediaUrls[] = $url;
                    }
                    if (!$duration && $asset->duration_seconds) {
                        $duration = (int) $asset->duration_seconds;
                    }
                    if (!$width && $asset->width_px) {
                        $width = (int) $asset->width_px;
                        $height = (int) $asset->height_px;
                    }
                }

                if (count($mediaUrls) > 1) {
                    $mediaType = 'carousel';
                } elseif (count($mediaUrls) === 1) {
                    $firstAsset = $orderedMedia->first();
                    $mediaType = ($firstAsset && str_starts_with($firstAsset->mime_type, 'video/')) ? 'video' : 'image';
                }
            }

            $payload = new PublishPayloadDTO(
                postId: $post->id,
                caption: $caption,
                hashtags: $hashtags,
                mediaUrls: $mediaUrls,
                mediaType: $mediaType,
                videoDurationSeconds: $duration,
                width: $width,
                height: $height,
                specificMetadata: $specificMetadata
            );

            // Resolve platform publisher adapter
            $adapter = SocialPublisherFactory::make($platformCode);

            // Step 1: Pre-Publishing Validation
            $validation = $adapter->validate($payload);
            if (!$validation->isValid) {
                $errorMsg = 'Validation failed: ' . implode('; ', $validation->errors);
                $this->logJob($jobRecord, 'error', $errorMsg, ['payload' => (array)$payload]);
                $jobRecord->update([
                    'status' => 'failed',
                    'completed_at' => Carbon::now(),
                    'error_message' => $errorMsg,
                ]);
                $this->updatePostPublishingState($post);
                return;
            }

            // Step 2: Execute Publishing to Social API
            $result = $adapter->publish($socialAccount, $payload);

            if ($result->success) {
                // Success Path
                $jobRecord->update([
                    'status' => 'success',
                    'completed_at' => Carbon::now(),
                    'error_message' => null,
                ]);

                PublishingResult::updateOrCreate(
                    ['publishing_job_id' => $jobRecord->id],
                    [
                        'platform_post_id' => $result->platformPostId ?? 'published',
                        'external_post_url' => $result->externalUrl,
                        'performance_metrics' => [],
                        'published_at' => Carbon::now(),
                    ]
                );

                $this->logJob($jobRecord, 'info', "Published successfully to [{$platformCode}]. Post ID: {$result->platformPostId}", [
                    'external_url' => $result->externalUrl,
                    'raw_response' => $result->rawResponse,
                ]);

                $this->updatePostPublishingState($post);
            } else {
                // Failure Path
                $this->handleFailure($jobRecord, $post, $result->errorMessage, $result->httpStatusCode, $result->rawResponse);
            }
        } catch (Throwable $e) {
            $this->handleFailure($jobRecord, $jobRecord->post, $e->getMessage(), 500);
        } finally {
            $lock->release();
        }
    }

    protected function handleFailure(PublishingJob $jobRecord, $post, string $errorMessage, ?int $httpStatus = null, ?array $rawResponse = null): void
    {
        $this->logJob($jobRecord, 'error', "Publishing failed: {$errorMessage}", [
            'status_code' => $httpStatus,
            'raw_response' => $rawResponse,
        ]);

        $isRetryable = $jobRecord->attempt_count < $this->tries
            && ($httpStatus === 429 || ($httpStatus >= 500 && $httpStatus <= 504) || $httpStatus === null || $httpStatus === 0);

        if ($isRetryable) {
            // Exponential backoff with jitter: (2^attempt * 30) + random_jitter(0..15)
            $delaySeconds = (pow(2, $jobRecord->attempt_count) * 30) + rand(0, 15);

            $jobRecord->update([
                'status' => 'queued',
                'error_message' => "Attempt #{$jobRecord->attempt_count} failed ({$errorMessage}). Retrying in {$delaySeconds}s.",
            ]);

            $this->release($delaySeconds);
        } else {
            // Permanent failure or max attempts reached
            $jobRecord->update([
                'status' => 'failed',
                'completed_at' => Carbon::now(),
                'error_message' => $errorMessage,
            ]);

            $this->updatePostPublishingState($post);
        }
    }

    protected function updatePostPublishingState($post): void
    {
        if (!$post) return;

        $jobs = PublishingJob::withoutGlobalScopes()->where('post_id', $post->id)->get();

        if ($jobs->isEmpty()) return;

        $hasPending = $jobs->contains(fn ($j) => in_array($j->status, ['queued', 'processing']));
        if ($hasPending) {
            return;
        }

        $hasSuccess = $jobs->contains(fn ($j) => $j->status === 'success');
        $allSuccess = $jobs->every(fn ($j) => $j->status === 'success');
        $allFailed = $jobs->every(fn ($j) => $j->status === 'failed');
        $allCancelled = $jobs->every(fn ($j) => $j->status === 'cancelled');

        if ($allSuccess || $hasSuccess) {
            $post->update([
                'status' => 'published',
                'published_at' => Carbon::now(),
            ]);
        } elseif ($allFailed) {
            $post->update(['status' => 'failed']);
        } elseif ($allCancelled) {
            $post->update(['status' => 'cancelled']);
        } else {
            $post->update(['status' => 'failed']);
        }
    }

    protected function logJob(PublishingJob $job, string $level, string $message, ?array $payload = null): void
    {
        PublishingLog::create([
            'publishing_job_id' => $job->id,
            'level' => $level,
            'message' => $message,
            'raw_request_payload' => $level === 'error' ? $payload : null,
            'raw_response_payload' => $level === 'info' ? $payload : null,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        $job = PublishingJob::withoutGlobalScopes()->find($this->publishingJobId);
        if ($job && $job->status !== 'success') {
            $job->update([
                'status' => 'failed',
                'completed_at' => Carbon::now(),
                'error_message' => $exception ? $exception->getMessage() : 'Queue job failed unexpectedly.',
            ]);

            PublishingLog::create([
                'publishing_job_id' => $job->id,
                'level' => 'error',
                'message' => 'Job reached maximum retry attempts. Moved to Dead Letter state: ' . ($exception?->getMessage() ?? ''),
            ]);

            $this->updatePostPublishingState($job->post);
        }
    }
}
