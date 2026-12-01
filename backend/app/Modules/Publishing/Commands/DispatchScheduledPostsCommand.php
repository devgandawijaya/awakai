<?php

namespace App\Modules\Publishing\Commands;

use App\Modules\Billing\Services\QuotaEnforcementService;
use App\Modules\Content\Models\ContentPost;
use App\Modules\Publishing\Jobs\PublishToSocialPlatformJob;
use App\Modules\Publishing\Models\PublishingJob;
use App\Modules\Social\Models\SocialAccount;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class DispatchScheduledPostsCommand extends Command
{
    protected $signature = 'publishing:dispatch-scheduled';

    protected $description = 'Scan scheduled content posts ready to be published and dispatch to platform queues';

    public function handle(): int
    {
        $now = Carbon::now();
        $this->info("Scanning scheduled posts ready on or before {$now->toDateTimeString()}...");

        $posts = ContentPost::withoutGlobalScopes()
            ->whereIn('status', ['scheduled', 'approved'])
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', $now)
            ->with(['variants', 'brand'])
            ->get();

        if ($posts->isEmpty()) {
            $this->info('No scheduled posts ready for publishing.');
            return Command::SUCCESS;
        }

        $this->info("Found {$posts->count()} post(s) ready for publishing dispatch.");

        foreach ($posts as $post) {
            $this->line("Dispatching Post [{$post->id}] (Brand: {$post->brand?->name})...");

            $post->update(['status' => 'publishing']);

            // Determine target platform IDs
            $targetPlatformIds = $post->variants->pluck('platform_id')->filter()->unique();

            // Find matching connected social accounts for this brand
            $accounts = SocialAccount::withoutGlobalScopes()
                ->where('company_id', $post->company_id)
                ->where('brand_id', $post->brand_id)
                ->where('connection_status', 'connected')
                ->when($targetPlatformIds->isNotEmpty(), function ($q) use ($targetPlatformIds) {
                    $q->whereIn('platform_id', $targetPlatformIds);
                })
                ->with('platform')
                ->get();

            if ($accounts->isEmpty()) {
                $this->warn("  -> No active connected social accounts found for post [{$post->id}]. Marking post as failed.");
                $post->update(['status' => 'failed']);
                continue;
            }

            foreach ($accounts as $account) {
                $platformCode = $account->platform?->code ?? 'general';
                $queueName = "queue:publish-{$platformCode}";
                $idempotencyKey = hash('sha256', "{$post->company_id}:{$post->id}:{$account->id}:{$post->scheduled_at}");

                $jobRecord = PublishingJob::firstOrCreate(
                    ['idempotency_key' => $idempotencyKey],
                    [
                        'company_id' => $post->company_id,
                        'post_id' => $post->id,
                        'social_account_id' => $account->id,
                        'queue_name' => $queueName,
                        'scheduled_at' => $post->scheduled_at,
                        'status' => 'queued',
                        'attempt_count' => 0,
                    ]
                );

                if ($jobRecord->wasRecentlyCreated) {
                    PublishToSocialPlatformJob::dispatch($jobRecord->id)->onQueue($queueName);
                    $this->info("  -> Dispatched job [{$jobRecord->id}] to queue [{$queueName}].");
                }
            }

            app(QuotaEnforcementService::class)->incrementMonthlyPosts($post->company_id);
        }

        return Command::SUCCESS;
    }
}
