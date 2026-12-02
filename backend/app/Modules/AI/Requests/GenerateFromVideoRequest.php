<?php

namespace App\Modules\AI\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateFromVideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'brand_id' => ['required', 'uuid'],
            'video' => ['required', 'file', 'mimes:mp4,mov,webm,avi,mkv', 'max:102400'],
            'model' => ['nullable', 'string', 'max:64'],
            'language' => ['nullable', 'string', 'max:10'],
            'agent_id' => ['nullable', 'uuid'],
        ];
    }
}
