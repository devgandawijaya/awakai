<?php

namespace App\Modules\Content\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ContentPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'brand_id' => ['required', 'uuid', 'exists:brands,id'],
            'title' => ['nullable', 'string', 'max:255'],
            'master_caption' => ['nullable', 'string'],
            'master_hashtags' => ['nullable', 'array'],
            'status' => ['nullable', 'string', 'in:draft,pending_approval,scheduled'],
            'scheduled_at' => ['nullable', 'date'],
            'media_asset_ids' => ['nullable', 'array'],
            'media_asset_ids.*' => ['uuid', 'exists:media_assets,id'],
            'variants' => ['nullable', 'array'],
            'variants.*.platform_code' => ['required', 'string', 'in:instagram,facebook,youtube,tiktok,linkedin,telegram'],
            'variants.*.caption' => ['nullable', 'string'],
            'variants.*.hashtags' => ['nullable', 'array'],
            'variants.*.specific_metadata' => ['nullable', 'array'],
        ];
    }
}
