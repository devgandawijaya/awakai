<?php

namespace App\Modules\Publishing\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PublishNowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'post_id' => 'required|uuid|exists:content_posts,id',
            'target_account_ids' => 'required|array|min:1',
            'target_account_ids.*' => 'uuid|exists:social_accounts,id',
        ];
    }
}
