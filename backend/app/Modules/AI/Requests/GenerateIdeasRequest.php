<?php

namespace App\Modules\AI\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateIdeasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'brand_id' => 'required|uuid|exists:brands,id',
            'theme' => 'required|string|min:3|max:1000',
            'count' => 'nullable|integer|min:1|max:10',
            'language' => 'nullable|string|max:10',
            'model' => 'nullable|string|max:64',
            'agent_id' => 'nullable|uuid',
        ];
    }
}
