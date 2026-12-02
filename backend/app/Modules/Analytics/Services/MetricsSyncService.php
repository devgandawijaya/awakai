<?php

namespace App\Modules\Analytics\Services;

use App\Modules\Analytics\Models\PostMetric;
use App\Modules\Analytics\Models\SocialAccountMetric;
use App\Modules\Publishing\Models\PublishingJob;
use App\Modules\Publishing\Models\PublishingResult;
use App\Modules\Social\Adapters\SocialPublisherFactory;
use App\Modules\Social\Models\SocialAccount;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Log;

class MetricsSyncService
{
    public function syncRecentPosts(?string $companyId = null): array
    {
        $cutoffDate = Carbon::now()->subDays(30);

        $query = PublishingResult::query()
            ->with(['job.socialAccount.platform', 'job.socialAccount.token', 'job.post'])
            ->where('published_at', '>=', $cutoffDate);

        if ($companyId) {
            $query->whereHas('job', fn ($q) => $q->where('company_id', $companyId));
        }

        $results = $query->get();
        $synced = 0;
        $failed = 0;
        $errors = [];

        foreach ($results as $result) {
            try {
                $this->syncSingleResult($result);
                $synced++;
            } catch (Exception $e) {
                $failed++;
                $errors[] = [
                    'result_id' => $result->id,
                    'platform_post_id' => $result->platform_post_id,
                    'error' => $e->getMessage(),
                ];
                Log::warning("Metrics sync failed for result {$result->id}: {$e->getMessage()}");
            }
        }

        $this->syncSocialAccounts($companyId);

        return [
            'synced_count' => $synced,
            'failed_count' => $failed,
            'errors' => $errors,
        ];
    }

    public function syncSingleResult(PublishingResult $result): PostMetric
    {
        $job = $result->job;
        if (!$job) {
            throw new Exception("Publishing job missing for result {$result->id}");
        }

        $account = $job->socialAccount;
        if (!$account) {
            throw new Exception("Social account missing for job {$job->id}");
        }

        $platformCode = strtolower($account->platform?->code ?? 'instagram');
        $adapter = SocialPublisherFactory::make($platformCode);
        $platformData = $adapter->getStatus($account, $result->platform_post_id);

        $parsed = $this->parsePlatformMetrics($platformCode, $platformData);

        $result->update([
            'performance_metrics' => array_merge($result->performance_metrics ?? [], $parsed['metrics'], [
                'availability' => $parsed['availability'],
            ]),
        ]);

        $m = $parsed['metrics'];
        $today = Carbon::today()->toDateString();

        $engagementRate = PostMetric::calculateEngagementRate(
            $m['likes'],
            $m['comments'],
            $m['shares'],
            $m['reach'],
            $m['impressions']
        );

        return PostMetric::updateOrCreate(
            [
                'social_account_id' => $account->id,
                'platform_post_id' => $result->platform_post_id,
                'recorded_date' => $today,
            ],
            [
                'company_id' => $job->company_id,
                'content_post_id' => $job->post_id,
                'publishing_result_id' => $result->id,
                'platform' => $platformCode,
                'views_count' => $m['views'],
                'watch_time_seconds' => $m['watch_time_seconds'],
                'likes_count' => $m['likes'],
                'comments_count' => $m['comments'],
                'shares_count' => $m['shares'],
                'saves_count' => $m['saves'],
                'clicks_count' => $m['clicks'],
                'reach_count' => $m['reach'],
                'impressions_count' => $m['impressions'],
                'engagement_rate' => $engagementRate,
                'raw_data' => $platformData,
                'metric_availability' => $parsed['availability'],
            ]
        );
    }

