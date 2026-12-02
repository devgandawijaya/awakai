<?php

namespace App\Modules\Automation\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAutomationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'brand_id' => ['required', 'uuid', 'exists:brands,id'],
            'ai_agent_id' => ['nullable', 'uuid', 'exists:ai_agents,id'],
            'company_ai_provider_id' => ['nullable', 'uuid', 'exists:company_ai_providers,id'],
            'name' => ['required', 'string', 'max:160'],
            'approval_mode' => ['required', 'string', 'in:manual_approval,fully_autonomous'],
            'categories' => ['nullable', 'array'],
            'topics' => ['required', 'array', 'min:1'],
            'topics.*' => ['string', 'max:255'],
            'target_account_ids' => ['required', 'array', 'min:1'],
            'target_account_ids.*' => ['uuid'],
            'content_formats' => ['nullable', 'array'],
            'language' => ['nullable', 'string', 'max:16'],
            'target_audience' => ['nullable', 'string', 'max:500'],
            'brand_voice' => ['nullable', 'string', 'max:500'],
            'frequency_type' => ['nullable', 'string', 'in:hourly,daily,weekly'],
            'daily_limit' => ['nullable', 'integer', 'min:1', 'max:24'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'preferred_times' => ['nullable', 'array'],
            'monthly_credit_budget' => ['nullable', 'integer', 'min:10'],
        ];
    }
}
