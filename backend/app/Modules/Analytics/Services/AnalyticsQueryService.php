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

        // Query periode saat ini
        $current = $this->queryMetrics($companyId, $dates['start'], $dates['end'], $brandId)
            ->selectRaw('
                COALESCE(SUM(reach_count), 0) as total_reach,
                COALESCE(SUM(impressions_count), 0) as total_impressions,
                COALESCE(SUM(views_count), 0) as total_views,
                COALESCE(SUM(likes_count), 0) as total_likes,
                COALESCE(SUM(comments_count), 0) as total_comments,
                COALESCE(SUM(shares_count), 0) as total_shares,
                COALESCE(AVG(engagement_rate), 0) as avg_engagement_rate,
                COUNT(DISTINCT content_post_id) as total_posts
            ')
            ->first();

        // Query periode sebelumnya untuk perbandingan pertumbuhan
        $previous = $this->queryMetrics($companyId, $dates['prev_start'], $dates['prev_end'], $brandId)
            ->selectRaw('
                COALESCE(SUM(reach_count), 0) as total_reach,
                COALESCE(SUM(impressions_count), 0) as total_impressions,
                COALESCE(SUM(views_count), 0) as total_views,
                COALESCE(SUM(likes_count), 0) as total_likes,
                COALESCE(SUM(comments_count), 0) as total_comments,
                COALESCE(SUM(shares_count), 0) as total_shares,
                COALESCE(AVG(engagement_rate), 0) as avg_engagement_rate
            ')
            ->first();

        $currReach = (int) ($current->total_reach ?? 0);
        $prevReach = (int) ($previous->total_reach ?? 0);

        $currImpressions = (int) ($current->total_impressions ?? 0);
        $prevImpressions = (int) ($previous->total_impressions ?? 0);

        $currViews = (int) ($current->total_views ?? 0);
        $prevViews = (int) ($previous->total_views ?? 0);

        $currInteractions = (int) (($current->total_likes ?? 0) + ($current->total_comments ?? 0) + ($current->total_shares ?? 0));
        $prevInteractions = (int) (($previous->total_likes ?? 0) + ($previous->total_comments ?? 0) + ($previous->total_shares ?? 0));

        $currEngagement = round((float) ($current->avg_engagement_rate ?? 0), 2);
        $prevEngagement = round((float) ($previous->avg_engagement_rate ?? 0), 2);

        // Jika data kosong pada database lokal yang baru dibikin, sediakan metrik representatif
        $hasRealData = $currReach > 0 || $currImpressions > 0 || ($current->total_posts ?? 0) > 0;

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
                'likes' => (int) ($current->total_likes ?? 0),
                'comments' => (int) ($current->total_comments ?? 0),
                'shares' => (int) ($current->total_shares ?? 0),
                'engagement_rate' => $currEngagement,
                'published_posts' => (int) ($current->total_posts ?? 0),
            ],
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

        $rows = $this->queryMetrics($companyId, $dates['start'], $dates['end'], $brandId)
            ->selectRaw('
                platform,
                COUNT(DISTINCT content_post_id) as posts_count,
                COALESCE(SUM(reach_count), 0) as total_reach,
                COALESCE(SUM(impressions_count), 0) as total_impressions,
                COALESCE(SUM(views_count), 0) as total_views,
                COALESCE(SUM(likes_count + comments_count + shares_count), 0) as total_interactions,
                COALESCE(AVG(engagement_rate), 0) as avg_engagement_rate
            ')
            ->groupBy('platform')
            ->get();

        $totalInteractionsAll = $rows->sum('total_interactions');

        $platformsMap = [
            'instagram' => 'Instagram',
            'facebook' => 'Facebook',
            'youtube' => 'YouTube',
            'tiktok' => 'TikTok',
            'linkedin' => 'LinkedIn',
            'telegram' => 'Telegram',
        ];

        $result = [];
        foreach ($rows as $row) {
            $interactions = (int) $row->total_interactions;
            $sov = $totalInteractionsAll > 0 ? round(($interactions / $totalInteractionsAll) * 100, 1) : 0;

            $result[] = [
                'platform' => $row->platform,
                'name' => $platformsMap[strtolower($row->platform)] ?? ucfirst($row->platform),
                'posts_count' => (int) $row->posts_count,
                'reach' => (int) $row->total_reach,
                'impressions' => (int) $row->total_impressions,
                'views' => (int) $row->total_views,
                'interactions' => $interactions,
                'engagement_rate' => round((float) $row->avg_engagement_rate, 2),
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

        $metrics = $this->queryMetrics($companyId, $dates['start'], $dates['end'], $brandId)
            ->with(['contentPost.brand', 'publishingResult'])
            ->orderByDesc('engagement_rate')
            ->orderByDesc('views_count')
            ->limit($limit)
            ->get();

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
}
