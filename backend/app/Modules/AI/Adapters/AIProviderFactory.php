<?php

namespace App\Modules\AI\Adapters;

use App\Modules\AI\Contracts\AIProviderInterface;
use App\Modules\AI\Models\AiModel;
use InvalidArgumentException;

class AIProviderFactory
{
    public static function make(?string $modelCode = null): AIProviderInterface
    {
        $code = strtolower(trim($modelCode ?: 'gemini-2.0-flash'));

        if (str_starts_with($code, 'gpt') || str_contains($code, 'openai')) {
            return new OpenAIAdapter();
        }

        if (str_starts_with($code, 'gemini') || str_contains($code, 'google')) {
            return new GeminiAIAdapter();
        }

        // Check database
        $model = AiModel::where('model_code', $code)->with('provider')->first();
        if ($model && $model->provider) {
            return match (strtolower($model->provider->name)) {
                'openai' => new OpenAIAdapter(),
                'gemini' => new GeminiAIAdapter(),
                default => new GeminiAIAdapter(),
            };
        }

        // Default fallback to Gemini
        return new GeminiAIAdapter();
    }
}
