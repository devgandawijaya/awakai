<?php

namespace App\Modules\Social\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConnectTelegramRequest extends FormRequest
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
            'bot_token' => 'required|string|min:10',
            'chat_id' => 'required|string|min:1',
            'account_name' => 'nullable|string|max:255',
        ];
    }
}
