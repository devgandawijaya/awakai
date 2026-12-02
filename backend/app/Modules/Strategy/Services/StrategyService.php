<?php

namespace App\Modules\Strategy\Services;

use App\Modules\AI\Models\AiAgent;
use App\Modules\AI\Services\AIAgentService;
use App\Modules\AI\Services\AIRouterService;
use App\Modules\AI\Services\BrandVoiceContextBuilder;
use App\Modules\Analytics\Services\AnalyticsQueryService;
use App\Modules\Brand\Models\Brand;
use App\Modules\Content\Models\ContentPost;
use App\Modules\Content\Services\ContentService;
use App\Modules\Strategy\Models\ContentStrategy;
use App\Modules\Strategy\Models\StrategyItem;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class StrategyService
{
    public function __construct(
        protected AnalyticsQueryService $analyticsQuery,
        protected AIRouterService $aiRouter,
        protected AIAgentService $agentService,
        protected BrandVoiceContextBuilder $contextBuilder,
        protected ContentService $contentService
    ) {}

    public function listStrategies(string $companyId, ?string $search = null)
    {
        $query = ContentStrategy::where('company_id', $companyId)
            ->with(['brand:id,name', 'agent:id,name', 'items']);

        if (!empty(trim((string) $search))) {
            $term = '%' . mb_strtolower(trim((string) $search)) . '%';
            $query->whereRaw("LOWER(COALESCE(goal, '')) LIKE ?", [$term]);
        }

        return $query->orderByDesc('created_at')->paginate(10);
    }

    public function deleteStrategy(string $companyId, string $id): void
    {
        $strategy = ContentStrategy::where('company_id', $companyId)->findOrFail($id);
        $strategy->delete();
    }

    public function generateStrategy(string $companyId, string $userId, array $params): ContentStrategy
    {
        $brand = !empty($params['brand_id'])
            ? Brand::where('company_id', $companyId)->with('guidelines')->findOrFail($params['brand_id'])
            : Brand::where('company_id', $companyId)->with('guidelines')->first();

        $agent = !empty($params['ai_agent_id'])
            ? AiAgent::where('company_id', $companyId)->where('is_active', true)->find($params['ai_agent_id'])
            : null;

        $periodType = $params['period_type'] ?? 'weekly';
        $start = Carbon::parse($params['period_start'] ?? Carbon::today())->startOfDay();
        $end = $periodType === 'monthly'
            ? (clone $start)->addDays(29)
            : (clone $start)->addDays(6);

        // Gather real observed analytics & historical post coverage
        $overview = $this->analyticsQuery->getOverview($companyId, ['period' => '30d', 'brand_id' => $brand?->id]);
        $platforms = $this->analyticsQuery->getPlatformComparison($companyId, ['period' => '30d', 'brand_id' => $brand?->id]);
        $topPosts = $this->analyticsQuery->getTopPerformingPosts($companyId, ['period' => '30d', 'brand_id' => $brand?->id], 5);

        $recentPostsCount = ContentPost::where('company_id', $companyId)
            ->where('created_at', '>=', Carbon::now()->subDays(30))
            ->count();

        // Permitted public trend / competitor URL summaries (SSRF-guarded)
        $trendSignals = $this->fetchPermittedPublicSignals($params['trend_urls'] ?? []);
        $competitorSignals = $this->fetchPermittedPublicSignals($params['competitor_urls'] ?? []);

        $systemPrompt = $agent
            ? $this->agentService->buildAgentSystemPrompt($agent, $brand)
            : ($brand ? $this->contextBuilder->build($brand, $params['language'] ?? 'id') : 'You are an Enterprise Social Media Strategist.');

        $observedJson = json_encode([
            'has_real_metrics' => $overview['has_real_data'],
            'recent_posts_30d' => $recentPostsCount,
            'totals' => $overview['totals'],
            'platforms' => $platforms,
            'top_posts' => $topPosts,
            'public_trends' => $trendSignals,
            'public_competitors' => $competitorSignals,
        ], JSON_UNESCAPED_UNICODE);

        $goalsList = implode(', ', $params['goals'] ?? ['Meningkatkan engagement dan konsistensi publikasi']);
        $daysSpan = $periodType === 'monthly' ? 12 : 7;

        $userPrompt = <<<PROMPT
Susun strategi konten {$periodType} untuk periode {$start->toDateString()} s/d {$end->toDateString()}.
Tujuan: {$goalsList}
Data Aktual Tersedia (JANGAN mengarang metrik historis di luar data ini; tandai setiap proyeksi sebagai estimasi/asumsi):
{$observedJson}

Kembalikan JSON terstruktur:
{
  "title": "Judul Strategi",
  "topic_recommendations": [{"topic": "...", "rationale": "...", "basis": "observed_data|estimate"}],
  "keyword_recommendations": ["#keyword1", "#keyword2"],
  "audience_insights": {"summary": "...", "data_basis": "observed|estimated_from_brand_profile"},
  "content_gaps": [{"gap": "...", "opportunity": "..."}],
  "performance_evaluation": {"summary": "...", "assumptions": ["..."]},
  "ai_recommendations": ["Rekomendasi 1", "Rekomendasi 2"],
  "planned_items": [
    {
      "day_offset": 0,
      "platform_code": "instagram",
      "content_format": "carousel",
      "topic": "Topik spesifik",
      "keywords": ["#tag1"],
      "brief": "Arahan eksekusi singkat"
    }
  ]
}
Buat minimal {$daysSpan} item di planned_items.
PROMPT;

        $exec = $this->aiRouter->execute(
            companyId: $companyId,
            userId: $userId,
            featureType: 'content_strategy',
            systemInstruction: $systemPrompt,
            userPrompt: $userPrompt,
            requestedModel: $params['model'] ?? $agent?->model_code,
            agent: $agent,
            requireJson: true,
            maxTokens: 3000
        );

        $data = $exec['result']->structuredData ?? [];

        return DB::transaction(function () use ($companyId, $brand, $agent, $params, $periodType, $start, $end, $data, $trendSignals, $competitorSignals) {
            $strategy = ContentStrategy::create([
                'company_id' => $companyId,
                'brand_id' => $brand?->id,
                'ai_agent_id' => $agent?->id,
                'title' => $data['title'] ?? ($params['title'] ?? "Strategi Konten {$periodType} (" . $start->format('d M') . ')'),
                'period_type' => $periodType,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'goals' => $params['goals'] ?? [],
                'topic_recommendations' => $data['topic_recommendations'] ?? [],
                'keyword_recommendations' => $data['keyword_recommendations'] ?? [],
                'trend_signals' => $trendSignals,
                'audience_insights' => $data['audience_insights'] ?? [],
                'competitor_research' => $competitorSignals,
                'content_gaps' => $data['content_gaps'] ?? [],
                'performance_evaluation' => $data['performance_evaluation'] ?? [],
                'ai_recommendations' => $data['ai_recommendations'] ?? [],
                'status' => 'active',
            ]);

            foreach (($data['planned_items'] ?? []) as $idx => $item) {
                $offset = max(0, (int) ($item['day_offset'] ?? $idx));
                $plannedDate = (clone $start)->addDays($offset);
                if ($plannedDate->gt($end)) {
                    $plannedDate = (clone $end);
                }

                StrategyItem::create([
                    'company_id' => $companyId,
                    'strategy_id' => $strategy->id,
                    'planned_date' => $plannedDate->toDateString(),
                    'platform_code' => strtolower((string) ($item['platform_code'] ?? 'instagram')),
                    'content_format' => (string) ($item['content_format'] ?? 'post'),
                    'topic' => (string) ($item['topic'] ?? 'Konten Terjadwal'),
                    'keywords' => $item['keywords'] ?? [],
                    'brief' => $item['brief'] ?? null,
                    'status' => 'planned',
                ]);
            }

            return $strategy->load(['brand:id,name', 'agent:id,name', 'items']);
        });
    }

    public function promoteItemToDraft(string $companyId, string $userId, string $itemId): StrategyItem
    {
        $item = StrategyItem::where('company_id', $companyId)->with('strategy')->findOrFail($itemId);
        $brandId = $item->strategy?->brand_id
            ?? Brand::where('company_id', $companyId)->value('id');

        if (!$brandId) {
            throw new Exception('Buat minimal satu Brand sebelum mengubah rencana strategi menjadi draft konten.');
        }

        $post = $this->contentService->createPost($companyId, $userId, [
            'brand_id' => $brandId,
            'ai_agent_id' => $item->strategy?->ai_agent_id,
            'content_format' => in_array($item->content_format, ['post', 'article', 'carousel', 'video_short', 'product_promo', 'thread'], true)
                ? $item->content_format
                : 'post',
            'title' => $item->topic,
            'master_caption' => $item->brief ?: $item->topic,
            'master_hashtags' => $item->keywords ?? [],
            'status' => 'draft',
            'scheduled_at' => $item->planned_date->setTime(10, 0)->toIso8601String(),
            'provenance_metadata' => [
                'source' => 'ai_content_strategy',
                'strategy_id' => $item->strategy_id,
                'strategy_item_id' => $item->id,
            ],
            'variants' => [[
                'platform_code' => $item->platform_code,
                'caption' => $item->brief ?: $item->topic,
                'hashtags' => $item->keywords ?? [],
            ]],
        ]);

        $item->update([
            'content_post_id' => $post->id,
            'status' => 'drafted',
        ]);

        return $item->fresh('contentPost');
    }

    protected function fetchPermittedPublicSignals(array $urls): array
    {
        $signals = [];
        foreach (array_slice($urls, 0, 3) as $url) {
            $parsed = parse_url((string) $url);
            $host = strtolower($parsed['host'] ?? '');
            $scheme = strtolower($parsed['scheme'] ?? '');
            if (!in_array($scheme, ['http', 'https'], true) || empty($host)) {
                continue;
            }
            if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true) || str_starts_with($host, '10.') || str_starts_with($host, '192.168.')) {
                continue;
            }
            try {
                $resp = Http::timeout(8)->get($url);
                if ($resp->successful()) {
                    $title = '';
                    if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $resp->body(), $m)) {
                        $title = html_entity_decode(trim($m[1]));
                    }
                    $signals[] = [
                        'url' => $url,
                        'title' => $title ?: $host,
                        'excerpt' => mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($resp->body()))), 0, 400),
                    ];
                }
            } catch (Exception) {
                $signals[] = ['url' => $url, 'title' => $host, 'excerpt' => 'Tidak dapat dijangkau saat pengambilan publik.'];
            }
        }
        return $signals;
    }
}
