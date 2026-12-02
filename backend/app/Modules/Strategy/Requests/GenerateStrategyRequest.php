<?php

namespace App\Modules\Strategy\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateStrategyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'brand_id' => ['nullable', 'uuid', 'exists:brands,id'],
            'ai_agent_id' => ['nullable', 'uuid', 'exists:ai_agents,id'],
            'title' => ['nullable', 'string', 'max:255'],
            'period_type' => ['required', 'string', 'in:weekly,monthly'],
            'period_start' => ['nullable', 'date'],
            'goals' => ['nullable', 'array'],
            'goals.*' => ['string', 'max:255'],
            'trend_urls' => ['nullable', 'array'],
            'trend_urls.*' => ['url', 'max:1024'],
            'competitor_urls' => ['nullable', 'array'],
            'competitor_urls.*' => ['url', 'max:1024'],
            'language' => ['nullable', 'string', 'max:16'],
            'model' => ['nullable', 'string', 'max:128'],
        ];
    }
}
