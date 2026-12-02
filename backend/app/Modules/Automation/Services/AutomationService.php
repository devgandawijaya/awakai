<?php

namespace App\Modules\Automation\Services;

use App\Modules\AI\Services\AIAgentService;
use App\Modules\AI\Services\AIRouterService;
use App\Modules\AI\Services\BrandVoiceContextBuilder;
use App\Modules\Analytics\Models\PostMetric;
use App\Modules\Automation\Jobs\RunAutomationPipelineJob;
use App\Modules\Automation\Models\Automation;
use App\Modules\Automation\Models\AutomationExecution;
use App\Modules\Billing\Services\QuotaEnforcementService;
use App\Modules\Company\Services\CompanyService;
use App\Modules\Content\Models\ContentPost;
use App\Modules\Content\Services\ContentService;
use App\Modules\Publishing\DTOs\PublishPayloadDTO;
use App\Modules\Publishing\Services\PublishingService;
use App\Modules\Social\Adapters\SocialPublisherFactory;
use App\Modules\Social\Models\SocialAccount;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AutomationService
{
    public function __construct(
        protected AIRouterService $aiRouter,
        protected AIAgentService $agentService,
        protected BrandVoiceContextBuilder $contextBuilder,
        protected ContentService $contentService,
        protected PublishingService $publishingService,
        protected QuotaEnforcementService $quotaService
    ) {}

    public function listForCompany(string $companyId, ?string $search = null)
    {
        $query = Automation::where('company_id', $companyId)
            ->with(['brand:id,name', 'agent:id,name,role_type'])
            ->withCount('executions');

        if (!empty(trim((string) $search))) {
            $term = '%' . mb_strtolower(trim((string) $search)) . '%';
            $query->whereRaw('LOWER(name) LIKE ?', [$term]);
        }

        return $query->orderByDesc('created_at')->get();
    }

    public function create(string $companyId, string $userId, array $data): Automation
    {
        $automation = Automation::create([
            'company_id' => $companyId,
            'brand_id' => $data['brand_id'],
            'ai_agent_id' => $data['ai_agent_id'] ?? null,
            'company_ai_provider_id' => $data['company_ai_provider_id'] ?? null,
            'name' => $data['name'],
            'status' => $data['status'] ?? 'active',
            'approval_mode' => $data['approval_mode'] ?? 'manual_approval',
            'categories' => $data['categories'] ?? [],
            'topics' => $data['topics'] ?? [],
            'target_account_ids' => $data['target_account_ids'] ?? [],
            'content_formats' => $data['content_formats'] ?? ['post'],
            'language' => $data['language'] ?? 'id',
            'target_audience' => $data['target_audience'] ?? null,
            'brand_voice' => $data['brand_voice'] ?? null,
            'frequency_type' => $data['frequency_type'] ?? 'daily',
            'daily_limit' => (int) ($data['daily_limit'] ?? 2),
            'timezone' => $data['timezone'] ?? 'Asia/Jakarta',
            'preferred_times' => $data['preferred_times'] ?? ['09:00', '18:00'],
            'monthly_credit_budget' => $data['monthly_credit_budget'] ?? null,
            'next_run_at' => Carbon::now()->addMinutes(5),
        ]);

        CompanyService::recordAudit($companyId, $userId, 'automation.created', 'automation', $automation->id, null, ['name' => $automation->name]);
        return $automation->load(['brand:id,name', 'agent:id,name,role_type']);
    }

    public function update(string $companyId, string $id, ?string $userId, array $data): Automation
    {
        $automation = Automation::where('company_id', $companyId)->findOrFail($id);
        $automation->update($data);
        CompanyService::recordAudit($companyId, $userId, 'automation.updated', 'automation', $automation->id);
        return $automation->fresh(['brand:id,name', 'agent:id,name,role_type']);
    }

    public function delete(string $companyId, string $id, ?string $userId = null): void
    {
        $automation = Automation::where('company_id', $companyId)->findOrFail($id);
        $name = $automation->name;
        $automation->delete();
        CompanyService::recordAudit($companyId, $userId, 'automation.deleted', 'automation', $id, ['name' => $name]);
    }

    public function setStatus(string $companyId, string $id, string $status, ?string $userId = null, ?string $reason = null): Automation
    {
        $automation = Automation::where('company_id', $companyId)->findOrFail($id);
        $automation->update([
            'status' => $status,
            'emergency_stop_reason' => $reason,
        ]);

        if (in_array($status, ['stopped', 'emergency_stopped'], true)) {
            AutomationExecution::where('automation_id', $automation->id)
                ->whereIn('status', ['queued', 'running'])
                ->update(['status' => 'cancelled', 'finished_at' => Carbon::now()]);
        }

        CompanyService::recordAudit($companyId, $userId, "automation.{$status}", 'automation', $automation->id, null, ['reason' => $reason]);
        return $automation->fresh();
    }

    public function emergencyStopAll(string $companyId, ?string $userId, ?string $reason = null): int
    {
        return DB::transaction(function () use ($companyId, $userId, $reason) {
            $count = Automation::where('company_id', $companyId)
                ->whereIn('status', ['active', 'paused'])
                ->update([
                    'status' => 'emergency_stopped',
                    'emergency_stop_reason' => $reason ?: 'Manual emergency stop triggered.',
                ]);

            AutomationExecution::where('company_id', $companyId)
                ->whereIn('status', ['queued', 'running'])
                ->update([
                    'status' => 'cancelled',
                    'error_message' => 'Cancelled by emergency stop.',
                    'finished_at' => Carbon::now(),
                ]);

            CompanyService::recordAudit($companyId, $userId, 'automation.emergency_stop_all', 'company', $companyId, null, ['stopped_count' => $count]);
            return $count;
        });
    }

    public function triggerNow(string $companyId, string $id, ?string $windowKey = null): AutomationExecution
    {
        $automation = Automation::where('company_id', $companyId)->findOrFail($id);
        if ($automation->status !== 'active') {
            throw new Exception("Otomatisasi berstatus [{$automation->status}] dan tidak dapat dijalankan.");
        }

        $todayRuns = AutomationExecution::where('automation_id', $automation->id)
            ->whereDate('created_at', Carbon::now($automation->timezone)->toDateString())
            ->whereNotIn('status', ['cancelled', 'failed'])
            ->count();

        if ($todayRuns >= $automation->daily_limit) {
            throw new Exception("Batas eksekusi harian ({$automation->daily_limit}x) untuk otomatisasi ini sudah tercapai.");
        }

        $idemKey = hash('sha256', $automation->id . ':' . ($windowKey ?: Str::uuid()));
        $existing = AutomationExecution::where('idempotency_key', $idemKey)->first();
        if ($existing) {
            return $existing;
        }

        $execution = AutomationExecution::create([
            'company_id' => $companyId,
            'automation_id' => $automation->id,
            'idempotency_key' => $idemKey,
            'status' => 'queued',
            'current_step' => 0,
            'step_logs' => [['step' => 1, 'name' => 'trigger', 'at' => Carbon::now()->toIso8601String(), 'message' => 'Otomatisasi dipicu.']],
        ]);

        RunAutomationPipelineJob::dispatch($execution->id, $companyId);

        return $execution;
    }

    public function listExecutions(string $companyId, ?string $automationId = null)
    {
        $query = AutomationExecution::where('company_id', $companyId)
            ->with(['automation:id,name,approval_mode', 'contentPost:id,title,status,scheduled_at,published_at'])
            ->orderByDesc('created_at');

        if ($automationId) {
            $query->where('automation_id', $automationId);
        }

        return $query->paginate(20);
    }

    /**
     * Execute the 12-step Autonomous AI Content & Publishing pipeline.
     */
    public function executePipeline(AutomationExecution $execution): AutomationExecution
    {
        $automation = Automation::withoutGlobalScopes()
            ->with(['brand.guidelines', 'agent'])
            ->findOrFail($execution->automation_id);

        if ($automation->status !== 'active') {
            $execution->update([
                'status' => 'cancelled',
                'error_message' => "Automation status is [{$automation->status}].",
                'finished_at' => Carbon::now(),
            ]);
            return $execution;
        }

        $execution->update(['status' => 'running', 'started_at' => Carbon::now()]);

        try {
            // Check budget & monthly post quota
            if ($automation->monthly_credit_budget !== null && $automation->credits_spent_this_month >= $automation->monthly_credit_budget) {
                throw new Exception('Anggaran kredit bulanan otomatisasi telah tercapai.');
            }
            if (!$this->quotaService->hasQuotaAvailable($automation->company_id, 'posts')) {
                throw new Exception('Kuota publikasi bulanan perusahaan sudah penuh.');
            }

            $accounts = SocialAccount::withoutGlobalScopes()
                ->where('company_id', $automation->company_id)
                ->whereIn('id', $automation->target_account_ids ?: [])
                ->where('connection_status', 'connected')
                ->with('platform')
                ->get();

            if ($accounts->isEmpty()) {
                throw new Exception('Tidak ada akun media sosial aktif yang terhubung pada target otomatisasi.');
            }

            $platformCodes = $accounts->map(fn ($a) => strtolower($a->platform?->code ?? ''))->filter()->unique()->values()->all();
            $topic = $this->pickTopic($automation);
            $this->logStep($execution, 2, 'generate_ideas', "Memilih topik: {$topic}");

            // Step 3: Research & historical performance context
            $topPerforming = PostMetric::withoutGlobalScopes()
                ->where('company_id', $automation->company_id)
                ->orderByDesc('engagement_rate')
                ->limit(3)
                ->pluck('platform')
                ->all();
            $this->logStep($execution, 3, 'research_topics', 'Mengumpulkan konteks performa & brand voice.');

            // Step 4 & 5: Generate master content + platform adaptations
            $systemPrompt = $automation->agent
                ? $this->agentService->buildAgentSystemPrompt($automation->agent, $automation->brand)
                : $this->contextBuilder->build($automation->brand, $automation->language, $automation->brand_voice);

            $platformList = implode(', ', $platformCodes);
            $userPrompt = <<<PROMPT
Buat 1 paket konten media sosial otonom untuk topik: "{$topic}".
Format konten: {$this->pickFormat($automation)}.
Target audiens: {$automation->target_audience}.
Target platform: {$platformList}.

Patuhi struktur JSON:
{
  "title": "Judul ringkas konten",
  "master_caption": "Caption utama yang menarik dengan hook dan CTA",
  "master_hashtags": ["#tag1", "#tag2"],
  "variants": [
    {"platform_code": "instagram", "caption": "Caption disesuaikan platform", "hashtags": ["#tag1"]}
  ],
  "strategy_recommendation": "1 saran optimasi untuk konten berikutnya"
}
PROMPT;

            $userId = $automation->brand?->company?->users()->first()?->id
                ?? \App\Modules\Auth\Models\User::first()?->id;

            $aiExec = $this->aiRouter->execute(
                companyId: $automation->company_id,
                userId: (string) $userId,
                featureType: 'autonomous_automation',
                systemInstruction: $systemPrompt,
                userPrompt: $userPrompt,
                requestedModel: $automation->agent?->model_code,
                agent: $automation->agent,
                requireJson: true
            );

            $data = $aiExec['result']->structuredData ?? [];
            $title = (string) ($data['title'] ?? $topic);
            $masterCaption = (string) ($data['master_caption'] ?? $aiExec['result']->rawText);
            $masterHashtags = is_array($data['master_hashtags'] ?? null) ? $data['master_hashtags'] : [];
            $variants = is_array($data['variants'] ?? null) ? $data['variants'] : [];
            $this->logStep($execution, 5, 'generate_and_adapt', "Konten dan varian platform dihasilkan ({$aiExec['model_used']}).");

            // Step 6: Validate platform constraints
            $validatedVariants = [];
            foreach ($platformCodes as $pCode) {
                $match = collect($variants)->firstWhere('platform_code', $pCode);
                $caption = $match['caption'] ?? $masterCaption;
                $hashtags = $match['hashtags'] ?? $masterHashtags;

                if ($pCode === 'x' && mb_strlen($caption) > 250) {
                    $caption = mb_substr($caption, 0, 245) . '...';
                }
                if ($pCode === 'pinterest' && mb_strlen($caption) > 480) {
                    $caption = mb_substr($caption, 0, 475) . '...';
                }

                $adapter = SocialPublisherFactory::make($pCode);
                $valRes = $adapter->validate(new PublishPayloadDTO(
                    postId: $execution->id,
                    caption: $caption,
                    hashtags: $hashtags,
                    mediaUrls: [],
                    mediaType: 'text',
                    specificMetadata: ['title' => $title]
                ));

                $validatedVariants[] = [
                    'platform_code' => $pCode,
                    'caption' => $caption,
                    'hashtags' => $hashtags,
                    'specific_metadata' => ['validation_passed' => $valRes->isValid, 'validation_errors' => $valRes->errors],
                ];
            }
            $this->logStep($execution, 6, 'validate_requirements', 'Validasi aturan tiap platform selesai.');

            // Step 7: Duplicate detection via content fingerprint
            $normalized = preg_replace('/\s+/', ' ', mb_strtolower(trim($masterCaption)));
            $fingerprint = hash('sha256', $normalized);
            $isDuplicate = ContentPost::withoutGlobalScopes()
                ->where('company_id', $automation->company_id)
                ->where('content_fingerprint', $fingerprint)
                ->where('created_at', '>=', Carbon::now()->subDays(30))
                ->exists();

            if ($isDuplicate) {
                $this->logStep($execution, 7, 'duplicate_detected', 'Konten duplikat terdeteksi dalam 30 hari terakhir; eksekusi dilewati.');
                $execution->update([
                    'status' => 'skipped_duplicate',
                    'finished_at' => Carbon::now(),
                ]);
                return $execution;
            }
            $this->logStep($execution, 7, 'deduplicate', 'Lolos pemeriksaan duplikasi konten.');

            // Step 8: Create ContentPost
            $initialStatus = $automation->approval_mode === 'manual_approval' ? 'pending_approval' : 'scheduled';
            $post = $this->contentService->createPost($automation->company_id, (string) $userId, [
                'brand_id' => $automation->brand_id,
                'ai_agent_id' => $automation->ai_agent_id,
                'content_format' => $this->pickFormat($automation),
                'title' => $title,
                'master_caption' => $masterCaption,
                'master_hashtags' => $masterHashtags,
                'status' => $initialStatus,
                'scheduled_at' => Carbon::now()->addMinutes(2)->toIso8601String(),
                'provenance_metadata' => [
                    'source' => 'autonomous_automation',
                    'automation_id' => $automation->id,
                    'execution_id' => $execution->id,
                    'provider' => $aiExec['provider_name'],
                    'model' => $aiExec['model_used'],
                ],
                'variants' => $validatedVariants,
                'change_reason' => "Generated by automation: {$automation->name}",
            ]);

            $execution->update(['content_post_id' => $post->id]);
            $this->logStep($execution, 8, 'create_post', "ContentPost {$post->id} dibuat dengan status [{$initialStatus}].");

            // Step 9-12: Manual Approval Queue vs Autonomous Publish
            if ($automation->approval_mode === 'manual_approval') {
                $this->logStep($execution, 9, 'approval_queue', 'Menunggu persetujuan manusia sebelum publikasi.');
                $finalStatus = 'awaiting_approval';
            } else {
                $this->publishingService->publishNow($automation->company_id, $post->id, $accounts->pluck('id')->all());
                $this->logStep($execution, 9, 'published_dispatch', 'Dikirim ke antrean publikasi masing-masing platform.');
                $finalStatus = 'published';
            }

            $recommendations = array_values(array_filter([
                $data['strategy_recommendation'] ?? null,
                !empty($topPerforming) ? 'Fokuskan lebih banyak konten pada platform berkinerja tinggi: ' . implode(', ', array_unique($topPerforming)) : null,
            ]));

            $this->logStep($execution, 12, 'completed', 'Pipeline otomatisasi selesai.');

            $automation->update([
                'last_run_at' => Carbon::now(),
                'next_run_at' => $this->computeNextRun($automation),
                'credits_spent_this_month' => $automation->credits_spent_this_month + ($aiExec['metering']['credits_used'] ?? 0),
            ]);

            $execution->update([
                'status' => $finalStatus,
                'recommendations' => $recommendations,
                'finished_at' => Carbon::now(),
            ]);

            return $execution->fresh();
        } catch (Exception $e) {
            $this->logStep($execution, (int) $execution->current_step, 'error', $e->getMessage());
            $execution->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'finished_at' => Carbon::now(),
            ]);
            throw $e;
        }
    }

    protected function logStep(AutomationExecution $execution, int $step, string $name, string $message): void
    {
        $logs = $execution->step_logs ?? [];
        $logs[] = [
            'step' => $step,
            'name' => $name,
            'at' => Carbon::now()->toIso8601String(),
            'message' => $message,
        ];
        $execution->update([
            'current_step' => $step,
            'step_logs' => $logs,
        ]);
    }

    protected function pickTopic(Automation $automation): string
    {
        $topics = $automation->topics ?: ['Insight Industri & Tips Praktis'];
        return (string) $topics[array_rand($topics)];
    }

    protected function pickFormat(Automation $automation): string
    {
        $formats = $automation->content_formats ?: ['post'];
        return (string) $formats[array_rand($formats)];
    }

    protected function computeNextRun(Automation $automation): Carbon
    {
        return match ($automation->frequency_type) {
            'hourly' => Carbon::now()->addHour(),
            'weekly' => Carbon::now()->addWeek(),
            default => Carbon::now()->addDay(),
        };
    }
}
