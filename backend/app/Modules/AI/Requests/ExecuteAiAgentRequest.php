<?php

namespace App\Modules\AI\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ExecuteAiAgentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'input' => ['required', 'string', 'min:3'],
            'brand_id' => ['nullable', 'uuid', 'exists:brands,id'],
            'model' => ['nullable', 'string', 'max:128'],
        ];
    }
}
