<?php

namespace App\Modules\AI\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAiProviderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'provider_name' => ['required', 'string', 'in:openai,gemini,anthropic'],
            'label' => ['required', 'string', 'max:128'],
            'api_key' => ['required', 'string', 'min:8', 'max:512'],
            'default_model_code' => ['nullable', 'string', 'max:128'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
            'fallback_provider_id' => ['nullable', 'uuid', 'exists:company_ai_providers,id'],
            'settings' => ['nullable', 'array'],
            'settings.timeout_seconds' => ['nullable', 'integer', 'min:5', 'max:120'],
            'settings.credit_quota' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }
}