    /**
     * Strictly parse official API fields WITHOUT fabricating unavailable metrics.
     */
    protected function parsePlatformMetrics(string $platform, array $data): array
    {
        $metrics = [
            'views' => 0,
            'watch_time_seconds' => 0,
            'likes' => 0,
            'comments' => 0,
            'shares' => 0,
            'saves' => 0,
            'clicks' => 0,
            'reach' => 0,
            'impressions' => 0,
        ];

        $availability = array_fill_keys(array_keys($metrics), 'unavailable');

        if (isset($data['error']) || (($data['status'] ?? null) === 'error')) {
            $errStatus = (isset($data['error']['code']) && in_array((int) $data['error']['code'], [10, 190, 200, 403], true))
                ? 'permission_error'
                : 'api_error';
            foreach ($availability as $k => $v) {
                $availability[$k] = $errStatus;
            }
            return ['metrics' => $metrics, 'availability' => $availability];
        }

        $assign = function (string $key, mixed $value) use (&$metrics, &$availability): void {
            if ($value !== null) {
                $metrics[$key] = (int) $value;
                $availability[$key] = 'available';
            }
        };

        switch ($platform) {
            case 'instagram':
                $assign('likes', $data['like_count'] ?? null);
                $assign('comments', $data['comments_count'] ?? null);
                $assign('impressions', $data['impressions'] ?? null);
                $assign('reach', $data['reach'] ?? null);
                $assign('views', $data['video_views'] ?? null);
                $assign('saves', $data['saved'] ?? null);
                break;

            case 'facebook':
                $assign('likes', $data['reactions']['summary']['total_count'] ?? ($data['likes'] ?? null));
                $assign('comments', $data['comments']['summary']['total_count'] ?? ($data['comments'] ?? null));
                $assign('shares', $data['shares']['count'] ?? ($data['shares'] ?? null));
                $assign('reach', $data['reach'] ?? null);
                $assign('impressions', $data['impressions'] ?? null);
                break;

            case 'youtube':
                $stats = $data['items'][0]['statistics'] ?? $data['statistics'] ?? [];
                $assign('views', $stats['viewCount'] ?? null);
                $assign('likes', $stats['likeCount'] ?? null);
                $assign('comments', $stats['commentCount'] ?? null);
                break;

            case 'tiktok':
                $assign('views', $data['share_info']['views'] ?? $data['view_count'] ?? $data['views'] ?? null);
                $assign('likes', $data['like_count'] ?? $data['likes'] ?? null);
                $assign('comments', $data['comment_count'] ?? $data['comments'] ?? null);
                $assign('shares', $data['share_count'] ?? $data['shares'] ?? null);
                break;

            case 'linkedin':
                $stats = $data['totalShareStatistics'] ?? $data;
                $assign('impressions', $stats['impressionCount'] ?? ($data['impressions'] ?? null));
                $assign('likes', $stats['likeCount'] ?? ($data['likes'] ?? null));
                $assign('comments', $stats['commentCount'] ?? ($data['comments'] ?? null));
                $assign('shares', $stats['shareCount'] ?? ($data['shares'] ?? null));
                $assign('clicks', $stats['clickCount'] ?? null);
                break;

            case 'x':
                $pm = $data['data']['public_metrics'] ?? $data['public_metrics'] ?? [];
                $npm = $data['data']['non_public_metrics'] ?? [];
                $assign('likes', $pm['like_count'] ?? null);
                $assign('comments', $pm['reply_count'] ?? null);
                $assign('shares', $pm['retweet_count'] ?? null);
                $assign('impressions', $npm['impression_count'] ?? ($pm['impression_count'] ?? null));
                $assign('clicks', $npm['url_link_clicks'] ?? null);
                break;

            case 'pinterest':
                $all = $data['all']['summary_metrics'] ?? $data['summary_metrics'] ?? $data;
                $assign('impressions', $all['IMPRESSION'] ?? null);
                $assign('saves', $all['SAVE'] ?? null);
                $assign('clicks', ($all['PIN_CLICK'] ?? 0) + ($all['OUTBOUND_CLICK'] ?? 0) ?: null);
                break;

            case 'telegram':
                // Telegram Bot API does not provide view/engagement stats for channel messages
                break;
        }

        return ['metrics' => $metrics, 'availability' => $availability];
    }

    public function syncSocialAccounts(?string $companyId = null): void
    {
        $query = SocialAccount::query()->where('connection_status', 'connected');
        if ($companyId) {
            $query->where('company_id', $companyId);
        }

        $accounts = $query->get();
        $today = Carbon::today()->toDateString();

        foreach ($accounts as $account) {
            try {
                $postCount = PublishingJob::where('social_account_id', $account->id)
                    ->where('status', 'success')
                    ->count();

                $avgEngagement = PostMetric::where('social_account_id', $account->id)
                    ->avg('engagement_rate') ?? 0.0;

                $followers = (int) ($account->meta_data['followers_count'] ?? 0);
                $following = (int) ($account->meta_data['following_count'] ?? 0);

                SocialAccountMetric::updateOrCreate(
                    [
                        'social_account_id' => $account->id,
                        'recorded_date' => $today,
                    ],
                    [
                        'company_id' => $account->company_id,
                        'followers_count' => $followers,
                        'following_count' => $following,
                        'posts_count' => $postCount,
                        'engagement_rate' => round($avgEngagement, 2),
                        'raw_data' => [
                            'synced_at' => Carbon::now()->toIso8601String(),
                            'has_followers_metadata' => isset($account->meta_data['followers_count']),
                        ],
                    ]
                );
            } catch (Exception $e) {
                Log::warning("Failed to sync account metric for {$account->id}: {$e->getMessage()}");
            }
        }
    }
}
