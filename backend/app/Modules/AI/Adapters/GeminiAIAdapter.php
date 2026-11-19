<?php

namespace App\Modules\AI\Adapters;

use App\Modules\AI\Contracts\AIProviderInterface;
use App\Modules\AI\DTOs\AIPromptPayloadDTO;
use App\Modules\AI\DTOs\AITextResultDTO;
use App\Modules\AI\Models\AiProvider;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiAIAdapter implements AIProviderInterface
{
    protected string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta';

    public function generateText(AIPromptPayloadDTO $payload): AITextResultDTO
    {
        $provider = AiProvider::where('name', 'gemini')->first();
        $apiKey = $provider?->getApiKey() ?? config('services.gemini.api_key', env('GEMINI_API_KEY', 'mock_gemini_key'));

        $model = $payload->modelCode ?: 'gemini-2.0-flash';
        $endpoint = "{$this->baseUrl}/models/{$model}:generateContent?key={$apiKey}";

        $requestBody = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $payload->userPrompt],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => $payload->temperature,
                'maxOutputTokens' => $payload->maxTokens,
            ],
        ];

        if (!empty($payload->systemInstruction)) {
            $requestBody['systemInstruction'] = [
                'parts' => [
                    ['text' => $payload->systemInstruction],
                ],
            ];
        }

        if ($payload->requireJson) {
            $requestBody['generationConfig']['responseMimeType'] = 'application/json';
        }

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
            ])->post($endpoint, $requestBody);

            if (!$response->successful()) {
                $errorMsg = $response->json('error.message', 'Gemini API call failed.');
                Log::error("Gemini AI API Error [{$response->status()}]: {$errorMsg}");
                return AITextResultDTO::failure($errorMsg, $model, $response->json() ?? []);
            }

            $data = $response->json();
            $rawText = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
            $promptTokens = $data['usageMetadata']['promptTokenCount'] ?? (int)(mb_strlen($payload->userPrompt) / 4);
            $completionTokens = $data['usageMetadata']['candidatesTokenCount'] ?? (int)(mb_strlen($rawText) / 4);

            $structuredData = null;
            if ($payload->requireJson && !empty($rawText)) {
                $cleaned = trim($rawText);
                // Strip ```json markdown wrappers if model emitted them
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
                rawResponse: $data
            );
        } catch (Exception $e) {
            Log::error("Gemini AI Exception: {$e->getMessage()}");
            return AITextResultDTO::failure($e->getMessage(), $model);
        }
    }

    public function calculateCost(int $promptTokens, int $completionTokens, string $model): int
    {
        // 1 token = 1 credit on base models, pro models have a multiplier
        $multiplier = str_contains($model, 'pro') ? 2 : 1;
        $totalTokens = $promptTokens + $completionTokens;

        return max(10, (int)ceil($totalTokens * $multiplier / 10)); // normalized credits
    }
}
