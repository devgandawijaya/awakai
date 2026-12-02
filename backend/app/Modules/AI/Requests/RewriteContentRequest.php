<?php

namespace App\Modules\AI\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RewriteContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'brand_id' => ['nullable', 'uuid'],
            'text' => ['required', 'string', 'min:3'],
            'target_tone' => ['nullable', 'string', 'max:128'],
            'target_language' => ['nullable', 'string', 'max:10'],
            'model' => ['nullable', 'string', 'max:64'],
            'agent_id' => ['nullable', 'uuid'],
        ];
    }
}
