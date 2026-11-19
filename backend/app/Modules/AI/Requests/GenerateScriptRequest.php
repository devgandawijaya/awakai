<?php

namespace App\Modules\AI\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateScriptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'brand_id' => 'required|uuid|exists:brands,id',
            'core_message' => 'required|string|min:3|max:1000',
            'target_duration_seconds' => 'nullable|integer|in:15,30,60,90,120',
            'platform' => 'nullable|string|in:tiktok,instagram,youtube',
            'language' => 'nullable|string|max:10',
            'model' => 'nullable|string|max:64',
        ];
    }
}
