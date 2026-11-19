<?php

namespace App\Modules\AI\Adapters;

use App\Modules\AI\Contracts\AIProviderInterface;
use App\Modules\AI\DTOs\AIPromptPayloadDTO;
use App\Modules\AI\DTOs\AITextResultDTO;
use App\Modules\AI\Models\AiProvider;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenAIAdapter implements AIProviderInterface
{
    protected string $baseUrl = 'https://api.openai.com/v1';

    public function generateText(AIPromptPayloadDTO $payload): AITextResultDTO
    {
        $provider = AiProvider::where('name', 'openai')->first();
        $apiKey = $provider?->getApiKey() ?? config('services.openai.api_key', env('OPENAI_API_KEY', 'mock_openai_key'));

        $model = $payload->modelCode ?: 'gpt-4o-mini';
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
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$apiKey}",
                'Content-Type' => 'application/json',
            ])->post($endpoint, $requestBody);

            if (!$response->successful()) {
                $errorMsg = $response->json('error.message', 'OpenAI API call failed.');
                Log::error("OpenAI API Error [{$response->status()}]: {$errorMsg}");
                return AITextResultDTO::failure($errorMsg, $model, $response->json() ?? []);
            }

            $data = $response->json();
            $rawText = $data['choices'][0]['message']['content'] ?? '';
            $promptTokens = $data['usage']['prompt_tokens'] ?? 0;
            $completionTokens = $data['usage']['completion_tokens'] ?? 0;

            $structuredData = null;
            if ($payload->requireJson && !empty($rawText)) {
                $structuredData = json_decode(trim($rawText), true);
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
            Log::error("OpenAI Exception: {$e->getMessage()}");
            return AITextResultDTO::failure($e->getMessage(), $model);
        }
    }

    public function calculateCost(int $promptTokens, int $completionTokens, string $model): int
    {
        $multiplier = str_contains($model, 'gpt-4o') && !str_contains($model, 'mini') ? 3 : 1;
        $totalTokens = $promptTokens + $completionTokens;

        return max(10, (int)ceil($totalTokens * $multiplier / 10));
    }
}
