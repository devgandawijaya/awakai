<?php

namespace App\Modules\AI\Adapters;

use App\Modules\AI\Contracts\AIProviderInterface;
use App\Modules\AI\Models\AiModel;

class AIProviderFactory
{
    public static function make(?string $modelOrProvider = null): AIProviderInterface
    {
        $code = strtolower(trim($modelOrProvider ?: 'gemini-2.0-flash'));

        if ($code === 'anthropic' || str_starts_with($code, 'claude')) {
            return new AnthropicClaudeAdapter();
        }

        if ($code === 'openai' || str_starts_with($code, 'gpt') || str_starts_with($code, 'o1') || str_starts_with($code, 'o3') || str_contains($code, 'openai')) {
            return new OpenAIAdapter();
        }

        if ($code === 'gemini' || str_starts_with($code, 'gemini') || str_contains($code, 'google')) {
            return new GeminiAIAdapter();
        }

        $model = AiModel::where('model_code', $code)->with('provider')->first();
        if ($model && $model->provider) {
            return match (strtolower($model->provider->name)) {
                'anthropic' => new AnthropicClaudeAdapter(),
                'openai' => new OpenAIAdapter(),
                'gemini' => new GeminiAIAdapter(),
                default => new GeminiAIAdapter(),
            };
        }

        return new GeminiAIAdapter();
    }
}
