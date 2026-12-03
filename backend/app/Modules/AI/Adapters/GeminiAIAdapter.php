<?php

namespace App\Modules\AI\Adapters;

use App\Modules\AI\Contracts\AIProviderInterface;
use App\Modules\AI\DTOs\AIPromptPayloadDTO;
use App\Modules\AI\DTOs\AITextResultDTO;
use App\Modules\AI\Models\AiProvider;
use App\Modules\AI\Models\CompanyAiProvider;
use App\Modules\Company\Models\Company;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiAIAdapter implements AIProviderInterface
{
    protected string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta';

    public function generateText(AIPromptPayloadDTO $payload): AITextResultDTO
    {
        [$apiKey, $isByok] = $this->resolveApiKey($payload);
        $model = $payload->modelCode ?: 'gemini-2.0-flash';

        $isTesting = defined('PHPUNIT_COMPOSER_INSTALL') || app()->runningUnitTests() || app()->environment('testing');
        if ($isTesting) {
            $apiKey = $apiKey ?: 'test-gemini-key';
        } elseif (empty($apiKey) || str_contains($apiKey, 'mock') || str_contains($apiKey, 'demo')) {
            return AITextResultDTO::failure(
                errorMessage: 'API Key Google Gemini belum dikonfigurasi. Tambahkan API Key BYOK di menu AI Providers atau konfigurasi key platform.',
                modelUsed: $model,
                providerName: 'gemini'
            );
        }

        $endpoint = "{$this->baseUrl}/models/{$model}:generateContent?key={$apiKey}";

        $userParts = [];
        if (!empty($payload->inlineMedia) && isset($payload->inlineMedia['mime_type'], $payload->inlineMedia['data'])) {
            $userParts[] = [
                'inline_data' => [
                    'mime_type' => $payload->inlineMedia['mime_type'],
                    'data' => $payload->inlineMedia['data'],
                ],
            ];
        }
        $userParts[] = ['text' => $payload->userPrompt];

        $requestBody = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $userParts,
                ],
            ],
            'generationConfig' => [
                'temperature' => $payload->temperature,
                'maxOutputTokens' => $payload->maxTokens,
            ],
        ];

        if (!empty($payload->systemInstruction)) {
            $requestBody['systemInstruction'] = [
                'parts' => [['text' => $payload->systemInstruction]],
            ];
        }

        if ($payload->requireJson) {
            $requestBody['generationConfig']['responseMimeType'] = 'application/json';
        }

        try {
            $response = Http::timeout($payload->timeoutSeconds)
                ->retry(2, 500, fn ($ex) => str_contains($ex->getMessage(), '429') || str_contains($ex->getMessage(), '5'), throw: false)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post($endpoint, $requestBody);

            if (!$response->successful()) {
                $errorMsg = $response->json('error.message', 'Gemini API call failed.');
                Log::warning('Gemini AI API returned error', [
                    'status' => $response->status(),
                    'model' => $model,
                    'is_byok' => $isByok,
                ]);
                return AITextResultDTO::failure(
                    errorMessage: "Gemini API Error [{$response->status()}]: {$errorMsg}",
                    modelUsed: $model,
                    rawResponse: $response->json() ?? [],
                    providerName: 'gemini'
                );
            }

            $data = $response->json();
            $rawText = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
            $promptTokens = (int) ($data['usageMetadata']['promptTokenCount'] ?? (int) (mb_strlen($payload->userPrompt) / 4));
            $completionTokens = (int) ($data['usageMetadata']['candidatesTokenCount'] ?? (int) (mb_strlen($rawText) / 4));

            $structuredData = null;
            if ($payload->requireJson && !empty($rawText)) {
                $cleaned = trim($rawText);
                if (str_starts_with($cleaned, '```json')) {
                    $cleaned = preg_replace('/^```json\s*/i', '', $cleaned);
                    $cleaned = preg_replace('/\s*```$/i', '', $cleaned);
                } elseif (str_starts_with($cleaned, '```')) {
                    $cleaned = preg_replace('/^```\s*/i', '', $cleaned);
                    $cleaned = preg_replace('/\s*```$/i', '', $cleaned);
                }
                $decoded = json_decode(trim($cleaned), true);
                $structuredData = is_array($decoded) ? $decoded : null;
            }

            return AITextResultDTO::successful(
                rawText: $rawText,
                structuredData: $structuredData,
                promptTokens: $promptTokens,
                completionTokens: $completionTokens,
                modelUsed: $model,
                rawResponse: $data,
                isByok: $isByok,
                providerName: 'gemini'
            );
        } catch (Exception $e) {
            Log::error('Gemini AI Exception', ['message' => $e->getMessage(), 'model' => $model]);
            return AITextResultDTO::failure(
                errorMessage: "Gemini API Exception: {$e->getMessage()}",
                modelUsed: $model,
                providerName: 'gemini'
            );
        }
    }

    public function testConnection(string $apiKey, ?string $modelCode = null): array
    {
        $model = $modelCode ?: 'gemini-2.0-flash';
        try {
            $response = Http::timeout(15)->get("{$this->baseUrl}/models?key={$apiKey}");
            if ($response->successful()) {
                return ['connected' => true, 'message' => 'Koneksi ke Google Gemini berhasil.', 'model' => $model];
            }

            return [
                'connected' => false,
                'message' => $response->json('error.message', "HTTP {$response->status()}"),
                'model' => $model,
            ];
        } catch (Exception $e) {
            return ['connected' => false, 'message' => $e->getMessage(), 'model' => $model];
        }
    }

    protected function resolveApiKey(AIPromptPayloadDTO $payload): array
    {
        if (!empty($payload->explicitApiKey)) {
            return [$payload->explicitApiKey, $payload->explicitIsByok];
        }

        if (!empty($payload->companyId)) {
            $tenantProvider = CompanyAiProvider::withoutGlobalScopes()
                ->where('company_id', $payload->companyId)
                ->where('provider_name', 'gemini')
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->first();

            if ($tenantProvider && ($key = $tenantProvider->getApiKey())) {
                return [$key, true];
            }

            $company = Company::find($payload->companyId);
            if ($company && $company->custom_ai_enabled) {
                $customKey = $company->getCustomApiKey('gemini');
                if (!empty($customKey)) {
                    return [$customKey, true];
                }
            }
        }

        $provider = AiProvider::where('name', 'gemini')->where('is_active', true)->first();
        $dbKey = $provider?->getApiKey();
        if (!empty($dbKey) && !str_contains($dbKey, 'mock') && !str_contains($dbKey, 'demo')) {
            return [$dbKey, false];
        }

        return [config('services.gemini.api_key', env('GEMINI_API_KEY')), false];
    }

    /**
     * Generate raster image via Google Gemini Imagen API.
     */
    public function generateImage(string $prompt, string $aspectRatio = '1:1', ?string $companyId = null): array
    {
        [$apiKey, $isByok] = $this->resolveApiKey(new AIPromptPayloadDTO(
            systemInstruction: '',
            userPrompt: $prompt,
            modelCode: 'imagen-3.0-generate-002',
            companyId: $companyId
        ));

        $isTesting = defined('PHPUNIT_COMPOSER_INSTALL') || app()->runningUnitTests() || app()->environment('testing');
        if ($isTesting) {
            $apiKey = $apiKey ?: 'test-gemini-key';
        } elseif (empty($apiKey) || str_contains($apiKey, 'mock') || str_contains($apiKey, 'demo')) {
            return ['success' => false, 'error' => 'API Key Google Gemini belum dikonfigurasi untuk membuat gambar AI.'];
        }

        $ratio = in_array($aspectRatio, ['1:1', '3:4', '4:3', '9:16', '16:9'], true) ? $aspectRatio : '1:1';
        $endpoint = "{$this->baseUrl}/models/imagen-3.0-generate-002:predict?key={$apiKey}";

        try {
            $response = Http::timeout(90)->post($endpoint, [
                'instances' => [['prompt' => $prompt]],
                'parameters' => [
                    'sampleCount' => 1,
                    'aspectRatio' => $ratio,
                ],
            ]);

            if (!$response->successful()) {
                return ['success' => false, 'error' => $response->json('error.message', 'Gemini Imagen API call failed.')];
            }

            $pred = $response->json('predictions.0') ?? [];
            $b64 = $pred['bytesBase64Encoded'] ?? null;
            if (empty($b64)) {
                return ['success' => false, 'error' => 'Gemini Imagen tidak mengembalikan data gambar.'];
            }

            return [
                'success' => true,
                'mime_type' => $pred['mimeType'] ?? 'image/png',
                'binary' => base64_decode($b64),
                'revised_prompt' => $prompt,
                'provider_name' => 'gemini',
                'model_used' => 'imagen-3.0-generate-002',
                'is_byok' => $isByok,
            ];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function calculateCost(int $promptTokens, int $completionTokens, string $model): int
    {
        $multiplier = str_contains($model, 'pro') ? 2 : 1;
        $totalTokens = $promptTokens + $completionTokens;

        return max(10, (int) ceil($totalTokens * $multiplier / 10));
    }

    public function estimateUsdCost(int $promptTokens, int $completionTokens, string $model): float
    {
        $isPro = str_contains(strtolower($model), 'pro');
        $inRate = $isPro ? 1.25 : 0.10;
        $outRate = $isPro ? 5.00 : 0.40;
        return round((($promptTokens / 1_000_000) * $inRate) + (($completionTokens / 1_000_000) * $outRate), 6);
    }
}
