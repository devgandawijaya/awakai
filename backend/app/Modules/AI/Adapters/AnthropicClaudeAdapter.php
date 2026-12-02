<?php

namespace App\Modules\AI\Adapters;

use App\Modules\AI\Contracts\AIProviderInterface;
use App\Modules\AI\DTOs\AIPromptPayloadDTO;
use App\Modules\AI\DTOs\AITextResultDTO;
use App\Modules\AI\Models\AiProvider;
use App\Modules\AI\Models\CompanyAiProvider;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AnthropicClaudeAdapter implements AIProviderInterface
{
    protected string $baseUrl = 'https://api.anthropic.com/v1';
    protected string $apiVersion = '2023-06-01';

    public function generateText(AIPromptPayloadDTO $payload): AITextResultDTO
    {
        [$apiKey, $isByok] = $this->resolveApiKey($payload);
        $model = $payload->modelCode ?: 'claude-3-5-sonnet-latest';

        $isTesting = defined('PHPUNIT_COMPOSER_INSTALL') || app()->runningUnitTests() || app()->environment('testing');
        if ($isTesting) {
            $apiKey = $apiKey ?: 'test-anthropic-key';
        } elseif (empty($apiKey) || str_contains($apiKey, 'mock') || str_contains($apiKey, 'demo')) {
            return AITextResultDTO::failure(
                errorMessage: 'API Key Anthropic Claude belum dikonfigurasi. Tambahkan API Key BYOK di menu AI Providers.',
                modelUsed: $model,
                providerName: 'anthropic'
            );
        }

        $userPrompt = $payload->userPrompt;
        if ($payload->requireJson && !str_contains(strtolower($userPrompt), 'json')) {
            $userPrompt .= "\n\nRespond strictly with valid JSON only.";
        }

        $body = [
            'model' => $model,
            'max_tokens' => $payload->maxTokens,
            'temperature' => $payload->temperature,
            'messages' => [
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ];

        if (!empty($payload->systemInstruction)) {
            $body['system'] = $payload->systemInstruction;
        }

        try {
            $response = Http::timeout($payload->timeoutSeconds)
                ->retry(2, 500, fn ($ex) => str_contains($ex->getMessage(), '429') || str_contains($ex->getMessage(), '5'), throw: false)
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => $this->apiVersion,
                    'content-type' => 'application/json',
                ])
                ->post("{$this->baseUrl}/messages", $body);

            if (!$response->successful()) {
                $errorMsg = $response->json('error.message', 'Anthropic Claude API request failed.');
                Log::warning('Anthropic Claude API error', [
                    'status' => $response->status(),
                    'model' => $model,
                    'is_byok' => $isByok,
                ]);
                return AITextResultDTO::failure(
                    errorMessage: "Anthropic API Error [{$response->status()}]: {$errorMsg}",
                    modelUsed: $model,
                    rawResponse: $response->json() ?? [],
                    providerName: 'anthropic'
                );
            }

            $data = $response->json();
            $rawText = $data['content'][0]['text'] ?? '';
            $promptTokens = (int) ($data['usage']['input_tokens'] ?? (int) (mb_strlen($userPrompt) / 4));
            $completionTokens = (int) ($data['usage']['output_tokens'] ?? (int) (mb_strlen($rawText) / 4));

            $structuredData = $payload->requireJson ? $this->parseJson($rawText) : null;

            return AITextResultDTO::successful(
                rawText: $rawText,
                structuredData: $structuredData,
                promptTokens: $promptTokens,
                completionTokens: $completionTokens,
                modelUsed: $model,
                rawResponse: $data,
                isByok: $isByok,
                providerName: 'anthropic'
            );
        } catch (Exception $e) {
            Log::error('Anthropic Claude API exception', ['message' => $e->getMessage(), 'model' => $model]);
            return AITextResultDTO::failure(
                errorMessage: "Anthropic API Exception: {$e->getMessage()}",
                modelUsed: $model,
                providerName: 'anthropic'
            );
        }
    }

    public function testConnection(string $apiKey, ?string $modelCode = null): array
    {
        $model = $modelCode ?: 'claude-3-5-haiku-latest';
        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => $this->apiVersion,
                    'content-type' => 'application/json',
                ])
                ->post("{$this->baseUrl}/messages", [
                    'model' => $model,
                    'max_tokens' => 16,
                    'messages' => [['role' => 'user', 'content' => 'Ping. Reply with OK.']],
                ]);

            if ($response->successful()) {
                return ['connected' => true, 'message' => 'Koneksi ke Anthropic Claude berhasil.', 'model' => $model];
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

    public function calculateCost(int $promptTokens, int $completionTokens, string $model): int
    {
        $multiplier = str_contains($model, 'haiku') ? 1 : 3;
        return max(10, (int) ceil(($promptTokens + $completionTokens) * $multiplier / 10));
    }

    public function estimateUsdCost(int $promptTokens, int $completionTokens, string $model): float
    {
        // Public list approximations per 1M tokens
        $isHaiku = str_contains(strtolower($model), 'haiku');
        $inRate = $isHaiku ? 0.80 : 3.00;
        $outRate = $isHaiku ? 4.00 : 15.00;
        return round((($promptTokens / 1_000_000) * $inRate) + (($completionTokens / 1_000_000) * $outRate), 6);
    }

    protected function resolveApiKey(AIPromptPayloadDTO $payload): array
    {
        if (!empty($payload->explicitApiKey)) {
            return [$payload->explicitApiKey, $payload->explicitIsByok];
        }

        if (!empty($payload->companyId)) {
            $tenantProvider = CompanyAiProvider::withoutGlobalScopes()
                ->where('company_id', $payload->companyId)
                ->where('provider_name', 'anthropic')
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->first();

            if ($tenantProvider && ($key = $tenantProvider->getApiKey())) {
                return [$key, true];
            }
        }

        $provider = AiProvider::where('name', 'anthropic')->where('is_active', true)->first();
        $dbKey = $provider?->getApiKey();
        if (!empty($dbKey) && !str_contains($dbKey, 'mock') && !str_contains($dbKey, 'demo')) {
            return [$dbKey, false];
        }

        return [config('services.anthropic.api_key', env('ANTHROPIC_API_KEY')), false];
    }

    protected function parseJson(string $rawText): ?array
    {
        $cleaned = trim($rawText);
        if (str_starts_with($cleaned, '```json')) {
            $cleaned = preg_replace('/^```json\s*/i', '', $cleaned);
            $cleaned = preg_replace('/\s*```$/i', '', $cleaned);
        } elseif (str_starts_with($cleaned, '```')) {
            $cleaned = preg_replace('/^```\s*/i', '', $cleaned);
            $cleaned = preg_replace('/\s*```$/i', '', $cleaned);
        }
        $decoded = json_decode(trim($cleaned), true);
        return is_array($decoded) ? $decoded : null;
    }
}
