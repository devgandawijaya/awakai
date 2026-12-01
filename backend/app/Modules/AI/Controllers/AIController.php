<?php

namespace App\Modules\AI\Controllers;

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\AI\Models\AiModel;
use App\Modules\AI\Requests\GenerateCaptionRequest;
use App\Modules\AI\Requests\GenerateHashtagsRequest;
use App\Modules\AI\Requests\GenerateIdeasRequest;
use App\Modules\AI\Requests\GenerateScriptRequest;
use App\Modules\AI\Requests\RepurposeContentRequest;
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
        $models = AiModel::where('is_active', true)
            ->whereHas('provider', fn ($q) => $q->where('is_active', true))
            ->with('provider')
            ->get();
        return ApiResponse::success($models, 'Active AI models retrieved successfully.');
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
    public function generateRewrite(Request $request): JsonResponse
    {
        $request->validate([
            'brand_id' => ['nullable', 'uuid'],
            'text' => ['required', 'string'],
            'target_tone' => ['nullable', 'string', 'max:128'],
            'target_language' => ['nullable', 'string', 'max:10'],
            'model' => ['nullable', 'string', 'max:64'],
        ]);

        $companyId = app('current_company_id');
        $userId = auth()->id();

        try {
            $result = $this->aiService->generateRewrite($companyId, $userId, $request->only([
                'brand_id', 'text', 'target_tone', 'target_language', 'model'
            ]));
            return ApiResponse::success($result, 'Content rewritten successfully.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Generate visual image and thumbnail creative prompts.
     * POST /api/v1/ai/generate/image-prompt
     */
    public function generateImagePrompt(Request $request): JsonResponse
    {
        $request->validate([
            'brand_id' => ['nullable', 'uuid'],
            'topic' => ['required', 'string'],
            'platform' => ['nullable', 'string', 'max:32'],
            'visual_style' => ['nullable', 'string', 'max:128'],
            'aspect_ratio' => ['nullable', 'string', 'max:16'],
            'model' => ['nullable', 'string', 'max:64'],
        ]);

        $companyId = app('current_company_id');
        $userId = auth()->id();

        try {
            $result = $this->aiService->generateImagePrompt($companyId, $userId, $request->only([
                'brand_id', 'topic', 'platform', 'visual_style', 'aspect_ratio', 'model'
            ]));
            return ApiResponse::success($result, 'AI Image Prompts generated successfully.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Generate structured content from web URL.
     * POST /api/v1/ai/generate/from-url
     */
    public function generateFromUrl(Request $request): JsonResponse
    {
        $request->validate([
            'brand_id' => ['required', 'uuid'],
            'url' => ['required', 'url'],
            'model' => ['nullable', 'string', 'max:64'],
            'language' => ['nullable', 'string', 'max:10'],
        ]);

        $companyId = app('current_company_id');
        $userId = auth()->id();

        try {
            $result = $this->aiService->generateFromUrl($companyId, $userId, $request->only([
                'brand_id', 'url', 'model', 'language'
            ]));
            return ApiResponse::success($result, 'Konten berhasil digenerate dari tautan URL.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }

    /**
     * Generate structured content from uploaded local video.
     * POST /api/v1/ai/generate/from-video
     */
    public function generateFromVideo(Request $request): JsonResponse
    {
        $request->validate([
            'brand_id' => ['required', 'uuid'],
            'video' => ['required', 'file', 'mimes:mp4,mov,webm,avi,mkv', 'max:102400'], // max 100MB
            'model' => ['nullable', 'string', 'max:64'],
            'language' => ['nullable', 'string', 'max:10'],
        ]);

        $companyId = app('current_company_id');
        $userId = auth()->id();

        try {
            $result = $this->aiService->generateFromVideo(
                $companyId,
                $userId,
                $request->only(['brand_id', 'model', 'language']),
                $request->file('video')
            );
            return ApiResponse::success($result, 'Konten video berhasil dianalisis dan diracik.');
        } catch (Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }
}
