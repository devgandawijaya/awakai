<?php

namespace App\Modules\AI\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RepurposeContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'brand_id' => 'required|uuid|exists:brands,id',
            'source_content' => 'required|string|min:5|max:10000',
            'language' => 'nullable|string|max:10',
            'model' => 'nullable|string|max:64',
            'agent_id' => 'nullable|uuid',
        ];
    }
}
