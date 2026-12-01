<?php

namespace App\Modules\AI\Adapters;

use App\Modules\AI\Contracts\AIProviderInterface;
use App\Modules\AI\DTOs\AIPromptPayloadDTO;
use App\Modules\AI\DTOs\AITextResultDTO;
use App\Modules\AI\Models\AiProvider;
use App\Modules\Company\Models\Company;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenAIAdapter implements AIProviderInterface
{
    protected string $baseUrl = 'https://api.openai.com/v1';

    public function generateText(AIPromptPayloadDTO $payload): AITextResultDTO
    {
        // Multimodal inlineMedia (audio/video) is handled by Gemini multimodal adapter
        if (!empty($payload->inlineMedia)) {
            return $this->delegateToGemini($payload);
        }

        $isByok = false;
        $apiKey = null;

        // 1. Check if tenant company has custom BYOK key configured
        if (!empty($payload->companyId)) {
            $company = Company::find($payload->companyId);
            if ($company && $company->custom_ai_enabled) {
                $customKey = $company->getCustomApiKey('openai');
                if (!empty($customKey)) {
                    $apiKey = $customKey;
                    $isByok = true;
                }
            }
        }

        // 2. Fallback to active platform master key from database or .env
        if (empty($apiKey)) {
            $provider = AiProvider::where('name', 'openai')->where('is_active', true)->first();
            $dbKey = $provider?->getApiKey();
            if (!empty($dbKey) && !str_contains($dbKey, 'mock') && !str_contains($dbKey, 'demo')) {
                $apiKey = $dbKey;
            } else {
                $apiKey = config('services.openai.api_key', env('OPENAI_API_KEY'));
            }
        }

        $model = $payload->modelCode ?: 'gpt-4o-mini';

        $isTesting = defined('PHPUNIT_COMPOSER_INSTALL') || app()->runningUnitTests() || app()->environment('testing');

        // In test environment, allow Http::fake() to intercept real HTTP calls
        if ($isTesting) {
            $apiKey = $apiKey ?: 'test-openai-key';
        } elseif (empty($apiKey) || str_contains($apiKey, 'mock') || str_contains($apiKey, 'demo')) {
            return $this->delegateToGemini($payload);
        }

        $endpoint = "{$this->baseUrl}/chat/completions";

        $messages = [];
        if (!empty($payload->systemInstruction)) {
            $messages[] = [
                'role' => 'system',
                'content' => $payload->systemInstruction,
            ];
        }

        $messages[] = [
            'role' => 'user',
            'content' => $payload->userPrompt,
        ];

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
            $response = Http::timeout(30)->withHeaders([
                'Authorization' => "Bearer {$apiKey}",
                'Content-Type' => 'application/json',
            ])->post($endpoint, $requestBody);

            if (!$response->successful()) {
                $errorMsg = $response->json('error.message', 'OpenAI API call failed.');
                if ($isByok) {
                    return AITextResultDTO::failure("BYOK OpenAI API Error [{$response->status()}]: {$errorMsg}", $model);
                }
                Log::warning("OpenAI API returned error [{$response->status()}]: {$errorMsg}. Using fallback.");
                return $this->delegateToGemini($payload);
            }

            $data = $response->json();
            $rawText = $data['choices'][0]['message']['content'] ?? '';
            $promptTokens = $data['usage']['prompt_tokens'] ?? (int)(mb_strlen($payload->userPrompt) / 4);
            $completionTokens = $data['usage']['completion_tokens'] ?? (int)(mb_strlen($rawText) / 4);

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
                $structuredData = json_decode(trim($cleaned), true);
            }

            return AITextResultDTO::successful(
                rawText: $rawText,
                structuredData: $structuredData,
                promptTokens: $promptTokens,
                completionTokens: $completionTokens,
                modelUsed: $model,
                rawResponse: $data,
                isByok: $isByok
            );
        } catch (Exception $e) {
            if ($isByok) {
                return AITextResultDTO::failure("BYOK OpenAI API Exception: {$e->getMessage()}", $model);
            }
            Log::warning("OpenAI AI Exception: {$e->getMessage()}. Using fallback.");
            return $this->delegateToGemini($payload);
        }
    }

    protected function delegateToGemini(AIPromptPayloadDTO $payload): AITextResultDTO
    {
        $geminiPayload = new AIPromptPayloadDTO(
            systemInstruction: $payload->systemInstruction,
            userPrompt: $payload->userPrompt,
            modelCode: 'gemini-2.0-flash',
            temperature: $payload->temperature,
            maxTokens: $payload->maxTokens,
            requireJson: $payload->requireJson,
            companyId: $payload->companyId,
            inlineMedia: $payload->inlineMedia
        );

        return (new GeminiAIAdapter())->generateText($geminiPayload);
    }

    public function calculateCost(int $promptTokens, int $completionTokens, string $model): int
    {
        $multiplier = str_contains($model, 'gpt-4o') && !str_contains($model, 'mini') ? 3 : 1;
        $totalTokens = $promptTokens + $completionTokens;

        return max(10, (int)ceil($totalTokens * $multiplier / 10));
    }
}
