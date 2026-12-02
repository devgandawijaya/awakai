<?php

namespace App\Modules\AI\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateScriptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $companyId = app()->bound('current_company_id') ? app('current_company_id') : null;

        return [
            'brand_id' => [
                'required',
                'uuid',
                $companyId ? Rule::exists('brands', 'id')->where('company_id', $companyId) : 'exists:brands,id',
            ],
            'core_message' => 'required|string|min:3|max:1000',
            'target_duration_seconds' => 'nullable|integer|in:15,30,60,90,120',
            'platform' => 'nullable|string|in:instagram,facebook,youtube,tiktok,linkedin,telegram,x,pinterest',
            'language' => 'nullable|string|max:10',
            'model' => 'nullable|string|max:64',
            'agent_id' => 'nullable|uuid',
        ];
    }
}
