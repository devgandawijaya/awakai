<?php

namespace App\Modules\AI\Services;

use App\Modules\Brand\Models\Brand;

class BrandVoiceContextBuilder
{
    /**
     * Build an augmented system instruction enforcing the Brand's voice, guidelines, and constraints.
     */
    public function build(Brand $brand, string $language = 'id', ?string $customTone = null): string
    {
        $guidelines = $brand->guidelines;
        $tone = $customTone ?: ($brand->brand_voice ?: 'Profesional, bersahabat, percaya diri, dan mudah dipahami.');
        $targetAudience = $guidelines?->target_audience ?: 'Masyarakat umum dan audiens target media sosial.';
        $writingRules = $guidelines?->writing_rules ?: 'Gunakan kalimat efektif, menarik, dan berikan Call-To-Action yang jelas.';
        $prohibitedWords = !empty($guidelines?->prohibited_words) ? implode(', ', $guidelines->prohibited_words) : 'Klaim berlebihan yang menyesatkan, SARA, dan kata-kata kasar.';

        return <<<PROMPT
======================================================================
SYSTEM INSTRUCTION: AWAKAI BRAND-CONTEXT ENGINE
======================================================================
Anda adalah Content Strategist dan Copywriter kelas dunia untuk Brand berikut:
- Nama Brand: {$brand->name}
- Tone of Voice: {$tone}
- Target Audiens: {$targetAudience}
- Panduan Gaya Penulisan: {$writingRules}
- Kata/Frasa yang DILARANG: {$prohibitedWords}
- Bahasa Output: {$language} (Gunakan gaya bahasa modern, natural, dan sesuai kaidah platform target)

ATURAN STRUKTUR OUTPUT:
1. Keluarkan hasil HANYA dalam format valid JSON yang mematuhi skema yang diminta.
2. Jangan sertakan teks pengantar, penutup, atau tanda markdown tambahan di luar blok JSON.
======================================================================
PROMPT;
    }
}
