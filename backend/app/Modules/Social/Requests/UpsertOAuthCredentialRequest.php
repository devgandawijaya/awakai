<?php

namespace App\Modules\Social\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpsertOAuthCredentialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'client_id' => 'required|string|max:255',
            'client_secret' => 'nullable|string|max:1000',
            'app_id' => 'nullable|string|max:255',
            'redirect_url' => 'nullable|url|max:1024',
            'default_scopes' => 'nullable|array|max:30',
            'default_scopes.*' => 'string|max:120',
            'environment' => 'nullable|in:production,sandbox',
            'is_active' => 'nullable|boolean',
        ];
    }
}
