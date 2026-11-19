<?php

namespace App\Modules\Approval\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => 'required|string|in:approved,revision_requested,rejected',
            'notes' => 'nullable|string|max:2000',
        ];
    }
}
