<?php

namespace App\Modules\AI\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateCaptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'brand_id' => 'required|uuid|exists:brands,id',
            'topic' => 'required|string|min:3|max:1000',
            'tone' => 'nullable|string|max:255',
            'platform' => 'nullable|string|in:instagram,facebook,tiktok,youtube,linkedin,telegram,x,pinterest',
            'language' => 'nullable|string|max:10',
            'model' => 'nullable|string|max:64',
            'agent_id' => 'nullable|uuid',
        ];
    }
}
