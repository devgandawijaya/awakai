<?php

namespace App\Modules\AI\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAiAgentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:128'],
            'role_type' => ['nullable', 'string', 'in:copywriter,strategist,video_producer,researcher,community_manager,custom'],
            'brand_id' => ['nullable', 'uuid', 'exists:brands,id'],
            'company_ai_provider_id' => ['nullable', 'uuid', 'exists:company_ai_providers,id'],
            'model_code' => ['nullable', 'string', 'max:128'],
            'system_instructions' => ['required', 'string', 'min:10'],
            'prompt_template' => ['nullable', 'string'],
            'language' => ['nullable', 'string', 'max:16'],
            'brand_voice' => ['nullable', 'string', 'max:1000'],
            'responsibilities' => ['nullable', 'array'],
            'responsibilities.*' => ['string', 'max:255'],
            'output_format' => ['nullable', 'string', 'in:structured_json,markdown,plain_text'],
            'temperature' => ['nullable', 'numeric', 'min:0', 'max:2'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
