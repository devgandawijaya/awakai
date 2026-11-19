<?php

namespace App\Modules\Brand\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BrandRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'logo_url' => ['nullable', 'string', 'max:1024'],
            'brand_colors' => ['nullable', 'array'],
            'brand_voice' => ['nullable', 'string'],
            'default_hashtags' => ['nullable', 'array'],
            'guidelines' => ['nullable', 'array'],
            'guidelines.tone_of_voice' => ['nullable', 'string'],
            'guidelines.target_audience' => ['nullable', 'string'],
            'guidelines.writing_rules' => ['nullable', 'string'],
            'guidelines.prohibited_words' => ['nullable', 'array'],
        ];
    }
}
