<?php

namespace App\Modules\VideoClipper\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreVideoClipJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'source_type' => ['required', 'string', 'in:upload,media_library,authorized_url'],
            'brand_id' => ['nullable', 'uuid', 'exists:brands,id'],
            'video' => ['required_if:source_type,upload', 'file', 'mimes:mp4,mov,webm,avi,mkv', 'max:204800'],
            'source_url' => ['required_if:source_type,authorized_url', 'nullable', 'url', 'max:1024'],
            'source_media_id' => ['required_if:source_type,media_library', 'nullable', 'uuid', 'exists:media_assets,id'],
            'clip_count_target' => ['nullable', 'integer', 'min:1', 'max:8'],
            'min_duration_sec' => ['nullable', 'integer', 'min:10', 'max:60'],
            'max_duration_sec' => ['nullable', 'integer', 'min:15', 'max:120'],
            'aspect_ratio' => ['nullable', 'string', 'in:9:16,1:1,16:9'],
            'subtitle_style' => ['nullable', 'array'],
            'subtitle_style.enabled' => ['nullable', 'boolean'],
            'subtitle_style.font_size' => ['nullable', 'integer', 'min:12', 'max:48'],
        ];
    }
}
