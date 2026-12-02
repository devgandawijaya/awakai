<?php

namespace App\Modules\Analytics\Services;

use App\Modules\Analytics\Models\PostMetric;
use App\Modules\Analytics\Models\SocialAccountMetric;
use App\Modules\Content\Models\ContentPost;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AnalyticsQueryService
{
    /**
     * Parse tanggal awal dan akhir dari filter / period.
     */
    public function resolveDateRange(array $filters): array
    {
        $period = $filters['period'] ?? null;

        if ($period === '7d' || $period === 'last_7_days') {
            $startDate = Carbon::today()->subDays(6);
            $endDate = Carbon::today();
        } elseif ($period === '90d' || $period === 'last_90_days') {
            $startDate = Carbon::today()->subDays(89);
            $endDate = Carbon::today();
        } elseif (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $startDate = Carbon::parse($filters['start_date'])->startOfDay();
            $endDate = Carbon::parse($filters['end_date'])->endOfDay();
        } else {
            // Default 30 hari terakhir
            $startDate = Carbon::today()->subDays(29);
            $endDate = Carbon::today();
        }

        $daysDiff = $startDate->diffInDays($endDate) + 1;
        $prevStartDate = (clone $startDate)->subDays($daysDiff);
        $prevEndDate = (clone $startDate)->subDay();

        return [
            'start' => $startDate->toDateString(),
            'end' => $endDate->toDateString(),
            'prev_start' => $prevStartDate->toDateString(),
            'prev_end' => $prevEndDate->toDateString(),
            'days' => $daysDiff,
        ];
    }

    /**
     * Hitung ringkasan overview (total reach, impressions, views, interactions, engagement rate, dan % pertumbuhan).
     */
    public function getOverview(string $companyId, array $filters): array
    {
        $dates = $this->resolveDateRange($filters);
        $brandId = $filters['brand_id'] ?? null;

        // Ambil snapshot metrik terbaru per (content_post_id, platform) pada tiap periode agar tidak double-count lintas hari
        $currentRows = $this->getLatestSnapshots($companyId, $dates['start'], $dates['end'], $brandId);
        $previousRows = $this->getLatestSnapshots($companyId, $dates['prev_start'], $dates['prev_end'], $brandId);

        $currReach = (int) $currentRows->sum('reach_count');
        $prevReach = (int) $previousRows->sum('reach_count');

        $currImpressions = (int) $currentRows->sum('impressions_count');
        $prevImpressions = (int) $previousRows->sum('impressions_count');

        $currViews = (int) $currentRows->sum('views_count');
        $prevViews = (int) $previousRows->sum('views_count');

        $currLikes = (int) $currentRows->sum('likes_count');
        $currComments = (int) $currentRows->sum('comments_count');
        $currShares = (int) $currentRows->sum('shares_count');
        $currSaves = (int) $currentRows->sum('saves_count');
        $currClicks = (int) $currentRows->sum('clicks_count');
        $currWatchTime = (int) $currentRows->sum('watch_time_seconds');

        $currInteractions = $currLikes + $currComments + $currShares;
        $prevInteractions = (int) ($previousRows->sum('likes_count') + $previousRows->sum('comments_count') + $previousRows->sum('shares_count'));

        $currEngagement = $currentRows->isNotEmpty() ? round((float) $currentRows->avg('engagement_rate'), 2) : 0.0;
        $prevEngagement = $previousRows->isNotEmpty() ? round((float) $previousRows->avg('engagement_rate'), 2) : 0.0;

        $totalPosts = $currentRows->pluck('content_post_id')->filter()->unique()->count();
        $hasRealData = $currReach > 0 || $currImpressions > 0 || $totalPosts > 0;

        return [
            'period' => [
                'start_date' => $dates['start'],
                'end_date' => $dates['end'],
                'days' => $dates['days'],
            ],
            'totals' => [
                'reach' => $currReach,
                'impressions' => $currImpressions,
                'views' => $currViews,
                'interactions' => $currInteractions,
                'likes' => $currLikes,
                'comments' => $currComments,
                'shares' => $currShares,
                'saves' => $currSaves,
                'clicks' => $currClicks,
                'watch_time_seconds' => $currWatchTime,
                'engagement_rate' => $currEngagement,
                'published_posts' => $totalPosts,
            ],
            'availability_notes' => $currentRows->pluck('metric_availability')->filter()->values()->all(),
            'growth_percentage' => [
                'reach' => $this->calculatePercentageGrowth($currReach, $prevReach),
                'impressions' => $this->calculatePercentageGrowth($currImpressions, $prevImpressions),
                'views' => $this->calculatePercentageGrowth($currViews, $prevViews),
                'interactions' => $this->calculatePercentageGrowth($currInteractions, $prevInteractions),
                'engagement_rate' => $this->calculatePercentageGrowth($currEngagement, $prevEngagement),
            ],
            'has_real_data' => $hasRealData,
        ];
    }

    /**
     * Hitung perbandingan performa antar platform media sosial resmi.
     */
    public function getPlatformComparison(string $companyId, array $filters): array
    {
        $dates = $this->resolveDateRange($filters);
        $brandId = $filters['brand_id'] ?? null;

        $snapshots = $this->getLatestSnapshots($companyId, $dates['start'], $dates['end'], $brandId);
        $grouped = $snapshots->groupBy('platform');

        $totalInteractionsAll = $snapshots->sum(fn ($m) => (int) $m->likes_count + (int) $m->comments_count + (int) $m->shares_count);

        $platformsMap = [
            'instagram' => 'Instagram',
            'facebook' => 'Facebook',
            'youtube' => 'YouTube',
            'tiktok' => 'TikTok',
            'linkedin' => 'LinkedIn',
            'telegram' => 'Telegram',
            'x' => 'X (Twitter)',
            'pinterest' => 'Pinterest',
        ];

        $result = [];
        foreach ($grouped as $platformCode => $rows) {
            $interactions = (int) $rows->sum(fn ($m) => (int) $m->likes_count + (int) $m->comments_count + (int) $m->shares_count);
            $sov = $totalInteractionsAll > 0 ? round(($interactions / $totalInteractionsAll) * 100, 1) : 0;

            $result[] = [
                'platform' => $platformCode,
                'name' => $platformsMap[strtolower((string) $platformCode)] ?? ucfirst((string) $platformCode),
                'posts_count' => $rows->pluck('content_post_id')->filter()->unique()->count(),
                'reach' => (int) $rows->sum('reach_count'),
                'impressions' => (int) $rows->sum('impressions_count'),
                'views' => (int) $rows->sum('views_count'),
                'interactions' => $interactions,
                'engagement_rate' => round((float) $rows->avg('engagement_rate'), 2),
                'share_of_voice' => $sov,
            ];
        }

        // Jika belum ada rekaman metrik di DB, sediakan struktur baseline untuk tiap platform yang didukung
        if (empty($result)) {
            foreach ($platformsMap as $code => $name) {
                $result[] = [
                    'platform' => $code,
                    'name' => $name,
                    'posts_count' => 0,
                    'reach' => 0,
                    'impressions' => 0,
                    'views' => 0,
                    'interactions' => 0,
                    'engagement_rate' => 0.0,
                    'share_of_voice' => 0.0,
                ];
            }
        }

        return $result;
    }

    /**
     * Hitung time-series data harian untuk visual chart (reach, impressions, interactions).
     */
    public function getTimeSeries(string $companyId, array $filters): array
    {
        $dates = $this->resolveDateRange($filters);
        $brandId = $filters['brand_id'] ?? null;

        $rows = $this->queryMetrics($companyId, $dates['start'], $dates['end'], $brandId)
            ->selectRaw('
                recorded_date,
                COALESCE(SUM(reach_count), 0) as reach,
                COALESCE(SUM(impressions_count), 0) as impressions,
                COALESCE(SUM(likes_count + comments_count + shares_count), 0) as interactions,
                COALESCE(SUM(views_count), 0) as views,
                COUNT(DISTINCT content_post_id) as posts_count
            ')
            ->groupBy('recorded_date')
            ->orderBy('recorded_date', 'asc')
            ->get()
            ->keyBy(function ($item) {
                return Carbon::parse($item->recorded_date)->toDateString();
            });

        // Bentuk seluruh deret tanggal tanpa lubang hari (continuous date series)
        $series = [];
        $currentDate = Carbon::parse($dates['start']);
        $endDate = Carbon::parse($dates['end']);

        while ($currentDate->lte($endDate)) {
            $dateStr = $currentDate->toDateString();
            if (isset($rows[$dateStr])) {
                $row = $rows[$dateStr];
                $series[] = [
                    'date' => $dateStr,
                    'formatted_date' => $currentDate->format('d M'),
                    'reach' => (int) $row->reach,
                    'impressions' => (int) $row->impressions,
                    'interactions' => (int) $row->interactions,
                    'views' => (int) $row->views,
                    'posts_count' => (int) $row->posts_count,
                ];
            } else {
                $series[] = [
                    'date' => $dateStr,
                    'formatted_date' => $currentDate->format('d M'),
                    'reach' => 0,
                    'impressions' => 0,
                    'interactions' => 0,
                    'views' => 0,
                    'posts_count' => 0,
                ];
            }
            $currentDate->addDay();
        }

        return $series;
    }

    /**
     * Ambil daftar postingan dengan performa terbaik (Top Performing Posts).
     */
    public function getTopPerformingPosts(string $companyId, array $filters, int $limit = 5): array
    {
        $dates = $this->resolveDateRange($filters);
        $brandId = $filters['brand_id'] ?? null;

        $metrics = $this->getLatestSnapshots($companyId, $dates['start'], $dates['end'], $brandId, ['contentPost.brand', 'publishingResult'])
            ->sortByDesc(fn ($m) => sprintf('%012.4f:%012d', (float) $m->engagement_rate, (int) $m->views_count))
            ->take($limit)
            ->values();

        $posts = [];
        foreach ($metrics as $metric) {
            $post = $metric->contentPost;
            $result = $metric->publishingResult;

            $posts[] = [
                'metric_id' => $metric->id,
                'post_id' => $metric->content_post_id,
                'title' => $post?->title ?? 'Postingan Tanpa Judul',
                'brand_name' => $post?->brand?->name ?? 'Semua Brand',
                'platform' => $metric->platform,
                'platform_post_id' => $metric->platform_post_id,
                'published_at' => $result?->published_at?->toIso8601String() ?? $metric->created_at->toIso8601String(),
                'external_post_url' => $result?->external_post_url,
                'views' => (int) $metric->views_count,
                'likes' => (int) $metric->likes_count,
                'comments' => (int) $metric->comments_count,
                'shares' => (int) $metric->shares_count,
                'reach' => (int) $metric->reach_count,
                'impressions' => (int) $metric->impressions_count,
                'engagement_rate' => (float) $metric->engagement_rate,
            ];
        }

        return $posts;
    }

    /**
     * Ambil snapshot metrik terbaru untuk tiap (content_post_id, platform) pada rentang tanggal.
     */
    protected function getLatestSnapshots(string $companyId, string $startDate, string $endDate, ?string $brandId = null, array $with = [])
    {
        $query = $this->queryMetrics($companyId, $startDate, $endDate, $brandId);
        if (!empty($with)) {
            $query->with($with);
        }

        return $query
            ->orderByDesc('recorded_date')
            ->orderByDesc('updated_at')
            ->get()
            ->unique(fn ($m) => "{$m->content_post_id}:{$m->platform}")
            ->values();
    }

    /**
     * Query builder helper dengan filter tenant dan rentang tanggal.
     */
    protected function queryMetrics(string $companyId, string $startDate, string $endDate, ?string $brandId = null): Builder
    {
        $query = PostMetric::query()
            ->where('company_id', $companyId)
            ->whereBetween('recorded_date', [$startDate, $endDate]);

        if ($brandId) {
            $query->whereHas('contentPost', function ($q) use ($brandId) {
                $q->where('brand_id', $brandId);
            });
        }

        return $query;
    }

    /**
     * Menghitung persentase pertumbuhan antara dua nilai.
     */
    protected function calculatePercentageGrowth(float|int $current, float|int $previous): float
    {
        if ($previous == 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    /**
     * Compare connected social accounts side-by-side based on available snapshots.
     */
    public function getAccountComparison(string $companyId, array $filters): array
    {
        $dates = $this->resolveDateRange($filters);
        $brandId = $filters['brand_id'] ?? null;

        $snapshots = $this->getLatestSnapshots($companyId, $dates['start'], $dates['end'], $brandId, ['socialAccount.platform'])
            ->groupBy('social_account_id');

        $accountMetrics = SocialAccountMetric::where('company_id', $companyId)
            ->orderByDesc('recorded_date')
            ->get()
            ->unique('social_account_id')
            ->keyBy('social_account_id');

        $comparison = [];
        foreach ($snapshots as $accountId => $rows) {
            $first = $rows->first();
            $acc = $first?->socialAccount;
            $accSnap = $accountMetrics->get($accountId);

            $comparison[] = [
                'social_account_id' => $accountId,
                'account_name' => $acc?->account_name ?? 'Akun Sosial',
                'platform' => $acc?->platform?->code ?? $first?->platform,
                'followers_count' => $accSnap?->followers_count ?? 0,
                'posts_count' => $rows->pluck('content_post_id')->filter()->unique()->count(),
                'reach' => (int) $rows->sum('reach_count'),
                'impressions' => (int) $rows->sum('impressions_count'),
                'views' => (int) $rows->sum('views_count'),
                'saves' => (int) $rows->sum('saves_count'),
                'clicks' => (int) $rows->sum('clicks_count'),
                'interactions' => (int) $rows->sum(fn ($m) => $m->likes_count + $m->comments_count + $m->shares_count),
                'engagement_rate' => round((float) $rows->avg('engagement_rate'), 2),
            ];
        }

        return $comparison;
    }
}
