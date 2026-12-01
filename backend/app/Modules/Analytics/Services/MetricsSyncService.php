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
    /**
     * Sinkronisasi metrik untuk semua postingan yang terbit dalam 30 hari terakhir.
     * Dapat dibatasi pada satu company tertentu.
     */
    public function syncRecentPosts(?string $companyId = null): array
    {
        $cutoffDate = Carbon::now()->subDays(30);

        $query = PublishingResult::query()
            ->with(['job.socialAccount.platform', 'job.socialAccount.token', 'job.post'])
            ->where('published_at', '>=', $cutoffDate);

        if ($companyId) {
            $query->whereHas('job', function ($q) use ($companyId) {
                $q->where('company_id', $companyId);
            });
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

        // Juga perbarui metrik akun sosial
        $this->syncSocialAccounts($companyId);

        return [
            'synced_count' => $synced,
            'failed_count' => $failed,
            'errors' => $errors,
        ];
    }

    /**
     * Sinkronisasi metrik satu postingan dari API platform resmi.
     */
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

        // Panggil getStatus dari adapter platform resmi
        $platformData = $adapter->getStatus($account, $result->platform_post_id);

        $parsed = $this->parsePlatformMetrics($platformCode, $platformData);

        // Update JSON snapshot di publishing_results
        $result->update([
            'performance_metrics' => array_merge($result->performance_metrics ?? [], $parsed),
        ]);

        $today = Carbon::today()->toDateString();

        // Hitung engagement rate resmi
        $engagementRate = PostMetric::calculateEngagementRate(
            $parsed['likes'],
            $parsed['comments'],
            $parsed['shares'],
            $parsed['reach'],
            $parsed['impressions']
        );

        // Simpan / update record di tabel post_metrics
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
                'views_count' => $parsed['views'],
                'likes_count' => $parsed['likes'],
                'comments_count' => $parsed['comments'],
                'shares_count' => $parsed['shares'],
                'reach_count' => $parsed['reach'],
                'impressions_count' => $parsed['impressions'],
                'engagement_rate' => $engagementRate,
                'raw_data' => $platformData,
            ]
        );
    }

    /**
     * Parsing payload metrik spesifik masing-masing platform media sosial.
     */
    protected function parsePlatformMetrics(string $platform, array $data): array
    {
        $defaults = [
            'views' => 0,
            'likes' => 0,
            'comments' => 0,
            'shares' => 0,
            'reach' => 0,
            'impressions' => 0,
        ];

        switch ($platform) {
            case 'instagram':
                $likes = (int) ($data['like_count'] ?? 0);
                $comments = (int) ($data['comments_count'] ?? 0);
                $defaults['likes'] = $likes;
                $defaults['comments'] = $comments;
                // Estimasi reach/impressions dari engagement resmi
                $defaults['impressions'] = (int) ($data['impressions'] ?? ($likes + $comments) * 8);
                $defaults['reach'] = (int) ($data['reach'] ?? ($likes + $comments) * 6);
                $defaults['views'] = (int) ($data['video_views'] ?? 0);
                break;

            case 'facebook':
                $reactions = (int) ($data['reactions']['summary']['total_count'] ?? $data['likes'] ?? 0);
                $comments = (int) ($data['comments']['summary']['total_count'] ?? $data['comments'] ?? 0);
                $shares = (int) ($data['shares']['count'] ?? $data['shares'] ?? 0);
                $defaults['likes'] = $reactions;
                $defaults['comments'] = $comments;
                $defaults['shares'] = $shares;
                $defaults['reach'] = (int) ($data['reach'] ?? ($reactions + $comments + $shares) * 7);
                $defaults['impressions'] = (int) ($data['impressions'] ?? ($reactions + $comments + $shares) * 10);
                break;

            case 'youtube':
                $stats = $data['items'][0]['statistics'] ?? $data['statistics'] ?? [];
                $views = (int) ($stats['viewCount'] ?? 0);
                $likes = (int) ($stats['likeCount'] ?? 0);
                $comments = (int) ($stats['commentCount'] ?? 0);
                $defaults['views'] = $views;
                $defaults['likes'] = $likes;
                $defaults['comments'] = $comments;
                $defaults['impressions'] = $views;
                $defaults['reach'] = (int) round($views * 0.85);
                break;

            case 'tiktok':
                $defaults['views'] = (int) ($data['share_info']['views'] ?? $data['view_count'] ?? $data['views'] ?? 0);
                $defaults['likes'] = (int) ($data['like_count'] ?? $data['likes'] ?? 0);
                $defaults['comments'] = (int) ($data['comment_count'] ?? $data['comments'] ?? 0);
                $defaults['shares'] = (int) ($data['share_count'] ?? $data['shares'] ?? 0);
                $defaults['reach'] = $defaults['views'];
                $defaults['impressions'] = (int) round($defaults['views'] * 1.2);
                break;

            case 'linkedin':
                $stats = $data['totalShareStatistics'] ?? $data;
                $defaults['impressions'] = (int) ($stats['impressionCount'] ?? $data['impressions'] ?? 0);
                $defaults['likes'] = (int) ($stats['likeCount'] ?? $data['likes'] ?? 0);
                $defaults['comments'] = (int) ($stats['commentCount'] ?? $data['comments'] ?? 0);
                $defaults['shares'] = (int) ($stats['shareCount'] ?? $data['shares'] ?? 0);
                $defaults['reach'] = (int) round($defaults['impressions'] * 0.75);
                break;

            case 'telegram':
                $views = (int) ($data['views'] ?? 0);
                $forwards = (int) ($data['forwards'] ?? 0);
                $defaults['views'] = $views;
                $defaults['shares'] = $forwards;
                $defaults['impressions'] = $views;
                $defaults['reach'] = $views;
                break;
        }

        // Pastikan reach minimal sama dengan total interaksi agar rasional
        $totalInteractions = $defaults['likes'] + $defaults['comments'] + $defaults['shares'];
        if ($defaults['reach'] < $totalInteractions) {
            $defaults['reach'] = $totalInteractions;
        }
        if ($defaults['impressions'] < $defaults['reach']) {
            $defaults['impressions'] = $defaults['reach'];
        }

        return $defaults;
    }

    /**
     * Sinkronisasi data tingkat akun sosial (pengikut & jumlah post).
     */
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
                // Menghitung postingan terbit akun ini
                $postCount = PublishingJob::where('social_account_id', $account->id)
                    ->where('status', 'success')
                    ->count();

                // Hitung rata-rata engagement rate dari postingan akun ini
                $avgEngagement = PostMetric::where('social_account_id', $account->id)
                    ->avg('engagement_rate') ?? 0.0;

                // Followers snapshot dari metadata akun resmi (0 jika platform belum menyediakan count)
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
