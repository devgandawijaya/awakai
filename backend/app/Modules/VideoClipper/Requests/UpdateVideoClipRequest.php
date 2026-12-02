<?php

namespace App\Modules\VideoClipper\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateVideoClipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:255'],
            'summary' => ['nullable', 'string'],
            'hook_text' => ['nullable', 'string', 'max:255'],
            'start_time_sec' => ['sometimes', 'numeric', 'min:0'],
            'end_time_sec' => ['sometimes', 'numeric', 'gt:start_time_sec'],
            'subtitle_srt' => ['nullable', 'string'],
        ];
    }
}
