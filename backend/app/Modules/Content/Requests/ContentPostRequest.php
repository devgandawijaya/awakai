<?php

namespace App\Modules\Content\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContentPostRequest extends FormRequest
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
            'category_id' => [
                'nullable',
                'uuid',
                $companyId ? Rule::exists('content_categories', 'id')->where('company_id', $companyId) : 'exists:content_categories,id',
            ],
            'ai_agent_id' => [
                'nullable',
                'uuid',
                $companyId ? Rule::exists('ai_agents', 'id')->where('company_id', $companyId) : 'exists:ai_agents,id',
            ],
            'content_format' => ['nullable', 'string', 'in:post,article,carousel,video_short,product_promo,thread'],
            'title' => ['nullable', 'string', 'max:255'],
            'master_caption' => ['nullable', 'string'],
            'master_hashtags' => ['nullable', 'array'],
            'provenance_metadata' => ['nullable', 'array'],
            'change_reason' => ['nullable', 'string', 'max:255'],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => [
                'uuid',
                $companyId ? Rule::exists('content_tags', 'id')->where('company_id', $companyId) : 'exists:content_tags,id',
            ],
            'status' => ['nullable', 'string', 'in:draft,pending_approval,scheduled,approved'],
            'scheduled_at' => ['nullable', 'date'],
            'media_asset_ids' => ['nullable', 'array'],
            'media_asset_ids.*' => [
                'uuid',
                $companyId ? Rule::exists('media_assets', 'id')->where('company_id', $companyId) : 'exists:media_assets,id',
            ],
            'variants' => ['nullable', 'array'],
            'variants.*.platform_code' => ['required', 'string', 'in:instagram,facebook,youtube,tiktok,linkedin,telegram,x,pinterest'],
            'variants.*.caption' => ['nullable', 'string'],
            'variants.*.hashtags' => ['nullable', 'array'],
            'variants.*.specific_metadata' => ['nullable', 'array'],
        ];
    }
}
