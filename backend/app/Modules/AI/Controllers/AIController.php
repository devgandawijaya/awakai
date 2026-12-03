<?php

namespace App\Modules\AI\Controllers;

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\AI\Models\AiModel;
use App\Modules\AI\Requests\GenerateCaptionRequest;
use App\Modules\AI\Requests\GenerateFromUrlRequest;
use App\Modules\AI\Requests\GenerateFromVideoRequest;
use App\Modules\AI\Requests\GenerateHashtagsRequest;
use App\Modules\AI\Requests\GenerateIdeasRequest;
use App\Modules\AI\Requests\GenerateImagePromptRequest;
use App\Modules\AI\Requests\GenerateScriptRequest;
use App\Modules\AI\Requests\RepurposeContentRequest;
use App\Modules\AI\Requests\RewriteContentRequest;
use App\Modules\AI\Services\AICreditMeteringService;
use App\Modules\AI\Services\AIGenerationService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AIController extends Controller
{
    public function __construct(
        protected AIGenerationService $aiService,
        protected AICreditMeteringService $meteringService
    ) {}

    /**
     * Generate structured social media captions.
     * POST /api/v1/ai/generate/caption
     */
    public function generateCaption(GenerateCaptionRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $userId = auth()->id();

        try {
            $result = $this->aiService->generateCaption($companyId, $userId, $request->validated());
            return ApiResponse::success($result, 'AI Captions generated successfully.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Generate strategic hashtags.
     * POST /api/v1/ai/generate/hashtags
     */
    public function generateHashtags(GenerateHashtagsRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $userId = auth()->id();

        try {
            $result = $this->aiService->generateHashtags($companyId, $userId, $request->validated());
            return ApiResponse::success($result, 'AI Hashtags generated successfully.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Generate creative content ideas.
     * POST /api/v1/ai/generate/ideas
     */
    public function generateIdeas(GenerateIdeasRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $userId = auth()->id();

        try {
            $result = $this->aiService->generateIdeas($companyId, $userId, $request->validated());
            return ApiResponse::success($result, 'AI Content Ideas generated successfully.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Generate high-retention video script.
     * POST /api/v1/ai/generate/script
     */
    public function generateScript(GenerateScriptRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $userId = auth()->id();

        try {
            $result = $this->aiService->generateScript($companyId, $userId, $request->validated());
            return ApiResponse::success($result, 'AI Video Script generated successfully.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Repurpose long-form content to multi-platform posts.
     * POST /api/v1/ai/generate/repurpose
     */
    public function repurpose(RepurposeContentRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $userId = auth()->id();

        try {
            $result = $this->aiService->repurposeContent($companyId, $userId, $request->validated());
            return ApiResponse::success($result, 'Content repurposed across platforms successfully.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * List supported active AI models.
     * GET /api/v1/ai/models
     */
    public function models(): JsonResponse
    {
        $companyId = app()->bound('current_company_id') ? app('current_company_id') : null;
        $models = AiModel::where('is_active', true)
            ->whereHas('provider', fn ($q) => $q->where('is_active', true))
            ->with('provider')
            ->get();

        $meta = [];
        if ($companyId) {
            $creditSummary = $this->meteringService->getBalance($companyId);
            $activeProviderNames = \App\Modules\AI\Models\CompanyAiProvider::where('company_id', $companyId)
                ->where('is_active', true)
                ->pluck('provider_name')
                ->unique()
                ->values()
                ->all();

            $defaultModel = $creditSummary['active_provider']['default_model_code'] ?? null;
            if (!empty($activeProviderNames)) {
                $models = $models->sortByDesc(function ($m) use ($activeProviderNames, $defaultModel) {
                    if ($defaultModel && $m->model_code === $defaultModel) {
                        return 2;
                    }
                    return in_array(strtolower($m->provider?->name ?? ''), $activeProviderNames, true) ? 1 : 0;
                })->values();
            }

            $meta = [
                'has_byok' => $creditSummary['mode'] === 'byok',
                'company_default_model' => $defaultModel,
                'active_providers' => $activeProviderNames,
            ];
        }

        return ApiResponse::success($models, 'Active AI models retrieved successfully.', 200, $meta);
    }

    /**
     * Get tenant's current AI Credit balance and usage.
     * GET /api/v1/ai/credits
     */
    public function credits(): JsonResponse
    {
        $companyId = app('current_company_id');
        $balance = $this->meteringService->getBalance($companyId);

        return ApiResponse::success($balance, 'AI Credit balance retrieved successfully.');
    }

    /**
     * Rewrite content, adjust tone, or translate.
     * POST /api/v1/ai/generate/rewrite
     */
    public function generateRewrite(RewriteContentRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $userId = auth()->id();

        try {
            $result = $this->aiService->generateRewrite($companyId, $userId, $request->validated());
            return ApiResponse::success($result, 'Content rewritten successfully.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Generate visual image and thumbnail creative prompts.
     * POST /api/v1/ai/generate/image-prompt
     */
    public function generateImagePrompt(GenerateImagePromptRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $userId = auth()->id();

        try {
            $result = $this->aiService->generateImagePrompt($companyId, $userId, $request->validated());
            return ApiResponse::success($result, 'AI Image Prompts generated successfully.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Generate actual raster AI image via DALL-E 3 / Gemini Imagen.
     * POST /api/v1/ai/generate/image
     */
    public function generateImage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'prompt' => ['required', 'string', 'max:2000'],
            'aspect_ratio' => ['nullable', 'string', 'in:1:1,16:9,9:16,4:3,3:4'],
            'provider' => ['nullable', 'string', 'in:openai,gemini'],
            'save_to_media_library' => ['nullable', 'boolean'],
        ]);

        $companyId = app('current_company_id');
        $userId = auth()->id();

        try {
            $result = $this->aiService->generateImage($companyId, $userId, $validated);
            return ApiResponse::success($result, 'Gambar AI berhasil dibuat.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Generate structured content from web URL.
     * POST /api/v1/ai/generate/from-url
     */
    public function generateFromUrl(GenerateFromUrlRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $userId = auth()->id();

        try {
            $result = $this->aiService->generateFromUrl($companyId, $userId, $request->validated());
            return ApiResponse::success($result, 'Konten berhasil digenerate dari tautan URL.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Dispatch asynchronous video content analysis job onto Horizon queue.
     * POST /api/v1/ai/generate/from-video
     */
    public function generateFromVideo(GenerateFromVideoRequest $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $userId = auth()->id();

        try {
            $job = $this->aiService->dispatchVideoAnalysisJob(
                $companyId,
                $userId,
                $request->validated(),
                $request->file('video')
            );
            return ApiResponse::success($job, 'Video masuk antrean analisis asinkron AI Studio.', 202);
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Poll status and result of asynchronous AI Studio video analysis job.
     * GET /api/v1/ai/video-jobs/{jobId}
     */
    public function videoJobStatus(string $jobId): JsonResponse
    {
        $companyId = app('current_company_id');
        $status = $this->aiService->getVideoAnalysisStatus($companyId, $jobId);

        if (!$status) {
            return ApiResponse::notFound('Job analisis video tidak ditemukan atau sudah kedaluwarsa.');
        }

        return ApiResponse::success($status, 'Status analisis video AI berhasil dimuat.');
    }
}
