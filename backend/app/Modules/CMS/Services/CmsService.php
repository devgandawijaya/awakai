<?php

namespace App\Modules\CMS\Services;

use App\Modules\Billing\Models\Plan;
use App\Modules\CMS\Models\CmsSection;

class CmsService
{
    /**
     * Mengambil payload terpadu Landing Page dinamis (CMS Sections + Dynamic Pricing Plans).
     */
    public function getLandingPageData(): array
    {
        $sections = CmsSection::where('is_active', true)
            ->orderBy('display_order', 'asc')
            ->get()
            ->keyBy('section_key');

        $plans = Plan::where('is_active', true)
            ->orderBy('display_order', 'asc')
            ->get();

        return [
            'hero' => $sections->get('hero')?->content_payload ?? [],
            'features' => $sections->get('features')?->content_payload ?? [],
            'testimonials' => $sections->get('testimonials')?->content_payload ?? [],
            'faqs' => $sections->get('faqs')?->content_payload ?? [],
            'cta' => $sections->get('cta')?->content_payload ?? [],
            'plans' => $plans,
        ];
    }

    /**
     * Memperbarui konten section CMS tertentu.
     */
    public function updateSection(string $key, array $data): CmsSection
    {
        $section = CmsSection::where('section_key', $key)->firstOrFail();

        $section->update(array_filter([
            'title' => $data['title'] ?? null,
            'content_payload' => $data['content_payload'] ?? null,
            'is_active' => isset($data['is_active']) ? (bool) $data['is_active'] : null,
            'display_order' => isset($data['display_order']) ? (int) $data['display_order'] : null,
        ], fn($v) => !is_null($v)));

        return $section;
    }

    /**
     * Mendapatkan daftar semua section CMS untuk panel Super Admin.
     */
    public function getAllSections()
    {
        return CmsSection::orderBy('display_order', 'asc')->get();
    }
}
