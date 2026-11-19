<?php

namespace App\Modules\Social\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ConnectTelegramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'brand_id' => 'required|uuid|exists:brands,id',
            'bot_token' => 'required|string|min:10',
            'chat_id' => 'required|string|min:1',
            'account_name' => 'nullable|string|max:255',
        ];
    }
}
