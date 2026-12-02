<?php

namespace App\Modules\AI\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateImagePromptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'brand_id' => ['nullable', 'uuid'],
            'topic' => ['required', 'string', 'min:3', 'max:1000'],
            'platform' => ['nullable', 'string', 'max:32'],
            'visual_style' => ['nullable', 'string', 'max:128'],
            'aspect_ratio' => ['nullable', 'string', 'max:16'],
            'model' => ['nullable', 'string', 'max:64'],
            'agent_id' => ['nullable', 'uuid'],
        ];
    }
}
