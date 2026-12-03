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

class OpenAIAdapter implements AIProviderInterface
{
    protected string $baseUrl = 'https://api.openai.com/v1';

    public function generateText(AIPromptPayloadDTO $payload): AITextResultDTO
    {
        if (!empty($payload->inlineMedia)) {
            return AITextResultDTO::failure(
                errorMessage: 'OpenAI text adapter does not accept raw inline audio/video bytes; route multimodal payloads to Gemini or configure an explicit multimodal provider.',
                modelUsed: $payload->modelCode,
                providerName: 'openai'
            );
        }

        [$apiKey, $isByok] = $this->resolveApiKey($payload);
        $model = $payload->modelCode ?: 'gpt-4o-mini';

        $isTesting = defined('PHPUNIT_COMPOSER_INSTALL') || app()->runningUnitTests() || app()->environment('testing');
        if ($isTesting) {
            $apiKey = $apiKey ?: 'test-openai-key';
        } elseif (empty($apiKey) || str_contains($apiKey, 'mock') || str_contains($apiKey, 'demo')) {
            return AITextResultDTO::failure(
                errorMessage: 'API Key OpenAI belum dikonfigurasi. Tambahkan API Key BYOK di menu AI Providers atau konfigurasi key platform.',
                modelUsed: $model,
                providerName: 'openai'
            );
        }

        $messages = [];
        if (!empty($payload->systemInstruction)) {
            $messages[] = ['role' => 'system', 'content' => $payload->systemInstruction];
        }
        $messages[] = ['role' => 'user', 'content' => $payload->userPrompt];

        $requestBody = [
            'model' => $model,
            'messages' => $messages,
            'temperature' => $payload->temperature,
            'max_tokens' => $payload->maxTokens,
        ];

        if ($payload->requireJson) {
            $requestBody['response_format'] = ['type' => 'json_object'];
        }

        try {
            $response = Http::timeout($payload->timeoutSeconds)
                ->retry(2, 500, fn ($ex) => str_contains($ex->getMessage(), '429') || str_contains($ex->getMessage(), '5'), throw: false)
                ->withHeaders([
                    'Authorization' => "Bearer {$apiKey}",
                    'Content-Type' => 'application/json',
                ])
                ->post("{$this->baseUrl}/chat/completions", $requestBody);

            if (!$response->successful()) {
                $errorMsg = $response->json('error.message', 'OpenAI API call failed.');
                Log::warning('OpenAI API returned error', [
                    'status' => $response->status(),
                    'model' => $model,
                    'is_byok' => $isByok,
                ]);
                return AITextResultDTO::failure(
                    errorMessage: "OpenAI API Error [{$response->status()}]: {$errorMsg}",
                    modelUsed: $model,
                    rawResponse: $response->json() ?? [],
                    providerName: 'openai'
                );
            }

            $data = $response->json();
            $rawText = $data['choices'][0]['message']['content'] ?? '';
            $promptTokens = (int) ($data['usage']['prompt_tokens'] ?? (int) (mb_strlen($payload->userPrompt) / 4));
            $completionTokens = (int) ($data['usage']['completion_tokens'] ?? (int) (mb_strlen($rawText) / 4));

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
                providerName: 'openai'
            );
        } catch (Exception $e) {
            Log::error('OpenAI API Exception', ['message' => $e->getMessage(), 'model' => $model]);
            return AITextResultDTO::failure(
                errorMessage: "OpenAI API Exception: {$e->getMessage()}",
                modelUsed: $model,
                providerName: 'openai'
            );
        }
    }

    public function testConnection(string $apiKey, ?string $modelCode = null): array
    {
        $model = $modelCode ?: 'gpt-4o-mini';
        try {
            $response = Http::timeout(15)
                ->withHeaders(['Authorization' => "Bearer {$apiKey}"])
                ->get("{$this->baseUrl}/models");

            if ($response->successful()) {
                return ['connected' => true, 'message' => 'Koneksi ke OpenAI berhasil.', 'model' => $model];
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
                ->where('provider_name', 'openai')
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->first();

            if ($tenantProvider && ($key = $tenantProvider->getApiKey())) {
                return [$key, true];
            }

            $company = Company::find($payload->companyId);
            if ($company && $company->custom_ai_enabled) {
                $customKey = $company->getCustomApiKey('openai');
                if (!empty($customKey)) {
                    return [$customKey, true];
                }
            }
        }

        $provider = AiProvider::where('name', 'openai')->where('is_active', true)->first();
        $dbKey = $provider?->getApiKey();
        if (!empty($dbKey) && !str_contains($dbKey, 'mock') && !str_contains($dbKey, 'demo')) {
            return [$dbKey, false];
        }

        return [config('services.openai.api_key', env('OPENAI_API_KEY')), false];
    }

    /**
     * Transcribe audio via OpenAI Whisper API (verbose_json for subtitle timestamps).
     */
    public function transcribeAudio(string $audioFilePath, ?string $companyId = null, ?string $language = null): array
    {
        if (!file_exists($audioFilePath)) {
            return ['success' => false, 'error' => 'Audio file not found for transcription.'];
        }

        [$apiKey] = $this->resolveApiKey(new AIPromptPayloadDTO(
            systemInstruction: '',
            userPrompt: '',
            modelCode: 'whisper-1',
            companyId: $companyId
        ));

        $isTesting = defined('PHPUNIT_COMPOSER_INSTALL') || app()->runningUnitTests() || app()->environment('testing');
        if ($isTesting) {
            $apiKey = $apiKey ?: 'test-openai-key';
        } elseif (empty($apiKey) || str_contains($apiKey, 'mock') || str_contains($apiKey, 'demo')) {
            return ['success' => false, 'error' => 'OpenAI API key belum dikonfigurasi untuk transkripsi audio Whisper.'];
        }

        try {
            $multipart = [
                'model' => 'whisper-1',
                'response_format' => 'verbose_json',
            ];
            if (!empty($language)) {
                $multipart['language'] = $language;
            }

            $response = Http::timeout(120)
                ->withToken($apiKey)
                ->attach('file', file_get_contents($audioFilePath), basename($audioFilePath))
                ->post("{$this->baseUrl}/audio/transcriptions", $multipart);

            if (!$response->successful()) {
                return ['success' => false, 'error' => $response->json('error.message', 'Whisper transcription failed.')];
            }

            $data = $response->json();
            $segments = collect($data['segments'] ?? [])->map(fn ($seg) => [
                'start' => round((float) ($seg['start'] ?? 0), 2),
                'end' => round((float) ($seg['end'] ?? 0), 2),
                'text' => trim((string) ($seg['text'] ?? '')),
            ])->filter(fn ($s) => $s['text'] !== '')->values()->all();

            return [
                'success' => true,
                'text' => (string) ($data['text'] ?? ''),
                'segments' => $segments,
            ];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Generate raster image via OpenAI DALL-E 3 API.
     */
    public function generateImage(string $prompt, string $aspectRatio = '1:1', ?string $companyId = null): array
    {
        [$apiKey, $isByok] = $this->resolveApiKey(new AIPromptPayloadDTO(
            systemInstruction: '',
            userPrompt: $prompt,
            modelCode: 'dall-e-3',
            companyId: $companyId
        ));

        $isTesting = defined('PHPUNIT_COMPOSER_INSTALL') || app()->runningUnitTests() || app()->environment('testing');
        if ($isTesting) {
            $apiKey = $apiKey ?: 'test-openai-key';
        } elseif (empty($apiKey) || str_contains($apiKey, 'mock') || str_contains($apiKey, 'demo')) {
            return ['success' => false, 'error' => 'API Key OpenAI belum dikonfigurasi untuk membuat gambar AI.'];
        }

        $size = match ($aspectRatio) {
            '16:9', 'landscape' => '1792x1024',
            '9:16', 'portrait' => '1024x1792',
            default => '1024x1024',
        };

        try {
            $response = Http::timeout(90)
                ->withToken($apiKey)
                ->post("{$this->baseUrl}/images/generations", [
                    'model' => 'dall-e-3',
                    'prompt' => $prompt,
                    'n' => 1,
                    'size' => $size,
                    'response_format' => 'b64_json',
                ]);

            if (!$response->successful()) {
                return ['success' => false, 'error' => $response->json('error.message', 'OpenAI image generation failed.')];
            }

            $item = $response->json('data.0') ?? [];
            $b64 = $item['b64_json'] ?? null;
            if (empty($b64)) {
                return ['success' => false, 'error' => 'OpenAI tidak mengembalikan data gambar.'];
            }

            return [
                'success' => true,
                'mime_type' => 'image/png',
                'binary' => base64_decode($b64),
                'revised_prompt' => $item['revised_prompt'] ?? $prompt,
                'provider_name' => 'openai',
                'model_used' => 'dall-e-3',
                'is_byok' => $isByok,
            ];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function calculateCost(int $promptTokens, int $completionTokens, string $model): int
    {
        $multiplier = str_contains($model, 'gpt-4o') && !str_contains($model, 'mini') ? 3 : 1;
        $totalTokens = $promptTokens + $completionTokens;

        return max(10, (int) ceil($totalTokens * $multiplier / 10));
    }

    public function estimateUsdCost(int $promptTokens, int $completionTokens, string $model): float
    {
        $isMini = str_contains(strtolower($model), 'mini');
        $inRate = $isMini ? 0.15 : 2.50;
        $outRate = $isMini ? 0.60 : 10.00;
        return round((($promptTokens / 1_000_000) * $inRate) + (($completionTokens / 1_000_000) * $outRate), 6);
    }
}
